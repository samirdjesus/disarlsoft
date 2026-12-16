<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class VentaCabecera extends Model
{
    use SoftDeletes;

    protected $table = 'ventas_cabecera';

    protected $primaryKey = 'id_venta';

    const CREATED_AT = null;

    const UPDATED_AT = 'updated_at';

    protected $fillable = [
        'doc_venta', 'id_almacen', 'id_vendedor', 'id_usuario', 'id_usuario_autoriza', 'id_cliente',
        'fecha_venta', 'hora_venta', 'subtotal',
        'descuento_porcentaje', 'descuento_valor', 'total', 'pago', 'estado',
        'medio_pago', 'valor_transferencia',
    ];

    protected $casts = [
        'fecha_venta' => 'date',
    ];

    /** El pago por transferencia que espera validación (o que la validó). */
    public function pagoTransferencia()
    {
        return $this->hasOne(PagoTransferencia::class, 'id_venta', 'id_venta')->latestOfMany('id_pago');
    }

    public function detalles()
    {
        return $this->hasMany(VentaDetalle::class, 'id_venta', 'id_venta');
    }

    public function almacen()
    {
        return $this->belongsTo(Almacen::class, 'id_almacen', 'id_almacen');
    }

    // Quien vendió: es el que cuenta en los informes por vendedor
    public function vendedor()
    {
        return $this->belongsTo(Usuario::class, 'id_vendedor', 'id_usuario');
    }

    // Quien registró la venta en el sistema (el cajero)
    public function cajero()
    {
        return $this->belongsTo(Usuario::class, 'id_usuario', 'id_usuario');
    }

    // Administrador que autorizó vender por debajo del valor mínimo
    public function autorizador()
    {
        return $this->belongsTo(Usuario::class, 'id_usuario_autoriza', 'id_usuario');
    }

    public function cliente()
    {
        return $this->belongsTo(Cliente::class, 'id_cliente', 'id_cliente');
    }

    public function devoluciones()
    {
        return $this->hasMany(DevolucionCliente::class, 'id_venta', 'id_venta');
    }
}
