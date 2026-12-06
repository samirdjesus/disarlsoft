<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * En cada petición autenticada: el usuario debe seguir activo y su token debe ser de la sesión vigente
 * (claim "sv" igual a usuario.sesion_version). Así, desactivar a alguien, cambiarle la contraseña o el
 * rol le cierra la sesión de inmediato, aunque su token aún no haya vencido o lo renueve.
 */
class VerificarUsuarioActivo
{
    public function handle(Request $request, Closure $next): Response
    {
        $usuario = $request->user();

        if ($usuario) {
            $version = (int) (auth('api')->payload()->get('sv') ?? 0);

            if (! $usuario->estado || $version !== (int) $usuario->sesion_version) {
                try {
                    auth('api')->invalidate(); // a la lista negra: no se puede renovar
                } catch (\Throwable) {
                    // ya estaba invalidado o vencido
                }

                return response()->json([
                    'message' => $usuario->estado
                        ? 'Tu sesión se cerró porque cambiaron tus datos de acceso. Vuelve a iniciar sesión.'
                        : 'Tu usuario está desactivado.',
                ], 401);
            }
        }

        return $next($request);
    }
}
