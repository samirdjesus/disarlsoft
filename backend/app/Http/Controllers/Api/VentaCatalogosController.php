<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Cliente;
use App\Models\InventarioAlmacen;
use App\Models\Producto;
use App\Models\Usuario;
use App\Services\CalculadoraPrecio;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

/**
 * Listas que necesita la pantalla de ventas. Quien vende puede ver lo justo para vender,
 * sin los permisos de administración de productos, clientes o usuarios, y sin ver costos:
 * del producto solo sale el precio de venta ya calculado.
 */
class VentaCatalogosController extends Controller
{
    // GET ventas/productos?buscar=... | ?codigo=... | ?ids=1,2,3   (+ id_almacen para ver existencias)
    public function productos(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'buscar' => 'nullable|string|max:100',
            'codigo' => 'nullable|string|max:50',
            'ids' => ['nullable', 'string', 'regex:/^\d+(,\d+)*$/'],
            'id_almacen' => 'nullable|integer|exists:almacenes,id_almacen',
        ]);

        if ($validator->fails()) {
            return response()->json(['message' => 'Datos inválidos', 'errors' => $validator->errors()], 422);
        }

        $query = Producto::with('marca:id_marcas,nombre_marca')->where('estado', true);

        if ($request->filled('codigo')) {
            $query->where('cod_producto', $request->codigo)->limit(1);
        } elseif ($request->filled('ids')) {
            $query->whereIn('id_producto', array_slice(array_map('intval', explode(',', $request->ids)), 0, 100));
        } elseif ($request->filled('buscar')) {
            $texto = '%'.$request->buscar.'%';
            $query->where(fn ($q) => $q
                ->where('nombre_producto', 'ilike', $texto)
                ->orWhere('cod_producto', 'ilike', $texto)
                ->orWhere('codigo_proveedor', 'ilike', $texto)
                ->orWhere('ref_producto', 'ilike', $texto))
                ->limit(10);
        } else {
            return response()->json([]); // sin criterio no se devuelve el catálogo completo
        }

        $productos = $query->orderBy('nombre_producto')->get();

        $existencias = $request->filled('id_almacen')
            ? InventarioAlmacen::where('id_almacen', $request->id_almacen)
                ->whereIn('id_producto', $productos->pluck('id_producto'))
                ->pluck('stock_actual', 'id_producto')
            : null;

        return response()->json($productos->map(fn (Producto $p) => [
            'id_producto' => $p->id_producto,
            'cod_producto' => $p->cod_producto,
            'nombre_producto' => $p->nombre_producto,
            'tam_producto' => $p->tam_producto,
            'marca' => $p->marca?->nombre_marca,
            // Sin redondear: el servidor calcula con este mismo valor al cobrar
            'precio_unitario' => CalculadoraPrecio::precioUnitario(
                $p->only(['precio_lista', 'docena', 'descuentopf', 'valor_descuento', 'utilidad'])
            ),
            'impuesto' => (float) $p->impuesto,
            'existencias' => $existencias === null ? null : (float) ($existencias[$p->id_producto] ?? 0),
        ])->values());
    }

    // GET ventas/vendedores?id_almacen=...: quién puede figurar como vendedor en ese almacén.
    // Usa las mismas reglas con las que el cobro valida al vendedor elegido.
    public function vendedores(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'id_almacen' => 'required|integer|exists:almacenes,id_almacen',
        ]);

        if ($validator->fails()) {
            return response()->json(['message' => 'Datos inválidos', 'errors' => $validator->errors()], 422);
        }

        $idAlmacen = (int) $request->id_almacen;

        $lista = Usuario::with('rol')
            ->where('estado', true)
            ->orderBy('nombre')
            ->get()
            ->filter(fn (Usuario $u) => $u->tienePermiso('ventas', 'crear') && $u->puedeOperarEn($idAlmacen))
            ->map(fn (Usuario $u) => ['id_usuario' => $u->id_usuario, 'nombre' => $u->nombre])
            ->values();

        return response()->json($lista);
    }

    // GET ventas/clientes?buscar=...: para asociar un cliente a la venta (nombre y cédula, nada más)
    public function clientes(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'buscar' => 'required|string|min:2|max:100',
        ]);

        if ($validator->fails()) {
            return response()->json(['message' => 'Datos inválidos', 'errors' => $validator->errors()], 422);
        }

        $texto = '%'.$request->buscar.'%';

        $clientes = Cliente::where('activo', true)
            ->where(fn ($q) => $q->where('nombre_cliente', 'ilike', $texto)->orWhere('identificacion', 'ilike', $texto))
            ->orderBy('nombre_cliente')
            ->limit(10)
            ->get(['id_cliente', 'nombre_cliente', 'identificacion']);

        return response()->json($clientes);
    }
}
