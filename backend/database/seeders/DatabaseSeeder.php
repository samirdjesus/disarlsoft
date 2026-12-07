<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

/**
 * Datos base de una instalación nueva: roles, módulos y permisos, y motivos de devolución.
 * Se puede correr varias veces sin duplicar nada. El primer administrador y el primer almacén
 * se crean con "php artisan instalar:admin" (pide la contraseña; no queda escrita en ningún archivo).
 */
class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([
            RolUsuarioSeeder::class,
            ModulosPermisosSeeder::class,
            MotivosDevolucionSeeder::class,
        ]);
    }
}
