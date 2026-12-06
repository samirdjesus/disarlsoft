<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Devolución de un cliente, ligada a una venta. Los valores los calcula el servidor
 * (App\Services\DevolucionCliente). Sus movimientos llevan la referencia DEVCLI-<id>.
 */
class DevolucionCliente extends Model
{
    protected $table = 'devoluciones_cliente';

    protected $primaryKey = 'id_devolucion';

    protected $fillable = [
        'id_venta', 'id_almacen', 'tipo_compensacion', 'valor_devuelto', 'valor_cambio',
        'valor_dinero_entregado', 'valor_cobrado', 'id_usuario', 'fecha_devolucion', 'observaciones',
    ];

    protected $casts = [
        'fecha_devolucion' => 'date:Y-m-d',
        'valor_devuelto' => 'decimal:2',
        'valor_cambio' => 'decimal:2',
        'valor_dinero_entregado' => 'decimal:2',
        'valor_cobrado' => 'decimal:2',
    ];

    public function detalles()
    {
        return $this->hasMany(DevolucionClienteDetalle::class, 'id_devolucion', 'id_devolucion');
    }

    public function cambios()
    {
        return $this->hasMany(DevolucionClienteCambio::class, 'id_devolucion', 'id_devolucion');
    }

    public function venta()
    {
        return $this->belongsTo(VentaCabecera::class, 'id_venta', 'id_venta');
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
