<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Factura extends Model
{
    protected $table = 'facturas';

    protected $primaryKey = 'id_factura';

    protected $fillable = [
        'numero_factura', 'id_orden', 'id_proveedor', 'id_almacen', 'id_usuario',
        'fecha_factura', 'tipo_compra', 'subtotal', 'total', 'estado', 'observaciones',
        'id_usuario_procesa', 'fecha_procesada', 'id_usuario_anula', 'motivo_anulacion', 'fecha_anulacion',
    ];

    protected $casts = [
        'fecha_factura' => 'date:Y-m-d',
        'fecha_procesada' => 'datetime',
        'fecha_anulacion' => 'datetime',
        'subtotal' => 'decimal:2',
        'total' => 'decimal:2',
    ];

    public function proceso()
    {
        return $this->belongsTo(Usuario::class, 'id_usuario_procesa', 'id_usuario');
    }

    public function anulo()
    {
        return $this->belongsTo(Usuario::class, 'id_usuario_anula', 'id_usuario');
    }

    public function novedades()
    {
        return $this->hasMany(Novedad::class, 'id_factura', 'id_factura');
    }

    public function detalles()
    {
        return $this->hasMany(DetalleFactura::class, 'id_factura', 'id_factura');
    }

    public function orden()
    {
        return $this->belongsTo(OrdenCompra::class, 'id_orden', 'id_orden');
    }

    public function proveedor()
    {
        return $this->belongsTo(Proveedor::class, 'id_proveedor', 'id_proveedor');
    }

    public function almacen()
    {
        return $this->belongsTo(Almacen::class, 'id_almacen', 'id_almacen');
    }

    public function usuario()
    {
        return $this->belongsTo(Usuario::class, 'id_usuario', 'id_usuario');
    }
}
