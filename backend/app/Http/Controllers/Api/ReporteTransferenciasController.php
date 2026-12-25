<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Informe de pagos por transferencia (pagos.transferencias:ver), por fecha en que se registró el pago.
 * Sin los cancelados (el cajero cambió la forma de pago: no hubo transferencia que validar).
 */
class ReporteTransferenciasController extends Controller
{
    private function base(Request $request)
    {
        $this->validarFiltrosInforme($request);

        $query = DB::table('pagos_transferencia as pt')->where('pt.estado', '<>', 'cancelado');

        if ($request->filled('fecha_desde')) {
            $query->where('pt.created_at', '>=', $request->date('fecha_desde')->startOfDay());
        }
        if ($request->filled('fecha_hasta')) {
            $query->where('pt.created_at', '<=', $request->date('fecha_hasta')->endOfDay());
        }
        if ($request->filled('id_almacen')) {
            $query->where('pt.id_almacen', $request->id_almacen);
        }
        $this->limitarAlmacenes($query, $request, 'pt.id_almacen');

        return $query;
    }

    // Tarjetas: cuántos y cuánto en cada estado, y el total
    public function resumen(Request $request): JsonResponse
    {
        $suma = fn (string $estado) => "SUM(CASE WHEN pt.estado = '{$estado}' THEN pt.valor ELSE 0 END) as valor_{$estado}";

        return response()->json($this->base($request)->selectRaw('COUNT(*) as total_pagos, COALESCE(SUM(pt.valor), 0) as valor_total, '
            .implode(', ', array_map($suma, ['validado', 'dudoso', 'pendiente', 'no_validado'])))->first());
    }

    public function porEstado(Request $request): JsonResponse
    {
        return response()->json($this->base($request)
            ->selectRaw("pt.estado, COUNT(*) as pagos, SUM(pt.valor) as valor,
                SUM(CASE WHEN pt.forma_validacion = 'automatica' THEN 1 ELSE 0 END) as automaticos,
                SUM(CASE WHEN pt.forma_validacion = 'manual' THEN 1 ELSE 0 END) as manuales")
            ->groupBy('pt.estado')
            ->orderByDesc('valor')
            ->get());
    }

    // Por dónde pagaron los clientes (para cuadrar lo de cada plataforma)
    public function porCanal(Request $request): JsonResponse
    {
        return response()->json($this->base($request)
            ->selectRaw("pt.banco as canal, COUNT(*) as pagos, SUM(pt.valor) as valor,
                SUM(CASE WHEN pt.estado = 'validado' THEN pt.valor ELSE 0 END) as valor_validado,
                SUM(CASE WHEN pt.estado IN ('pendiente', 'dudoso') THEN pt.valor ELSE 0 END) as valor_por_revisar,
                SUM(CASE WHEN pt.estado = 'no_validado' THEN pt.valor ELSE 0 END) as valor_no_validado")
            ->groupBy('pt.banco')
            ->orderByDesc('valor')
            ->get());
    }

    // Cada pago, con la venta, quién lo registró, cómo se validó y la notificación que lo respaldó
    public function detalle(Request $request): JsonResponse
    {
        $this->validarFiltrosInforme($request, ['estado' => 'nullable|in:pendiente,validado,dudoso,no_validado']);

        $query = $this->base($request)
            ->join('ventas_cabecera as v', 'v.id_venta', '=', 'pt.id_venta')
            ->leftJoin('clientes as c', 'c.id_cliente', '=', 'v.id_cliente')
            ->leftJoin('notificaciones_banco as n', 'n.id_notificacion', '=', 'pt.id_notificacion')
            ->join('usuario as us', 'us.id_usuario', '=', 'pt.id_usuario_solicita')
            ->leftJoin('usuario as uv', 'uv.id_usuario', '=', 'pt.id_usuario_valida')
            ->join('almacenes as a', 'a.id_almacen', '=', 'pt.id_almacen');

        if ($request->filled('estado')) {
            $query->where('pt.estado', $request->estado);
        }

        return response()->json($query->selectRaw("pt.id_pago, TO_CHAR(pt.created_at, 'YYYY-MM-DD HH24:MI') as registrado,
                v.doc_venta, COALESCE(c.nombre_cliente, 'Sin cliente') as cliente, a.nombre as almacen, pt.banco as canal, pt.valor, pt.estado,
                pt.forma_validacion, us.nombre as cajero, uv.nombre as validado_por, pt.motivo, pt.nota_validacion,
                n.pagador, TO_CHAR(n.transferencia_at, 'YYYY-MM-DD HH24:MI') as transferencia")
            ->orderByDesc('pt.id_pago')
            ->limit(5000)
            ->get());
    }
}
