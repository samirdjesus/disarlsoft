<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\CalculadoraPrecio;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

/**
 * Productos de un proveedor para armar órdenes y facturas, con el costo de referencia
 * (CalculadoraPrecio::costoNeto) y las existencias del almacén. Solo lo ve quien trabaja en compras.
 *
 * - Sin "buscar" ni "codigo": todos los productos activos del proveedor (para la orden).
 * - Con "buscar": hasta 15 que coincidan por nombre o código.
 * - Con "codigo": el producto con ese código exacto (lector de código de barras).
 */
class CompraCatalogosController extends Controller
{
    /** Proveedores activos, para los desplegables de compras (sin pedir el permiso de Administración). */
    public function proveedores(): JsonResponse
    {
        return response()->json(DB::table('proveedores')
            ->where('activo', true)
            ->orderBy('nombre_proveedor')
            ->get(['id_proveedor', 'nombre_proveedor', 'nit']));
    }

    public function productos(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'id_proveedor' => 'required|integer|exists:proveedores,id_proveedor',
            'id_almacen' => 'required|integer|exists:almacenes,id_almacen',
            'buscar' => 'nullable|string|max:100',
            'codigo' => 'nullable|string|max:50',
        ]);

        if ($validator->fails()) {
            return response()->json(['message' => 'Datos inválidos', 'errors' => $validator->errors()], 422);
        }

        $idAlmacen = (int) $request->id_almacen;
        $this->autorizarAlmacen($request, $idAlmacen);

        $query = DB::table('productos as p')
            ->leftJoin('marcas as m', 'm.id_marcas', '=', 'p.id_marca')
            ->leftJoin('inventario_almacen as ia', fn ($j) => $j
                ->on('ia.id_producto', '=', 'p.id_producto')
                ->where('ia.id_almacen', '=', $idAlmacen))
            ->where('p.id_proveedor', $request->id_proveedor)
            ->where('p.estado', true)
            ->select([
                'p.id_producto', 'p.cod_producto', 'p.nombre_producto', 'p.tam_producto',
                'p.precio_lista', 'p.docena', 'p.descuentopf', 'p.valor_descuento',
                'm.nombre_marca as marca',
                DB::raw('COALESCE(ia.stock_actual, 0) as stock_actual'),
                DB::raw('COALESCE(ia.stock_minimo, 0) as stock_minimo'),
            ]);

        if ($request->filled('codigo')) {
            $query->where('p.cod_producto', $request->codigo);
        } elseif ($request->filled('buscar')) {
            $texto = '%'.addcslashes($request->buscar, '%_\\').'%';
            $query->where(fn ($q) => $q
                ->where('p.nombre_producto', 'ilike', $texto)
                ->orWhere('p.cod_producto', 'ilike', $texto)
                ->orWhere('p.codigo_proveedor', 'ilike', $texto))
                ->limit(15);
        } else {
            $query->limit(1000);
        }

        $productos = $query->orderBy('p.nombre_producto')->get()->map(fn ($p) => [
            'id_producto' => $p->id_producto,
            'cod_producto' => $p->cod_producto,
            'nombre_producto' => $p->nombre_producto,
            'tam_producto' => $p->tam_producto,
            'marca' => $p->marca,
            'costo' => round(CalculadoraPrecio::costoNeto((array) $p), 2),
            'stock_actual' => (float) $p->stock_actual,
            'stock_minimo' => (float) $p->stock_minimo,
        ]);

        return response()->json($productos);
    }
}
