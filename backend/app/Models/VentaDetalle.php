<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class VentaDetalle extends Model
{
    protected $table = 'ventas_detalle';

    protected $primaryKey = 'id_detalle';

    public $timestamps = false;

    protected $fillable = [
        'id_venta', 'id_producto', 'nombre_producto', 'precio_venta',
        'cantidad', 'impuesto', 'iva_valor',
        'descuento_porcentaje', 'descuento_pct_valor', 'descuento_valor', 'descuento_carrito_valor',
        'costo_unitario', 'utilidad_valor', 'total_linea', 'bajo_minimo', 'cantidad_devuelta',
    ];

    // Costo y utilidad no se envían a quien consulta ventas; los informes los leen aparte
    protected $hidden = ['costo_unitario', 'utilidad_valor'];

    protected $casts = [
        'bajo_minimo' => 'boolean',
    ];

    public function cabecera()
    {
        return $this->belongsTo(VentaCabecera::class, 'id_venta', 'id_venta');
    }

    public function producto()
    {
        return $this->belongsTo(Producto::class, 'id_producto', 'id_producto');
    }
}
