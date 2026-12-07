<?php

namespace App\Console\Commands;

use App\Models\Almacen;
use App\Models\RolUsuario;
use App\Models\Usuario;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;

/**
 * Primer administrador (y primer almacén, si no hay ninguno) de una instalación nueva.
 * La contraseña se pide sin mostrarla y no queda escrita en ningún archivo ni en el historial
 * (o se toma de la variable de entorno INSTALAR_ADMIN_CONTRASENA, para instalaciones automáticas).
 * Uso: php artisan migrate --seed   y luego   php artisan instalar:admin
 */
#[Signature('instalar:admin {--usuario= : Nombre de usuario para entrar} {--nombre= : Nombre completo}')]
#[Description('Crea el primer administrador y, si no hay ninguno, el primer almacén')]
class InstalarAdmin extends Command
{
    public function handle(): int
    {
        $rol = RolUsuario::where('codigo', 'admin')->first();
        if (! $rol) {
            $this->error('No existe el rol administrador. Corre primero: php artisan migrate --seed');

            return self::FAILURE;
        }

        if (Usuario::whereHas('rol', fn ($q) => $q->where('codigo', 'admin'))->where('estado', true)->exists()
            && ! $this->confirm('Ya hay un administrador activo. ¿Crear otro de todas formas?', false)) {
            return self::SUCCESS;
        }

        $usuario = mb_strtolower(trim((string) ($this->option('usuario') ?: $this->ask('Usuario para entrar (minúsculas, sin espacios)', 'admin'))));
        $nombre = trim((string) ($this->option('nombre') ?: $this->ask('Nombre completo', 'Administrador')));
        // Para una instalación automática se puede pasar en la variable de entorno INSTALAR_ADMIN_CONTRASENA
        // (solo para esa ejecución); si no, se pide sin mostrarla.
        $deEntorno = (string) getenv('INSTALAR_ADMIN_CONTRASENA');
        $contrasena = $deEntorno !== '' ? $deEntorno : (string) $this->secret('Contraseña (al menos 8 caracteres, con letras y números)');
        $confirmacion = $deEntorno !== '' ? $deEntorno : (string) $this->secret('Repite la contraseña');

        $validador = Validator::make(
            ['nom_usuario' => $usuario, 'nombre' => $nombre, 'contrasena' => $contrasena, 'contrasena_confirmation' => $confirmacion],
            [
                'nom_usuario' => ['required', 'min:3', 'max:60', 'regex:/^[a-z0-9._-]+$/', 'unique:usuario,nom_usuario'],
                'nombre' => 'required|min:3|max:120',
                'contrasena' => ['required', 'confirmed', Password::min(8)->letters()->numbers()],
            ],
        );

        if ($validador->fails()) {
            foreach ($validador->errors()->all() as $error) {
                $this->error($error);
            }

            return self::FAILURE;
        }

        $nombreAlmacen = Almacen::exists() ? null : trim((string) $this->ask('Aún no hay almacenes. Nombre del primero', 'Almacén Principal'));

        DB::transaction(function () use ($usuario, $nombre, $contrasena, $rol, $nombreAlmacen) {
            if ($nombreAlmacen) {
                Almacen::create(['nombre' => $nombreAlmacen, 'activo' => true]);
            }

            Usuario::create([
                'nom_usuario' => $usuario,
                'nombre' => $nombre,
                'contrasena' => Hash::make($contrasena),
                'rol_user' => $rol->id_rol,
                'estado' => true,
            ]);
        });

        $this->info("Administrador «{$usuario}» creado".($nombreAlmacen ? " y almacén «{$nombreAlmacen}» creado" : '').'. Ya puede iniciar sesión.');

        return self::SUCCESS;
    }
}
