<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class DevolucionProveedorDetalle extends Model
{
    protected $table = 'devoluciones_proveedor_detalle';

    protected $primaryKey = 'id_detalle';

    public $timestamps = false;

    protected $fillable = ['id_devolucion', 'id_producto', 'nombre_producto', 'id_motivo', 'cantidad', 'costo_unitario', 'total'];

    protected $casts = ['cantidad' => 'decimal:2', 'costo_unitario' => 'decimal:2', 'total' => 'decimal:2'];

    public function producto()
    {
        return $this->belongsTo(Producto::class, 'id_producto', 'id_producto');
    }

    public function motivo()
    {
        return $this->belongsTo(MotivoDevolucion::class, 'id_motivo', 'id_motivo');
    }
}
