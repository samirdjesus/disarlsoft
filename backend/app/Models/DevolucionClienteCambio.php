<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class DevolucionClienteCambio extends Model
{
    protected $table = 'devoluciones_cliente_cambios';

    protected $primaryKey = 'id_cambio';

    public $timestamps = false;

    protected $fillable = ['id_devolucion', 'id_producto', 'nombre_producto', 'cantidad', 'precio_unitario', 'total'];

    protected $casts = ['cantidad' => 'decimal:2', 'precio_unitario' => 'decimal:2', 'total' => 'decimal:2'];

    public function producto()
    {
        return $this->belongsTo(Producto::class, 'id_producto', 'id_producto');
    }
}
