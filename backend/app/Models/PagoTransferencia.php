<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Pago por transferencia que espera (o ya tuvo) validación contra la notificación del banco. */
class PagoTransferencia extends Model
{
    protected $table = 'pagos_transferencia';

    protected $primaryKey = 'id_pago';

    protected $fillable = [
        'id_venta', 'id_almacen', 'valor', 'banco', 'comprobante', 'estado', 'motivo', 'forma_validacion',
        'id_notificacion', 'id_usuario_solicita', 'id_usuario_valida', 'nota_validacion', 'fecha_validacion', 'vence_at',
    ];

    // La ruta interna del comprobante no se envía; hay un endpoint que lo entrega a quien puede verlo
    protected $hidden = ['comprobante'];

    protected $appends = ['tiene_comprobante'];

    protected $casts = [
        'valor' => 'decimal:2',
        'fecha_validacion' => 'datetime',
        'vence_at' => 'datetime',
    ];

    public function getTieneComprobanteAttribute(): bool
    {
        return $this->comprobante !== null;
    }

    public function venta()
    {
        return $this->belongsTo(VentaCabecera::class, 'id_venta', 'id_venta');
    }

    public function notificacion()
    {
        return $this->belongsTo(NotificacionBanco::class, 'id_notificacion', 'id_notificacion');
    }

    public function almacen()
    {
        return $this->belongsTo(Almacen::class, 'id_almacen', 'id_almacen');
    }

    public function solicito()
    {
        return $this->belongsTo(Usuario::class, 'id_usuario_solicita', 'id_usuario');
    }

    public function valido()
    {
        return $this->belongsTo(Usuario::class, 'id_usuario_valida', 'id_usuario');
    }
}
