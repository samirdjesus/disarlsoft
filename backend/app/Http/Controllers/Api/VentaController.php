<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\PagoTransferencia;
use App\Models\Producto;
use App\Models\Usuario;
use App\Models\VentaCabecera;
use App\Services\CalculadoraPrecio;
use App\Services\CierreVenta;
use App\Services\Inventario;
use App\Services\ValidadorTransferencias;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class VentaController extends Controller
{
    private const INTENTOS_AUTORIZACION = 5;

    private const VENTANA_AUTORIZACION_SEG = 300;

    // Hash sin uso: se compara cuando el usuario de la autorización no existe, para que
    // responder tarde lo mismo y no se pueda averiguar qué usuarios existen.
    private const HASH_FICTICIO = '$2y$12$7r3u8tSZ9nEKEK8V8fo43eNMeIsAyWu7DUxPGz93bUYpn8vBtpUsi';

    // ─── Listados ───────────────────────────────────────────────

    public function index(Request $request): JsonResponse
    {
        // Por defecto solo las pagadas; "anulada" lista las anuladas y "todas" ambas (nunca los borradores)
        $estados = match ($request->get('estado')) {
            'anulada' => ['anulada'],
            'todas' => ['pagada', 'anulada'],
            default => ['pagada'],
        };

        $query = VentaCabecera::with(['detalles', 'cliente:id_cliente,nombre_cliente,identificacion', 'vendedor:id_usuario,nombre', 'cajero:id_usuario,nombre'])
            ->whereIn('estado', $estados);

        if ($request->filled('id_almacen')) {
            $query->where('id_almacen', $request->id_almacen);
        }
        if ($request->filled('id_vendedor')) {
            $query->where('id_vendedor', $request->id_vendedor);
        }
        if ($request->filled('doc_venta')) {
            $query->where('doc_venta', $request->doc_venta);
        }
        if ($request->filled('fecha_desde')) {
            $query->whereDate('fecha_venta', '>=', $request->fecha_desde);
        }
        if ($request->filled('fecha_hasta')) {
            $query->whereDate('fecha_venta', '<=', $request->fecha_hasta);
        }

        $this->limitarAlmacenes($query, $request);

        return response()->json(
            $query->orderByDesc('fecha_venta')->orderByDesc('doc_venta')->paginate($request->get('per_page', 20))
        );
    }

    public function show(Request $request, int $id): JsonResponse
    {
        $venta = VentaCabecera::with(['detalles.producto:id_producto,cod_producto,tam_producto', 'cliente:id_cliente,nombre_cliente,identificacion', 'vendedor:id_usuario,nombre', 'cajero:id_usuario,nombre', 'autorizador:id_usuario,nombre', 'almacen'])->find($id);
        if (! $venta) {
            return response()->json(['message' => 'Venta no encontrada'], 404);
        }

        $this->autorizarAlmacen($request, $venta->id_almacen);

        return response()->json($venta);
    }

    // Borradores del usuario que los creó (el cajero que está armando la venta)
    public function borradores(Request $request): JsonResponse
    {
        $borradores = VentaCabecera::with(['detalles.producto:id_producto,cod_producto,tam_producto', 'cliente:id_cliente,nombre_cliente,identificacion'])
            ->with('pagoTransferencia:id_pago,id_venta,estado,motivo,valor,banco,vence_at,comprobante')
            ->whereIn('estado', ['borrador', 'por_validar']) // las que esperan transferencia siguen abiertas en caja
            ->where('id_usuario', $request->user()->id_usuario)
            ->orderByDesc('updated_at')
            ->limit(20)
            ->get();

        return response()->json($borradores);
    }

    // ─── Borrador: se guarda en cada cambio, NO toca inventario ─────

    public function guardarBorrador(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), $this->reglas(false), self::MENSAJES);
        if ($validator->fails()) {
            return response()->json(['message' => 'Datos inválidos', 'errors' => $validator->errors()], 422);
        }

        $idAlmacen = (int) $request->id_almacen;
        $idVendedor = $this->resolverVendedor($request, $idAlmacen);
        [$items, $productos] = $this->prepararItems($request);
        $calculo = $this->calcular($request, $items);
        $bajoMinimo = $this->lineasBajoMinimo($items, $calculo, $productos);

        DB::beginTransaction();
        try {
            $datos = $this->datosCabecera($request, $calculo, $idVendedor) + ['estado' => 'borrador', 'doc_venta' => null];

            if ($request->filled('id_venta')) {
                $cabecera = VentaCabecera::find($request->id_venta);

                if (! $cabecera || $cabecera->estado !== 'borrador') {
                    DB::rollBack();

                    return response()->json(['message' => $cabecera?->estado === 'por_validar'
                        ? 'Esta venta espera la validación de una transferencia: no se puede modificar.'
                        : 'Este borrador no existe o ya fue cobrado.'], 422);
                }

                // Un borrador solo lo toca quien lo creó (o un administrador). Se responde con
                // JSON y no con abort(): dentro de este try, un abort lo capturaría el catch.
                if (! $request->user()->esAdmin() && (int) $cabecera->id_usuario !== (int) $request->user()->id_usuario) {
                    DB::rollBack();

                    return response()->json(['message' => 'Este borrador pertenece a otro usuario.'], 403);
                }

                $cabecera->update($datos);
            } else {
                $cabecera = VentaCabecera::create($datos);
            }

            $cabecera->detalles()->delete();
            foreach ($items as $i => $item) {
                $cabecera->detalles()->create($this->datosDetalle($item, $calculo['lineas'][$i], $productos[$item['id_producto']]));
            }

            DB::commit();

            return response()->json([
                'id_venta' => $cabecera->id_venta,
                'estado' => 'borrador',
                'subtotal' => $calculo['subtotal'],
                'total' => $calculo['total'],
                'requiere_autorizacion' => ! empty($bajoMinimo),
                'productos_bajo_minimo' => array_column($bajoMinimo, 'id_producto'),
            ]);

        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('[VentaController@guardarBorrador]', ['error' => $e->getMessage()]);

            return response()->json(['message' => 'Error al guardar borrador'], 500);
        }
    }

    public function eliminarBorrador(Request $request, int $id): JsonResponse
    {
        // Cada usuario elimina sus propios borradores; el administrador, cualquiera
        $cabecera = VentaCabecera::where('id_venta', $id)
            ->where('estado', 'borrador')
            ->when(! $request->user()->esAdmin(), fn ($q) => $q->where('id_usuario', $request->user()->id_usuario))
            ->first();

        if (! $cabecera) {
            return response()->json(['message' => 'Borrador no encontrado.'], 404);
        }

        $cabecera->detalles()->delete();
        $cabecera->forceDelete(); // un borrador nunca tocó inventario: no hay nada que conservar

        return response()->json(['ok' => true]);
    }

    // ─── Cobrar ─────────────────────────────────────────────────
    // El navegador solo envía qué se vende, cuánto y los descuentos pedidos. Los precios y
    // totales los calcula el servidor: lo que llegue en esos campos se ignora.

    public function cobrar(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), $this->reglas(true), self::MENSAJES);
        if ($validator->fails()) {
            return response()->json(['message' => 'Datos inválidos', 'errors' => $validator->errors()], 422);
        }

        $idAlmacen = (int) $request->id_almacen;
        $idVendedor = $this->resolverVendedor($request, $idAlmacen);
        [$items, $productos] = $this->prepararItems($request);
        $calculo = $this->calcular($request, $items);
        $total = (float) $calculo['total'];

        // Medio de pago. Con transferencia (toda o parte) la venta no se cierra hasta validar el pago.
        $medio = $request->input('medio_pago', 'efectivo');
        $transferencia = match ($medio) {
            'transferencia' => $total,
            'mixto' => round((float) $request->valor_transferencia, 2),
            default => 0.0,
        };
        if ($medio === 'mixto' && ($transferencia <= 0 || $transferencia >= $total)) {
            throw ValidationException::withMessages(['valor_transferencia' => 'En un pago mixto, la transferencia debe ser mayor que cero y menor que el total.']);
        }

        $efectivoNecesario = round($total - $transferencia, 2);
        $efectivoRecibido = $medio === 'transferencia' ? 0.0 : ($request->filled('pago') ? (float) $request->pago : $efectivoNecesario);
        if ($efectivoRecibido + 0.001 < $efectivoNecesario) {
            throw ValidationException::withMessages(['pago' => $medio === 'mixto'
                ? 'El efectivo recibido es menor a la parte que se paga en efectivo.'
                : 'El pago es menor al total de la venta.']);
        }

        // Vender por debajo del valor mínimo exige que un administrador lo autorice
        $bajoMinimo = $this->lineasBajoMinimo($items, $calculo, $productos);
        $idAutoriza = null;

        if (! empty($bajoMinimo)) {
            if (! $request->filled('autorizacion')) {
                return response()->json([
                    'message' => 'Hay productos por debajo del valor mínimo de venta. Se necesita la autorización de un administrador.',
                    'requiere_autorizacion' => true,
                    'lineas_bajo_minimo' => $bajoMinimo,
                ], 422);
            }

            $idAutoriza = $this->validarAutorizacion($request, $request->autorizacion, $idAlmacen);
        }

        $conTransferencia = $transferencia > 0;
        $idUsuario = $request->user()->id_usuario;

        DB::beginTransaction();
        try {
            $datos = $this->datosCabecera($request, $calculo, $idVendedor) + [
                'estado' => $conTransferencia ? 'por_validar' : 'borrador', // CierreVenta la deja pagada
                'medio_pago' => $medio,
                'valor_transferencia' => $transferencia,
                'pago' => round($efectivoRecibido + $transferencia, 2),
                'id_usuario_autoriza' => $idAutoriza,
                'updated_at' => now(),
            ];

            if ($request->filled('id_venta')) {
                $cabecera = VentaCabecera::lockForUpdate()->find($request->id_venta);

                if (! $cabecera || $cabecera->estado !== 'borrador') {
                    DB::rollBack();

                    return response()->json(['message' => $cabecera?->estado === 'por_validar'
                        ? 'Esta venta ya está esperando la validación de una transferencia.'
                        : 'Esta venta ya fue cobrada o no existe.'], 422);
                }

                if (! $request->user()->esAdmin() && (int) $cabecera->id_usuario !== (int) $idUsuario) {
                    DB::rollBack();

                    return response()->json(['message' => 'Este borrador pertenece a otro usuario.'], 403);
                }

                $cabecera->update($datos);
            } else {
                $cabecera = VentaCabecera::create($datos);
            }

            $cabecera->detalles()->delete();
            foreach ($items as $i => $item) {
                $cabecera->detalles()->create($this->datosDetalle($item, $calculo['lineas'][$i], $productos[$item['id_producto']]));
            }

            if ($conTransferencia) {
                // Solo Bancolombia manda notificación: los demás canales quedan de una vez para revisión manual
                $canal = (string) $request->canal_transferencia;
                $validaSolo = PagoTransferencia::validaSolo($canal);
                $pago = PagoTransferencia::create([
                    'id_venta' => $cabecera->id_venta,
                    'id_almacen' => $idAlmacen,
                    'valor' => $transferencia,
                    'banco' => $canal,
                    'estado' => $validaSolo ? 'pendiente' : 'dudoso',
                    'motivo' => $validaSolo ? null : 'Pago por '.PagoTransferencia::CANALES[$canal].': no llega notificación al sistema. Verifica en '.PagoTransferencia::CANALES[$canal].' que el dinero entró y valídalo a mano.',
                    'id_usuario_solicita' => $idUsuario,
                    'vence_at' => now()->addHours((int) config('transferencias.horas_vencimiento')),
                ]);
                DB::commit();

                // Si la notificación ya había llegado (el cliente transfirió antes), se valida en el acto
                ValidadorTransferencias::procesar();

                return response()->json($this->estadoEspera($pago->fresh(), $calculo, $efectivoRecibido, $efectivoNecesario), 202);
            }

            $cierre = CierreVenta::cerrar($cabecera, $idUsuario);
            DB::commit();

            return response()->json([
                'id_venta' => $cabecera->id_venta,
                'doc_venta' => $cierre['doc_venta'],
                'estado' => 'pagada',
                'medio_pago' => 'efectivo',
                'subtotal' => $calculo['subtotal'],
                'total' => $total,
                'pago' => $efectivoRecibido,
                'cambio' => round($efectivoRecibido - $total, 2),
                'advertencias' => $cierre['advertencias'],
            ], 201);

        } catch (\Exception $e) {
            if (DB::transactionLevel() > 0) {
                DB::rollBack();
            }
            Log::error('[VentaController@cobrar]', ['error' => $e->getMessage()]);

            return response()->json(['message' => 'Error al procesar la venta'], 500);
        }
    }

    /** Respuesta de una venta que espera (o acaba de obtener) la validación de su transferencia. */
    private function estadoEspera(PagoTransferencia $pago, array $calculo, float $efectivoRecibido, float $efectivoNecesario): array
    {
        $venta = VentaCabecera::find($pago->id_venta);

        return [
            'id_venta' => $venta->id_venta,
            'doc_venta' => $venta->doc_venta,
            'estado' => $venta->estado, // por_validar, o pagada si ya se validó
            'medio_pago' => $venta->medio_pago,
            'subtotal' => $calculo['subtotal'],
            'total' => (float) $calculo['total'],
            'valor_transferencia' => (float) $pago->valor,
            'efectivo' => $efectivoNecesario,
            'cambio' => round($efectivoRecibido - $efectivoNecesario, 2),
            'pago_transferencia' => $pago->only(['id_pago', 'estado', 'motivo', 'banco', 'vence_at', 'tiene_comprobante']),
            'advertencias' => [],
        ];
    }

    // ─── Anular una venta pagada: devuelve el inventario ───

    public function anular(Request $request, int $id): JsonResponse
    {
        $cabecera = VentaCabecera::with('detalles')->find($id);

        if (! $cabecera || $cabecera->estado !== 'pagada') {
            return response()->json(['message' => 'Venta no encontrada o no está pagada.'], 422);
        }

        // Antes de abrir la transacción, para que el 403 no se confunda con un error interno
        $this->autorizarAlmacen($request, $cabecera->id_almacen);

        // Si el cliente ya devolvió mercancía, anular volvería a sumar al inventario lo que ya regresó
        if ($cabecera->detalles->contains(fn ($d) => (float) $d->cantidad_devuelta > 0)) {
            return response()->json([
                'message' => 'Esta venta tiene devoluciones de cliente y no se puede anular.',
            ], 422);
        }

        DB::beginTransaction();
        try {
            // Dos personas anulando a la vez: la segunda espera y ya la encuentra anulada
            $bloqueada = VentaCabecera::where('id_venta', $id)->lockForUpdate()->first();
            if (! $bloqueada || $bloqueada->estado !== 'pagada') {
                DB::rollBack();

                return response()->json(['message' => 'Venta no encontrada o no está pagada.'], 422);
            }

            // Con la venta ya bloqueada se vuelven a leer los detalles: una devolución registrada
            // mientras se abría la anulación también la impide
            $cabecera = $bloqueada->load('detalles');
            if ($cabecera->detalles->contains(fn ($d) => (float) $d->cantidad_devuelta > 0)) {
                DB::rollBack();

                return response()->json([
                    'message' => 'Esta venta tiene devoluciones de cliente y no se puede anular.',
                ], 422);
            }

            // Todo lo vendido vuelve, aunque el producto no tuviera fila de existencias (Inventario la crea)
            foreach ($cabecera->detalles->sortBy('id_producto') as $detalle) {
                Inventario::mover($cabecera->id_almacen, (int) $detalle->id_producto, (float) $detalle->cantidad, 'entrada',
                    $request->user()->id_usuario, 'ANULACION-V-'.$cabecera->doc_venta, 'Reversión por anulación de venta', permitirNegativo: true);
            }

            $cabecera->update(['estado' => 'anulada']);

            DB::commit();

            return response()->json(['message' => 'Venta anulada y existencias devueltas correctamente.']);

        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('[VentaController@anular]', ['error' => $e->getMessage()]);

            return response()->json(['message' => 'Error al anular la venta'], 500);
        }
    }

    // ─── Apoyo ──────────────────────────────────────────────────

    private const MENSAJES = [
        'detalles.*.cantidad.integer' => 'Las cantidades van sin decimales.',
        'detalles.*.cantidad.min' => 'Cada producto debe tener al menos 1 unidad.',
        'canal_transferencia.required' => 'Elige por dónde pagó el cliente: Addi, BOLD, Bancolombia, Nequi, Davivienda o Daviplata.',
        'canal_transferencia.in' => 'Ese medio de transferencia no está en la lista.',
    ];

    private function reglas(bool $cobrando): array
    {
        $reglas = [
            'id_venta' => 'nullable|integer',
            'id_almacen' => 'required|integer|exists:almacenes,id_almacen',
            'id_vendedor' => 'nullable|integer|exists:usuario,id_usuario',
            'id_cliente' => 'nullable|integer|exists:clientes,id_cliente',
            'descuento_porcentaje' => ['nullable', 'numeric', Rule::in([0, ...CalculadoraPrecio::DESCUENTOS_CARRITO])],
            'descuento_valor' => 'nullable|numeric|min:0',

            'detalles' => 'required|array|min:1',
            'detalles.*.id_producto' => 'required|integer|exists:productos,id_producto',
            // En ventas las cantidades son enteras (unidades)
            'detalles.*.cantidad' => 'required|integer|min:1|max:9999999',
            'detalles.*.descuento_porcentaje' => ['nullable', 'numeric', Rule::in([0, ...CalculadoraPrecio::DESCUENTOS_LINEA])],
            'detalles.*.descuento_valor' => 'nullable|numeric|min:0',
        ];

        if ($cobrando) {
            $reglas['pago'] = 'nullable|numeric|min:0';
            $reglas['medio_pago'] = 'nullable|in:efectivo,transferencia,mixto';
            // Por dónde pagó: Addi, BOLD, Bancolombia, Nequi, Davivienda o Daviplata (obligatorio con transferencia o mixto)
            $reglas['canal_transferencia'] = ['nullable', Rule::requiredIf(fn () => in_array(request('medio_pago'), ['transferencia', 'mixto'], true)),
                Rule::in(array_keys(PagoTransferencia::CANALES))];
            $reglas['valor_transferencia'] = 'required_if:medio_pago,mixto|nullable|numeric|min:0.01|max:999999999';
            $reglas['autorizacion'] = 'nullable|array';
            $reglas['autorizacion.nom_usuario'] = 'required_with:autorizacion|string';
            $reglas['autorizacion.contrasena'] = 'required_with:autorizacion|string';
        }

        return $reglas;
    }

    // Quien vende: el cajero lo elige; si no, es quien registra. Debe poder vender en ese almacén.
    private function resolverVendedor(Request $request, int $idAlmacen): int
    {
        $id = (int) ($request->input('id_vendedor') ?: $request->user()->id_usuario);
        $vendedor = Usuario::with('rol')->find($id);

        if (! $vendedor || ! $vendedor->estado || ! $vendedor->tienePermiso('ventas', 'crear') || ! $vendedor->puedeOperarEn($idAlmacen)) {
            throw ValidationException::withMessages([
                'id_vendedor' => 'El vendedor elegido no está activo, no puede vender o no pertenece a este almacén.',
            ]);
        }

        return $id;
    }

    // Lee los productos desde la base de datos: nunca se usan precios que envíe el navegador
    private function prepararItems(Request $request): array
    {
        $ids = collect($request->detalles)->pluck('id_producto')->unique()->all();
        $productos = Producto::whereIn('id_producto', $ids)->get()->keyBy('id_producto');

        $inactivos = $productos->where('estado', false)->pluck('nombre_producto');
        if ($inactivos->isNotEmpty()) {
            throw ValidationException::withMessages([
                'detalles' => 'Hay productos desactivados en la venta: '.$inactivos->implode(', ').'.',
            ]);
        }

        $items = [];
        foreach ($request->detalles as $i => $d) {
            $producto = $productos[$d['id_producto']];

            $items[$i] = [
                'id_producto' => $producto->id_producto,
                'producto' => $producto->only(['precio_lista', 'docena', 'descuentopf', 'valor_descuento', 'impuesto', 'utilidad', 'val_min']),
                'cantidad' => (float) $d['cantidad'],
                'descuento_pct' => (float) ($d['descuento_porcentaje'] ?? 0),
                'descuento_valor' => (float) ($d['descuento_valor'] ?? 0),
            ];
        }

        return [$items, $productos];
    }

    private function calcular(Request $request, array $items): array
    {
        return CalculadoraPrecio::venta(
            $items,
            (float) ($request->descuento_porcentaje ?? 0),
            (float) ($request->descuento_valor ?? 0),
        );
    }

    private function lineasBajoMinimo(array $items, array $calculo, $productos): array
    {
        $lista = [];

        foreach ($calculo['lineas'] as $i => $linea) {
            if (! $linea['bajo_minimo']) {
                continue;
            }
            $producto = $productos[$items[$i]['id_producto']];

            $lista[] = [
                'id_producto' => $producto->id_producto,
                'nombre_producto' => $producto->nombre_producto,
                'precio_final_unitario' => round($linea['total_final'] / $items[$i]['cantidad'], 2),
            ];
        }

        return $lista;
    }

    private function datosCabecera(Request $request, array $calculo, int $idVendedor): array
    {
        return [
            'id_almacen' => $request->id_almacen,
            'id_cliente' => $request->id_cliente,
            'id_vendedor' => $idVendedor,
            'id_usuario' => $request->user()->id_usuario,
            'fecha_venta' => now()->toDateString(),
            'hora_venta' => now()->format('H:i:s'),
            'subtotal' => $calculo['subtotal'],
            'descuento_porcentaje' => $request->descuento_porcentaje ?? 0,
            'descuento_valor' => $request->descuento_valor ?? 0,
            'total' => $calculo['total'],
        ];
    }

    private function datosDetalle(array $item, array $linea, Producto $producto): array
    {
        return [
            'id_producto' => $producto->id_producto,
            'nombre_producto' => $producto->nombre_producto, // se guarda tal como estaba al vender
            'precio_venta' => round($linea['precio_unitario'], 2),
            'cantidad' => $item['cantidad'],
            'impuesto' => $producto->impuesto,
            'iva_valor' => $linea['iva'],
            'descuento_porcentaje' => $item['descuento_pct'],
            'descuento_pct_valor' => round($linea['descuento_pct_valor'], 2),
            'descuento_valor' => round($linea['descuento_valor'], 2),
            'descuento_carrito_valor' => $linea['descuento_carrito'],
            'costo_unitario' => round($linea['costo_neto_unitario'], 2), // costo sin IVA
            'utilidad_valor' => $linea['utilidad'],                      // sobre la venta sin IVA
            'total_linea' => $linea['total_final'],                   // lo cobrado por la línea, con todos los descuentos
            'bajo_minimo' => $linea['bajo_minimo'],
        ];
    }

    // Comprueba las credenciales de quien autoriza y devuelve su id. Limita los intentos fallidos.
    private function validarAutorizacion(Request $request, array $autorizacion, int $idAlmacen): int
    {
        $clave = 'autorizar-venta:'.$request->user()->id_usuario;

        if (RateLimiter::tooManyAttempts($clave, self::INTENTOS_AUTORIZACION)) {
            $espera = RateLimiter::availableIn($clave);
            throw ValidationException::withMessages([
                'autorizacion' => "Demasiados intentos fallidos. Espera {$espera} segundos para volver a intentar.",
            ]);
        }

        $aprobador = Usuario::with('rol')->where('nom_usuario', $autorizacion['nom_usuario'])->first();
        $claveCorrecta = Hash::check($autorizacion['contrasena'], $aprobador?->contrasena ?? self::HASH_FICTICIO);

        $valido = $aprobador
            && $claveCorrecta
            && $aprobador->estado
            && $aprobador->tienePermiso('ventas', 'aprobar')
            && $aprobador->puedeOperarEn($idAlmacen);

        if (! $valido) {
            RateLimiter::hit($clave, self::VENTANA_AUTORIZACION_SEG);
            throw ValidationException::withMessages([
                'autorizacion' => 'Los datos no corresponden a un usuario que pueda autorizar esta venta.',
            ]);
        }

        RateLimiter::clear($clave);

        return $aprobador->id_usuario;
    }
}
