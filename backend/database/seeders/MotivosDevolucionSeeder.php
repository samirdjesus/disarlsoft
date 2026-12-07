<?php

namespace Database\Seeders;

use App\Models\MotivoDevolucion;
use Illuminate\Database\Seeder;

/** Motivos básicos de devolución a proveedor. Luego se agregan o desactivan desde la pantalla. */
class MotivosDevolucionSeeder extends Seeder
{
    public function run(): void
    {
        foreach (['Vencimiento', 'Avería', 'Error de despacho del proveedor', 'Otra razón'] as $nombre) {
            MotivoDevolucion::firstOrCreate(['nombre' => $nombre], ['activo' => true]);
        }
    }
}
