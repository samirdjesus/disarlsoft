<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class DevolucionClienteDetalle extends Model
{
    protected $table = 'devoluciones_cliente_detalle';

    protected $primaryKey = 'id_detalle';

    public $timestamps = false;

    protected $fillable = ['id_devolucion', 'id_venta_detalle', 'id_producto', 'nombre_producto', 'cantidad', 'valor_total', 'reingresa'];

    protected $casts = ['cantidad' => 'decimal:2', 'valor_total' => 'decimal:2', 'reingresa' => 'boolean'];

    public function producto()
    {
        return $this->belongsTo(Producto::class, 'id_producto', 'id_producto');
    }
}
