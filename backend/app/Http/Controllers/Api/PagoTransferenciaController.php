<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\NotificacionBanco;
use App\Models\PagoTransferencia;
use App\Services\LectorCorreoBanco;
use App\Services\ValidadorTransferencias;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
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
        $this->validarFiltrosInforme($request, ['estado' => 'nullable|in:pendiente,validado,dudoso,no_validado,cancelado']);

        $query = PagoTransferencia::with(self::RELACIONES);
        if ($request->filled('estado')) {
            $query->where('estado', $request->estado);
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
        $pago->update(['comprobante' => $ruta]);

        return response()->json(['ok' => true, 'tiene_comprobante' => true]);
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
        $pago = $this->autorizado($request, $id);
        $valor = (float) $pago->valor;

        return response()->json(NotificacionBanco::whereIn('estado', ['disponible', 'sospechosa'])
            ->whereBetween('valor', [$valor * 0.95, $valor * 1.05])
            ->where('transferencia_at', '>=', $pago->created_at->copy()->subHours(6))
            ->orderBy('transferencia_at')
            ->limit(30)
            ->get(['id_notificacion', 'valor', 'pagador', 'cuenta', 'transferencia_at', 'recibido_at', 'firma_valida', 'firma_detalle', 'estado']));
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
}
