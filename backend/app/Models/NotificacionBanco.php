<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Correo de notificación del banco ya leído y analizado. */
class NotificacionBanco extends Model
{
    protected $table = 'notificaciones_banco';

    protected $primaryKey = 'id_notificacion';

    protected $fillable = [
        'message_id', 'banco', 'remitente', 'recibido_at', 'firma_valida', 'firma_detalle',
        'valor', 'pagador', 'cuenta', 'transferencia_at', 'estado', 'texto',
    ];

    // El texto del correo solo se usa para comparar con el comprobante
    protected $hidden = ['texto'];

    protected $casts = [
        'firma_valida' => 'boolean',
        'valor' => 'decimal:2',
        'recibido_at' => 'datetime',
        'transferencia_at' => 'datetime',
    ];

    public function pago()
    {
        return $this->hasOne(PagoTransferencia::class, 'id_notificacion', 'id_notificacion');
    }
}
