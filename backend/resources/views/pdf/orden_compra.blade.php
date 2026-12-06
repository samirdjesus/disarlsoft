@php
    $moneda = fn ($v) => '$ ' . number_format((float) $v, 2, ',', '.');
    $numero = fn ($v) => rtrim(rtrim(number_format((float) $v, 2, ',', '.'), '0'), ',');
    $p = $orden->proveedor;
@endphp
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <title>{{ $orden->numero_orden }}</title>
    <style>
        @page { margin: 28px 32px; }
        body { font-family: DejaVu Sans, sans-serif; font-size: 10px; color: #1f1b2d; }
        h1 { font-size: 18px; margin: 0; }
        .muted { color: #6b6880; }
        .encabezado { width: 100%; border-bottom: 2px solid #5b2a86; padding-bottom: 8px; margin-bottom: 12px; }
        .encabezado td { vertical-align: top; }
        .datos { width: 100%; margin-bottom: 14px; }
        .datos td { vertical-align: top; width: 50%; padding-right: 12px; }
        .datos h2 { font-size: 11px; margin: 0 0 4px; text-transform: uppercase; color: #5b2a86; }
        table.items { width: 100%; border-collapse: collapse; }
        table.items th { background: #efeaf5; text-align: left; padding: 5px 6px; font-size: 9px; text-transform: uppercase; }
        table.items td { padding: 5px 6px; border-bottom: 1px solid #e4e2ea; }
        .num { text-align: right; white-space: nowrap; }
        .total td { font-weight: bold; font-size: 12px; border-bottom: none; padding-top: 8px; }
        .anulada { color: #b42318; font-weight: bold; font-size: 14px; border: 2px solid #b42318; padding: 4px 8px; display: inline-block; }
        .pie { margin-top: 28px; }
        .firma { width: 45%; border-top: 1px solid #1f1b2d; padding-top: 4px; display: inline-block; margin-top: 40px; }
    </style>
</head>
<body>
    <table class="encabezado">
        <tr>
            <td>
                <h1>Orden de compra</h1>
                <span class="muted">DISARBEL · {{ $orden->almacen?->nombre }}</span>
            </td>
            <td style="text-align: right;">
                <strong style="font-size: 13px;">{{ $orden->numero_orden }}</strong><br>
                Fecha: {{ $orden->fecha_orden?->format('d/m/Y') }}<br>
                @if ($orden->estado === 'anulada')
                    <span class="anulada">ANULADA</span>
                @endif
            </td>
        </tr>
    </table>

    <table class="datos">
        <tr>
            <td>
                <h2>Proveedor</h2>
                <strong>{{ $p?->nombre_proveedor }}</strong><br>
                @if ($p?->nit) NIT {{ $p->nit }}<br> @endif
                @if ($p?->contacto_nombre) Contacto: {{ $p->contacto_nombre }}<br> @endif
                @if ($p?->telefono || $p?->celular) Tel. {{ collect([$p->telefono, $p->celular])->filter()->join(' · ') }}<br> @endif
                @if ($p?->correo) {{ $p->correo }}<br> @endif
                @if ($p?->direccion) {{ $p->direccion }}@if ($p->ciudad), {{ $p->ciudad }}@endif @endif
            </td>
            <td>
                <h2>Entregar en</h2>
                <strong>{{ $orden->almacen?->nombre }}</strong><br>
                Elaboró: {{ $orden->usuario?->nombre }}
                @if ($orden->observaciones)
                    <br><br><span class="muted">Observaciones:</span><br>{{ $orden->observaciones }}
                @endif
            </td>
        </tr>
    </table>

    <table class="items">
        <thead>
            <tr>
                <th>#</th>
                <th>Código</th>
                <th>Producto</th>
                <th class="num">Cantidad</th>
                <th class="num">Precio unitario</th>
                <th class="num">Total</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($orden->detalles as $i => $d)
                <tr>
                    <td>{{ $i + 1 }}</td>
                    <td>{{ $d->producto?->cod_producto }}</td>
                    <td>{{ $d->nombre_producto }}@if ($d->producto?->tam_producto) <span class="muted">· {{ $d->producto->tam_producto }}</span>@endif</td>
                    <td class="num">{{ $numero($d->cantidad_pedida) }}</td>
                    <td class="num">{{ $moneda($d->precio_cotizado) }}</td>
                    <td class="num">{{ $moneda($d->total_linea) }}</td>
                </tr>
            @endforeach
            <tr class="total">
                <td colspan="5" class="num">Total</td>
                <td class="num">{{ $moneda($orden->total) }}</td>
            </tr>
        </tbody>
    </table>

    <div class="pie">
        <span class="muted">Por favor indique en su factura el número de esta orden.</span><br>
        <span class="firma">Elaboró</span>
        <span style="display:inline-block; width: 8%;"></span>
        <span class="firma">Aprobó</span>
    </div>
</body>
</html>
