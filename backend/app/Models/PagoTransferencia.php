<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Pago por transferencia que espera (o ya tuvo) validación contra la notificación del banco. */
class PagoTransferencia extends Model
{
    protected $table = 'pagos_transferencia';

    /**
     * Por dónde pagó el cliente (columna `banco`). Solo Bancolombia manda al buzón una notificación con
     * firma: solo esos pagos se validan solos. Los demás los valida una persona revisando esa plataforma.
     * Misma lista en la restricción de la base (migración 2026_12_25_000002) y en frontend ventas/pagos.js.
     */
    public const CANALES = [
        'addi' => 'Addi',
        'bold' => 'BOLD',
        'bancolombia' => 'Bancolombia',
        'nequi' => 'Nequi',
        'davivienda' => 'Davivienda',
        'daviplata' => 'Daviplata',
    ];

    // Todos los canales pagan a la llave de la cuenta Bancolombia: llega su notificación.
    public const CANALES_AUTOMATICOS = ['addi', 'bold', 'bancolombia', 'nequi', 'davivienda', 'daviplata'];

    public static function validaSolo(string $canal): bool
    {
        return in_array($canal, self::CANALES_AUTOMATICOS, true);
    }

    protected $primaryKey = 'id_pago';

    protected $fillable = [
        'id_venta', 'id_almacen', 'valor', 'banco', 'comprobante', 'estado', 'motivo', 'forma_validacion',
        'id_notificacion', 'id_usuario_solicita', 'id_usuario_valida', 'nota_validacion', 'fecha_validacion', 'vence_at',
        'comprobante_lectura', 'comprobante_datos', 'comprobante_texto', 'comprobante_detalle', 'comprobante_leido_at', 'id_usuario_comprobante',
    ];

    // La ruta interna del comprobante no se envía; hay un endpoint que lo entrega a quien puede verlo
    // El texto leído del comprobante solo se entrega en la comparación (a quien valida)
    protected $hidden = ['comprobante', 'comprobante_texto'];

    protected $appends = ['tiene_comprobante'];

    protected $casts = [
        'valor' => 'decimal:2',
        'fecha_validacion' => 'datetime',
        'vence_at' => 'datetime',
        'comprobante_datos' => 'array',
        'comprobante_leido_at' => 'datetime',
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
