<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AjusteInventario extends Model
{
    protected $table = 'ajustes_inventario';

    protected $primaryKey = 'id_ajuste';

    protected $fillable = [
        'id_almacen', 'id_producto', 'tipo', 'cantidad', 'motivo', 'observacion', 'estado',
        'stock_al_solicitar', 'stock_anterior', 'stock_nuevo',
        'id_usuario_solicita', 'id_usuario_resuelve', 'fecha_resolucion', 'comentario_resolucion',
        'id_movimiento',
    ];

    protected $casts = [
        'cantidad' => 'decimal:2',
        'stock_al_solicitar' => 'decimal:2',
        'stock_anterior' => 'decimal:2',
        'stock_nuevo' => 'decimal:2',
        'fecha_resolucion' => 'datetime',
    ];

    public function almacen()
    {
        return $this->belongsTo(Almacen::class, 'id_almacen', 'id_almacen');
    }

    public function producto()
    {
        return $this->belongsTo(Producto::class, 'id_producto', 'id_producto');
    }

    public function solicitante()
    {
        return $this->belongsTo(Usuario::class, 'id_usuario_solicita', 'id_usuario');
    }

    public function resolvio()
    {
        return $this->belongsTo(Usuario::class, 'id_usuario_resuelve', 'id_usuario');
    }
}
