<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Almacen;
use App\Models\RolUsuario;
use App\Models\Usuario;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

/**
 * Usuarios. Reglas contra la escalada de privilegios:
 *  - Solo un administrador crea, edita, desactiva o cambia la contraseña de un administrador,
 *    o le asigna a alguien el rol administrador.
 *  - Nadie cambia su propio rol, sus almacenes ni su estado.
 *  - Quien no es administrador solo asigna almacenes en los que él mismo opera.
 *  - Siempre queda al menos un administrador activo.
 * Nada se borra: los usuarios se desactivan. Desactivar, cambiar la contraseña o el rol cierra
 * las sesiones abiertas del usuario (sesion_version).
 */
class UsuarioController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'buscar' => 'nullable|string|max:100',
            'rol_user' => 'nullable|integer',
            'estado' => 'nullable|boolean',
            'id_almacen' => 'nullable|integer',
        ]);

        if ($validator->fails()) {
            return response()->json(['message' => 'Datos inválidos', 'errors' => $validator->errors()], 422);
        }

        $query = Usuario::with(['rol:id_rol,codigo,nombre', 'almacenes:almacenes.id_almacen,nombre,activo']);

        if ($request->filled('buscar')) {
            $texto = '%'.addcslashes($request->buscar, '%_\\').'%';
            $query->where(fn ($q) => $q->where('nombre', 'ilike', $texto)
                ->orWhere('nom_usuario', 'ilike', $texto)
                ->orWhere('identificacion', 'ilike', $texto));
        }
        if ($request->filled('rol_user')) {
            $query->where('rol_user', $request->rol_user);
        }
        if ($request->filled('estado')) {
            $query->where('estado', $request->boolean('estado'));
        }
        if ($request->filled('id_almacen')) {
            $query->whereHas('almacenes', fn ($q) => $q->where('almacenes.id_almacen', $request->id_almacen));
        }

        $porPagina = max(1, min(100, (int) $request->get('per_page', 20)));

        return response()->json($query->orderByDesc('estado')->orderBy('nombre')->paginate($porPagina));
    }

    public function show(int $id): JsonResponse
    {
        $usuario = Usuario::with(['rol:id_rol,codigo,nombre', 'almacenes:almacenes.id_almacen,nombre,activo'])->find($id);
        abort_if(! $usuario, 404, 'Usuario no encontrado.');

        return response()->json($usuario);
    }

    public function store(Request $request): JsonResponse
    {
        $request->merge(['nom_usuario' => mb_strtolower(trim((string) $request->nom_usuario))]);

        $validator = Validator::make($request->all(), [
            'nom_usuario' => ['required', 'string', 'min:3', 'max:60', 'regex:/^[a-z0-9._-]+$/', 'unique:usuario,nom_usuario'],
            'contrasena' => ['required', 'string', Password::min(8)->letters()->numbers()],
            'rol_user' => 'required|integer|exists:rolusuario,id_rol',
            'id_almacenes' => 'required|array|min:1',
            'id_almacenes.*' => 'integer|distinct|exists:almacenes,id_almacen',
            ...$this->reglasDatos(),
        ], $this->mensajes());

        if ($validator->fails()) {
            return response()->json(['message' => 'Datos inválidos', 'errors' => $validator->errors()], 422);
        }

        $datos = $validator->validated();
        if ($error = $this->errorDeRolOAlmacenes($request, (int) $datos['rol_user'], $datos['id_almacenes'])) {
            return $error;
        }

        $usuario = DB::transaction(function () use ($datos) {
            $usuario = Usuario::create([
                ...collect($datos)->except(['id_almacenes', 'contrasena'])->all(),
                'contrasena' => Hash::make($datos['contrasena']),
                'estado' => true,
            ]);
            $usuario->almacenes()->sync($datos['id_almacenes']);

            return $usuario;
        });

        return response()->json($usuario->load(['rol:id_rol,codigo,nombre', 'almacenes:almacenes.id_almacen,nombre,activo']), 201);
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'rol_user' => 'sometimes|required|integer|exists:rolusuario,id_rol',
            'id_almacenes' => 'sometimes|required|array|min:1',
            'id_almacenes.*' => 'integer|distinct|exists:almacenes,id_almacen',
            ...$this->reglasDatos($id),
        ], $this->mensajes());

        if ($validator->fails()) {
            return response()->json(['message' => 'Datos inválidos', 'errors' => $validator->errors()], 422);
        }

        return DB::transaction(function () use ($request, $id, $validator) {
            $usuario = Usuario::with('rol')->lockForUpdate()->find($id);
            abort_if(! $usuario, 404, 'Usuario no encontrado.');
            if ($error = $this->errorSiNoPuedeTocar($request, $usuario)) {
                return $error;
            }

            $datos = $validator->validated();
            $esElMismo = (int) $usuario->id_usuario === (int) $request->user()->id_usuario;
            $cambiaRol = isset($datos['rol_user']) && (int) $datos['rol_user'] !== (int) $usuario->rol_user;

            if ($esElMismo && ($cambiaRol || isset($datos['id_almacenes']))) {
                return response()->json(['message' => 'No puedes cambiar tu propio rol ni tus almacenes; pídeselo a otro administrador.'], 403);
            }

            $rolNuevo = (int) ($datos['rol_user'] ?? $usuario->rol_user);
            $actuales = $usuario->almacenes()->pluck('almacenes.id_almacen')->all();
            if ($error = $this->errorDeRolOAlmacenes($request, $rolNuevo, $datos['id_almacenes'] ?? null, $actuales)) {
                return $error;
            }
            if ($cambiaRol && $usuario->esAdmin() && $this->esUltimoAdminActivo($usuario)) {
                return response()->json(['message' => 'Es el único administrador activo: no se le puede quitar el rol.'], 422);
            }

            $usuario->update(collect($datos)->except('id_almacenes')->all());
            if (isset($datos['id_almacenes'])) {
                $usuario->almacenes()->sync($datos['id_almacenes']);
            }
            if ($cambiaRol) {
                $usuario->cerrarSesiones(); // con el rol nuevo debe volver a entrar
            }

            return response()->json($usuario->fresh(['rol:id_rol,codigo,nombre', 'almacenes:almacenes.id_almacen,nombre,activo']));
        });
    }

    // PUT /usuarios/{id}/contrasena: la asigna quien administra (el usuario debe volver a iniciar sesión)
    public function cambiarContrasena(Request $request, int $id): JsonResponse
    {
        $request->validate(
            ['contrasena' => ['required', 'string', 'confirmed', Password::min(8)->letters()->numbers()]],
            $this->mensajes(),
        );

        return DB::transaction(function () use ($request, $id) {
            $usuario = Usuario::with('rol')->lockForUpdate()->find($id);
            abort_if(! $usuario, 404, 'Usuario no encontrado.');
            if ($error = $this->errorSiNoPuedeTocar($request, $usuario)) {
                return $error;
            }

            $usuario->update(['contrasena' => Hash::make($request->contrasena)]);
            $usuario->cerrarSesiones();

            return response()->json(['message' => "Contraseña de {$usuario->nom_usuario} cambiada. Sus sesiones abiertas se cerraron."]);
        });
    }

    // POST /usuarios/{id}/desactivar
    public function desactivar(Request $request, int $id): JsonResponse
    {
        return $this->cambiarEstado($request, $id, false);
    }

    // POST /usuarios/{id}/activar
    public function activar(Request $request, int $id): JsonResponse
    {
        return $this->cambiarEstado($request, $id, true);
    }

    // ─── Catálogos para el formulario ────────────────────────────
    public function roles(Request $request): JsonResponse
    {
        // Quien no es administrador no puede asignar el rol administrador: no se le ofrece
        return response()->json(RolUsuario::orderBy('nombre')
            ->when(! $request->user()->esAdmin(), fn ($q) => $q->where('codigo', '<>', 'admin'))
            ->get(['id_rol', 'codigo', 'nombre']));
    }

    public function almacenesDisponibles(Request $request): JsonResponse
    {
        $ids = $request->user()->almacenesPermitidos();

        return response()->json(Almacen::where('activo', true)
            ->when($ids !== null, fn ($q) => $q->whereIn('id_almacen', $ids))
            ->orderBy('nombre')
            ->get(['id_almacen', 'nombre']));
    }

    // ─── Apoyo ───────────────────────────────────────────────────

    private function cambiarEstado(Request $request, int $id, bool $activo): JsonResponse
    {
        return DB::transaction(function () use ($request, $id, $activo) {
            $usuario = Usuario::with('rol')->lockForUpdate()->find($id);
            abort_if(! $usuario, 404, 'Usuario no encontrado.');

            if ((int) $usuario->id_usuario === (int) $request->user()->id_usuario) {
                return response()->json(['message' => 'No puedes cambiar el estado de tu propio usuario.'], 422);
            }
            if ($error = $this->errorSiNoPuedeTocar($request, $usuario)) {
                return $error;
            }
            if (! $activo && $usuario->esAdmin() && $this->esUltimoAdminActivo($usuario)) {
                return response()->json(['message' => 'Es el único administrador activo: no se puede desactivar.'], 422);
            }

            $usuario->update(['estado' => $activo]);
            if (! $activo) {
                $usuario->cerrarSesiones();
            }

            return response()->json($usuario->fresh(['rol:id_rol,codigo,nombre', 'almacenes:almacenes.id_almacen,nombre,activo']));
        });
    }

    /** Un administrador solo lo toca otro administrador. */
    private function errorSiNoPuedeTocar(Request $request, Usuario $usuario): ?JsonResponse
    {
        if ($usuario->esAdmin() && ! $request->user()->esAdmin()) {
            return response()->json(['message' => 'Solo un administrador puede modificar a otro administrador.'], 403);
        }

        return null;
    }

    /**
     * El rol administrador solo lo asigna un administrador. Quien no es administrador solo pone o quita
     * almacenes en los que él mismo opera (los demás del usuario se conservan sin tocarlos).
     */
    private function errorDeRolOAlmacenes(Request $request, int $idRol, ?array $idAlmacenes, array $actuales = []): ?JsonResponse
    {
        $actor = $request->user();

        if (! $actor->esAdmin() && RolUsuario::where('id_rol', $idRol)->value('codigo') === 'admin') {
            return response()->json(['message' => 'Solo un administrador puede asignar el rol administrador.'], 403);
        }

        $permitidos = $actor->almacenesPermitidos();
        $nuevos = array_map('intval', $idAlmacenes ?? []);
        $actuales = array_map('intval', $actuales);
        $cambian = array_merge(array_diff($nuevos, $actuales), array_diff($actuales, $nuevos));
        if ($idAlmacenes !== null && $permitidos !== null && array_diff($cambian, $permitidos)) {
            return response()->json(['message' => 'Solo puedes asignar almacenes en los que tú trabajas.'], 403);
        }

        return null;
    }

    private function esUltimoAdminActivo(Usuario $usuario): bool
    {
        return ! Usuario::where('estado', true)
            ->where('id_usuario', '<>', $usuario->id_usuario)
            ->whereHas('rol', fn ($q) => $q->where('codigo', 'admin'))
            ->exists();
    }

    /** Datos personales; nom_usuario no se cambia (es la identidad en los registros). */
    private function reglasDatos(?int $id = null): array
    {
        $unico = fn (string $campo) => Rule::unique('usuario', $campo)->ignore($id, 'id_usuario');
        $requerido = $id === null ? 'required' : 'sometimes|required';

        return [
            'nombre' => "{$requerido}|string|min:3|max:120",
            'identificacion' => ['nullable', 'string', 'max:20', $unico('identificacion')],
            'correo' => ['nullable', 'email', 'max:120', $unico('correo')],
            'telefono' => 'nullable|string|max:20',
            'celular' => 'nullable|string|max:20',
            'direccion' => 'nullable|string|max:200',
            'ciudad' => 'nullable|string|max:80',
        ];
    }

    private function mensajes(): array
    {
        return [
            'nom_usuario.regex' => 'El usuario solo puede tener letras minúsculas, números, punto, guion y guion bajo.',
            'nom_usuario.unique' => 'Ese nombre de usuario ya existe.',
            'identificacion.unique' => 'Ya hay un usuario con esa identificación.',
            'correo.unique' => 'Ya hay un usuario con ese correo.',
            'contrasena.min' => 'La contraseña debe tener al menos 8 caracteres.',
            'contrasena.letters' => 'La contraseña debe tener al menos una letra.',
            'contrasena.numbers' => 'La contraseña debe tener al menos un número.',
            'contrasena.confirmed' => 'Las dos contraseñas no coinciden.',
            'id_almacenes.required' => 'Asigna al menos un almacén.',
        ];
    }
}
