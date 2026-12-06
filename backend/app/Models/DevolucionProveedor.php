<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Devolución de mercancía a un proveedor. Sus movimientos llevan la referencia DEVPROV-<id>. */
class DevolucionProveedor extends Model
{
    protected $table = 'devoluciones_proveedor';

    protected $primaryKey = 'id_devolucion';

    protected $fillable = ['id_proveedor', 'id_almacen', 'id_usuario', 'fecha_devolucion', 'observaciones', 'total'];

    protected $casts = ['fecha_devolucion' => 'date:Y-m-d', 'total' => 'decimal:2'];

    public function detalles()
    {
        return $this->hasMany(DevolucionProveedorDetalle::class, 'id_devolucion', 'id_devolucion');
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
