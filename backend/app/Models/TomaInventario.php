<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class TomaInventario extends Model
{
    protected $table = 'tomas_inventario';

    protected $primaryKey = 'id_toma';

    protected $fillable = [
        'id_almacen', 'periodo', 'fecha_apertura', 'fecha_cierre',
        'estado', 'id_usuario_apertura', 'id_usuario_cierre', 'observaciones',
        'id_usuario_anula', 'motivo_anulacion', 'id_linea', 'id_marca', 'id_proveedor',
    ];

    protected $casts = [
        'fecha_apertura' => 'datetime',
        'fecha_cierre' => 'datetime',
    ];

    /** Alcance de una toma parcial (los tres nulos: toma completa). */
    public function linea()
    {
        return $this->belongsTo(Linea::class, 'id_linea', 'id_linea');
    }

    public function marca()
    {
        return $this->belongsTo(Marca::class, 'id_marca', 'id_marcas');
    }

    public function proveedor()
    {
        return $this->belongsTo(Proveedor::class, 'id_proveedor', 'id_proveedor');
    }

    public function esParcial(): bool
    {
        return $this->id_linea || $this->id_marca || $this->id_proveedor;
    }

    /** ¿El producto entra en el alcance de la toma? */
    public function incluye(Producto $producto): bool
    {
        return (! $this->id_linea || (int) $producto->id_linea === (int) $this->id_linea)
            && (! $this->id_marca || (int) $producto->id_marca === (int) $this->id_marca)
            && (! $this->id_proveedor || (int) $producto->id_proveedor === (int) $this->id_proveedor);
    }

    public function almacen()
    {
        return $this->belongsTo(Almacen::class, 'id_almacen', 'id_almacen');
    }

    public function detalles()
    {
        return $this->hasMany(DetalleTomaInventario::class, 'id_toma', 'id_toma');
    }

    public function usuarioApertura()
    {
        return $this->belongsTo(Usuario::class, 'id_usuario_apertura', 'id_usuario');
    }

    public function usuarioCierre()
    {
        return $this->belongsTo(Usuario::class, 'id_usuario_cierre', 'id_usuario');
    }

    public function usuarioAnula()
    {
        return $this->belongsTo(Usuario::class, 'id_usuario_anula', 'id_usuario');
    }
}
