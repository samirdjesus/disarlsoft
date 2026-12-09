<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * La docena admite decimales: algunos proveedores (ej. PREBEL, 12,827) bonifican unidades y
 * el costo se calcula como lista × (12 ÷ docena). Antes era smallint y se truncaba.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('productos', function (Blueprint $table) {
            $table->decimal('docena', 8, 4)->default(12)->change();
        });
    }

    public function down(): void
    {
        Schema::table('productos', function (Blueprint $table) {
            $table->smallInteger('docena')->default(12)->change();
        });
    }
};
