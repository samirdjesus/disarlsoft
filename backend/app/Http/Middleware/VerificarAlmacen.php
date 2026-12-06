<?php

namespace App\Http\Middleware;

use App\Models\Almacen;
use Closure;
use Illuminate\Http\Request;

/**
 * El almacén que llega en la ruta o en el cuerpo debe ser uno donde el usuario opera.
 * En un almacén desactivado no se registran operaciones (sí se consultan), ni siquiera un administrador.
 */
class VerificarAlmacen
{
    public function handle(Request $request, Closure $next)
    {
        $usuario = $request->user();
        if (! $usuario) {
            return $next($request);
        }

        $candidatos = array_filter([
            $request->route('id_almacen'),
            $request->input('id_almacen'),
            $request->input('id_almacen_origen'), // en traslados, el emisor debe pertenecer al origen
        ], fn ($v) => $v !== null && $v !== '' && is_numeric($v));

        foreach ($candidatos as $valor) {
            if (! $usuario->puedeOperarEn((int) $valor)) {
                return response()->json(['message' => 'No tienes acceso a este almacén.'], 403);
            }
        }

        if ($candidatos && ! $request->isMethodSafe()) {
            $inactivo = Almacen::whereIn('id_almacen', array_map('intval', $candidatos))->where('activo', false)->value('nombre');
            if ($inactivo) {
                return response()->json(['message' => "El almacén {$inactivo} está desactivado: no admite operaciones."], 403);
            }
        }

        return $next($request);
    }
}
