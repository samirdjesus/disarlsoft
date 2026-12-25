<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\NotificacionBanco;
use App\Models\PagoTransferencia;
use App\Services\LecturaComprobante;
use App\Services\LectorCorreoBanco;
use App\Services\ValidadorTransferencias;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\Response;

/**
 * Pagos por transferencia: la venta espera hasta que la notificación del banco (correo con firma
 * válida) lo confirme, o hasta que una persona autorizada lo valide a mano revisando la cuenta.
 * La lógica está en App\Services\ValidadorTransferencias; aquí solo permisos y respuestas.
 */
class PagoTransferenciaController extends Controller
{
    private const RELACIONES = [
        'venta:id_venta,doc_venta,estado,total,medio_pago,id_cliente,id_usuario,fecha_venta,hora_venta',
        'venta.cliente:id_cliente,nombre_cliente',
        'notificacion:id_notificacion,valor,pagador,cuenta,transferencia_at,recibido_at,firma_valida',
        'almacen:id_almacen,nombre',
        'solicito:id_usuario,nombre',
        'valido:id_usuario,nombre',
    ];

    public function index(Request $request): JsonResponse
    {
        $this->validarFiltrosInforme($request, [
            'estado' => 'nullable|in:pendiente,validado,dudoso,no_validado,cancelado',
            'canal' => ['nullable', Rule::in(array_keys(PagoTransferencia::CANALES))],
        ]);

        $query = PagoTransferencia::with(self::RELACIONES);
        if ($request->filled('estado')) {
            $query->where('estado', $request->estado);
        }
        if ($request->filled('canal')) {
            $query->where('banco', $request->canal);
        }
        if ($request->filled('id_almacen')) {
            $query->where('id_almacen', $request->id_almacen);
        }
        if ($request->filled('fecha_desde')) {
            $query->where('created_at', '>=', $request->date('fecha_desde')->startOfDay());
        }
        if ($request->filled('fecha_hasta')) {
            $query->where('created_at', '<=', $request->date('fecha_hasta')->endOfDay());
        }
        $this->limitarAlmacenes($query, $request);

        $porPagina = max(1, min(100, (int) $request->get('per_page', 20)));

        return response()->json($query->orderByDesc('id_pago')->paginate($porPagina));
    }

    // El cajero consulta su pago mientras espera; quien valida, cualquiera de sus almacenes
    public function show(Request $request, int $id): JsonResponse
    {
        return response()->json($this->autorizado($request, $id)->load(self::RELACIONES));
    }

    /**
     * POST pagos-transferencia/revisar: lee el buzón ya (botón "Revisar ahora" y la espera en caja).
     * Como mucho una lectura cada 10 segundos para todo el sistema: Gmail no se satura aunque varios
     * cajeros esperen a la vez. Siempre cruza lo que ya se leyó.
     */
    public function revisar(): JsonResponse
    {
        $leidas = null;
        $aviso = null;

        if (Cache::add('transferencias:lectura-reciente', true, 10)) {
            try {
                $leidas = LectorCorreoBanco::leer();
            } catch (\Throwable $e) {
                Log::warning('[Transferencias] No se pudo leer el buzón', ['error' => $e->getMessage()]);
                $aviso = 'No se pudo leer el correo del banco en este momento; se vuelve a intentar solo.';
            }
        }

        return response()->json(['leidas' => $leidas, 'aviso' => $aviso] + ValidadorTransferencias::procesar());
    }

    // POST pagos-transferencia/{id}/comprobante: foto o PDF que mandó el cliente (solo evidencia)
    public function subirComprobante(Request $request, int $id): JsonResponse
    {
        $request->validate(
            ['comprobante' => 'required|file|max:5120|mimes:jpg,jpeg,png,webp,pdf'],
            ['comprobante.max' => 'El comprobante no puede pesar más de 5 MB.', 'comprobante.mimes' => 'El comprobante debe ser una imagen (JPG, PNG, WEBP) o un PDF.'],
        );

        $pago = $this->autorizado($request, $id, soloQuienLoRegistro: true);
        abort_if(in_array($pago->estado, ['validado', 'cancelado'], true), 422, "El pago ya está {$pago->estado}.");

        $disco = Storage::disk(config('transferencias.disco_comprobantes'));
        $archivo = $request->file('comprobante');
        $ruta = $archivo->storeAs('comprobantes/'.now()->format('Y/m'), Str::uuid().'.'.$archivo->extension(), ['disk' => config('transferencias.disco_comprobantes')]);

        if ($pago->comprobante) {
            $disco->delete($pago->comprobante);
        }
        // Un comprobante nuevo se vuelve a leer (transferencias:revisar o al abrir la comparación)
        $pago->update([
            'comprobante' => $ruta, 'comprobante_lectura' => null, 'comprobante_datos' => null, 'comprobante_texto' => null,
            'comprobante_detalle' => null, 'comprobante_leido_at' => null, 'id_usuario_comprobante' => null,
        ]);

        // Si la notificación del banco ya había llegado, el pago se valida en el acto
        ValidadorTransferencias::procesar();
        $pago->refresh();

        return response()->json(['ok' => true, 'tiene_comprobante' => true, 'estado' => $pago->estado, 'motivo' => $pago->motivo]);
    }

    public function verComprobante(Request $request, int $id): Response
    {
        $pago = $this->autorizado($request, $id);
        $disco = Storage::disk(config('transferencias.disco_comprobantes'));
        abort_if(! $pago->comprobante || ! $disco->exists($pago->comprobante), 404, 'Este pago no tiene comprobante.');

        return $disco->response($pago->comprobante, 'comprobante-'.$pago->id_pago.'.'.pathinfo($pago->comprobante, PATHINFO_EXTENSION));
    }

    // GET pagos-transferencia/{id}/candidatas: notificaciones que podrían respaldarlo (para validar a mano)
    public function candidatas(Request $request, int $id): JsonResponse
    {
        return response()->json(LecturaComprobante::candidatas($this->autorizado($request, $id))->makeHidden('texto'));
    }

    /**
     * GET pagos-transferencia/{id}/comparacion: lo que dice el comprobante frente a cada notificación
     * candidata y la que sugiere. Solo ayuda a decidir: valida siempre una persona.
     */
    public function comparacion(Request $request, int $id): JsonResponse
    {
        return response()->json(LecturaComprobante::comparar($this->autorizado($request, $id)));
    }

    // POST pagos-transferencia/{id}/comprobante/leer: volver a leer la foto (por ejemplo, tras instalar el lector)
    public function leerComprobante(Request $request, int $id): JsonResponse
    {
        $pago = $this->paraRevisarComprobante($request, $id);
        abort_if(! $pago->comprobante, 422, 'Este pago no tiene comprobante.');
        LecturaComprobante::leer($pago);

        return response()->json(LecturaComprobante::comparar($pago));
    }

    // PUT pagos-transferencia/{id}/comprobante/datos: lo que dice el comprobante, escrito por una persona
    public function datosComprobante(Request $request, int $id): JsonResponse
    {
        $datos = $request->validate([
            'valor' => 'nullable|numeric|min:1|max:9999999999',
            'fecha' => 'nullable|date_format:Y-m-d',
            'hora' => 'nullable|date_format:H:i',
            'referencia' => ['nullable', 'string', 'max:40', 'regex:/^[A-Za-z0-9 \-]+$/'],
            'cuenta_destino' => ['nullable', 'regex:/^\d{3,6}$/'],
        ], [
            'referencia.regex' => 'La referencia solo lleva letras y números.',
            'cuenta_destino.regex' => 'Escribe los últimos 3 a 6 dígitos de la cuenta destino.',
        ]);
        abort_if(count(array_filter($datos, fn ($v) => $v !== null && $v !== '')) === 0, 422, 'Escribe al menos un dato del comprobante.');

        $pago = $this->paraRevisarComprobante($request, $id);
        LecturaComprobante::guardarManual($pago, $datos, $request->user()->id_usuario);

        return response()->json(LecturaComprobante::comparar($pago));
    }

    public function validar(Request $request, int $id): JsonResponse
    {
        $datos = $request->validate([
            'nota' => 'required|string|min:5|max:300',
            'id_notificacion' => 'nullable|integer',
        ], ['nota.required' => 'Escribe cómo verificaste el pago (por ejemplo, «Revisado en la app del banco»).']);

        $this->autorizado($request, $id);
        $usuario = $request->user();
        $pago = ValidadorTransferencias::validarManual($id, $usuario->id_usuario, $usuario->esAdmin(), trim($datos['nota']), $datos['id_notificacion'] ?? null);

        return response()->json($pago->load(self::RELACIONES));
    }

    public function rechazar(Request $request, int $id): JsonResponse
    {
        $datos = $request->validate(['nota' => 'required|string|min:5|max:300'],
            ['nota.required' => 'Escribe por qué se rechaza el pago.']);

        $this->autorizado($request, $id);
        $usuario = $request->user();

        return response()->json(ValidadorTransferencias::rechazar($id, $usuario->id_usuario, $usuario->esAdmin(), trim($datos['nota']))->load(self::RELACIONES));
    }

    // POST pagos-transferencia/{id}/cancelar: el cajero cambia la forma de pago; la venta vuelve a ser borrador
    public function cancelar(Request $request, int $id): JsonResponse
    {
        $this->autorizado($request, $id);
        $venta = ValidadorTransferencias::cancelar($id, $request->user()->id_usuario, $request->user()->esAdmin());

        return response()->json(['ok' => true, 'id_venta' => $venta->id_venta, 'estado' => $venta->estado]);
    }

    /**
     * El pago existe y es de un almacén donde opera el usuario. El cajero solo ve y toca los suyos,
     * salvo que tenga permiso sobre los pagos por transferencia.
     */
    private function autorizado(Request $request, int $id, bool $soloQuienLoRegistro = false): PagoTransferencia
    {
        $pago = PagoTransferencia::find($id);
        abort_if(! $pago, 404, 'Pago no encontrado.');
        $this->autorizarAlmacen($request, $pago->id_almacen);

        $usuario = $request->user();
        $esSuyo = (int) $pago->id_usuario_solicita === (int) $usuario->id_usuario;
        $gestiona = $usuario->tienePermiso('pagos.transferencias', 'ver');
        abort_unless($esSuyo || ($gestiona && ! $soloQuienLoRegistro) || $usuario->esAdmin(), 403, 'Este pago lo registró otro usuario.');

        return $pago;
    }

    // Leer o corregir el comprobante: no en pagos cerrados ni en los que registró uno mismo (salvo admin)
    private function paraRevisarComprobante(Request $request, int $id): PagoTransferencia
    {
        $pago = $this->autorizado($request, $id);
        abort_if(in_array($pago->estado, ['validado', 'cancelado'], true), 422, "El pago ya está {$pago->estado}.");
        $usuario = $request->user();
        abort_if((int) $pago->id_usuario_solicita === (int) $usuario->id_usuario && ! $usuario->esAdmin(), 403, 'Los datos del comprobante los revisa otra persona, no quien registró el pago.');

        return $pago;
    }
}
