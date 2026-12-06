<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Seguridad de usuarios:
 * - sesion_version viaja en el token (claim "sv"). Al desactivar al usuario, cambiarle la contraseña
 *   o el rol, se incrementa y sus tokens anteriores (también los renovados) dejan de servir.
 * - ultimo_acceso: cuándo inició sesión por última vez.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('usuario', function (Blueprint $table) {
            $table->unsignedInteger('sesion_version')->default(0);
            $table->timestamp('ultimo_acceso')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('usuario', function (Blueprint $table) {
            $table->dropColumn(['sesion_version', 'ultimo_acceso']);
        });
    }
};
