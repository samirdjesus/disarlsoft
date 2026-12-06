<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Una conversión de embalaje hecha (armar o desarmar). Sus movimientos llevan la referencia EMB-<id>. */
class ConversionEmbalaje extends Model
{
    protected $table = 'conversiones_embalaje';

    protected $primaryKey = 'id_conversion';

    protected $fillable = [
        'id_embalaje', 'id_almacen', 'sentido', 'id_producto_padre', 'id_producto_hijo',
        'factor_conversion', 'cantidad_padre', 'cantidad_hijo', 'id_usuario', 'observaciones',
    ];

    protected $casts = [
        'factor_conversion' => 'decimal:2',
        'cantidad_padre' => 'decimal:2',
        'cantidad_hijo' => 'decimal:2',
    ];

    public function embalaje()
    {
        return $this->belongsTo(Embalaje::class, 'id_embalaje', 'id_embalaje');
    }

    public function almacen()
    {
        return $this->belongsTo(Almacen::class, 'id_almacen', 'id_almacen');
    }

    public function productoPadre()
    {
        return $this->belongsTo(Producto::class, 'id_producto_padre', 'id_producto');
    }

    public function productoHijo()
    {
        return $this->belongsTo(Producto::class, 'id_producto_hijo', 'id_producto');
    }

    public function usuario()
    {
        return $this->belongsTo(Usuario::class, 'id_usuario', 'id_usuario');
    }
}
