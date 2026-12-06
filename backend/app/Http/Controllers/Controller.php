<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;

abstract class Controller
{
    protected function autorizarAlmacen(Request $request, int $idAlmacen): void
    {
        abort_unless($request->user()->puedeOperarEn($idAlmacen), 403, 'No tienes acceso a este almacén.');
    }

    /** Filtros comunes de los informes: rango de fechas y almacén. Responde 422 si no sirven. */
    protected function validarFiltrosInforme(Request $request, array $extra = []): void
    {
        $request->validate([
            'fecha_desde' => 'nullable|date',
            'fecha_hasta' => 'nullable|date|after_or_equal:fecha_desde',
            'id_almacen' => 'nullable|integer',
            ...$extra,
        ], ['fecha_hasta.after_or_equal' => 'La fecha final no puede ser anterior a la inicial.']);
    }

    protected function limitarAlmacenes($query, Request $request, string $columna = 'id_almacen')
    {
        $ids = $request->user()->almacenesPermitidos();
        if ($ids !== null) {
            $query->whereIn($columna, $ids);
        }

        return $query;
    }
}
