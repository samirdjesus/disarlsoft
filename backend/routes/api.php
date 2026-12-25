<?php

use App\Http\Controllers\Api\AjusteInventarioController;
use App\Http\Controllers\Api\AlmacenController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\ClienteController;
use App\Http\Controllers\Api\CompraCatalogosController;
use App\Http\Controllers\Api\DevolucionClienteController;
use App\Http\Controllers\Api\DevolucionProveedorController;
use App\Http\Controllers\Api\EmbalajeController;
use App\Http\Controllers\Api\FacturaController;
use App\Http\Controllers\Api\InventarioController;
use App\Http\Controllers\Api\LineaController;
use App\Http\Controllers\Api\MarcaController;
use App\Http\Controllers\Api\MotivoDevolucionController;
use App\Http\Controllers\Api\NovedadController;
use App\Http\Controllers\Api\OrdenCompraController;
use App\Http\Controllers\Api\PagoTransferenciaController;
use App\Http\Controllers\Api\ProductoController;
use App\Http\Controllers\Api\ProveedorController;
use App\Http\Controllers\Api\RecepcionCompraController;
use App\Http\Controllers\Api\ReporteComprasController;
use App\Http\Controllers\Api\ReporteDevolucionesController;
use App\Http\Controllers\Api\ReporteInventarioController;
use App\Http\Controllers\Api\ReporteTransferenciasController;
use App\Http\Controllers\Api\ReporteTrasladosController;
use App\Http\Controllers\Api\ReporteVentasController;
use App\Http\Controllers\Api\RolController;
use App\Http\Controllers\Api\TomaInventarioController;
use App\Http\Controllers\Api\TrasladoController;
use App\Http\Controllers\Api\UsuarioController;
use App\Http\Controllers\Api\VentaCatalogosController;
use App\Http\Controllers\Api\VentaController;
use Illuminate\Support\Facades\Route;

Route::post('auth/login', [AuthController::class, 'login'])->middleware('throttle:10,1');

Route::middleware(['auth:api', 'activo', 'almacen'])->group(function () {
    // ── Auth ─────────────────────────────────────────────
    Route::get('auth/me', [AuthController::class, 'me']);
    Route::post('auth/logout', [AuthController::class, 'logout']);
    Route::post('auth/refresh', [AuthController::class, 'refresh']);

    // ── Usuarios ──────────────────────────────────────────
    Route::prefix('usuarios')->group(function () {
        Route::middleware('permiso:usuarios,ver')->get('/roles', [UsuarioController::class, 'roles']);
        Route::middleware('permiso:usuarios,ver')->get('/almacenes-disponibles', [UsuarioController::class, 'almacenesDisponibles']);
        Route::middleware('permiso:usuarios,ver')->get('/', [UsuarioController::class, 'index']);
        Route::middleware('permiso:usuarios,ver')->get('/{id}', [UsuarioController::class, 'show'])->whereNumber('id');
        Route::middleware('permiso:usuarios,crear')->post('/', [UsuarioController::class, 'store']);
        Route::middleware('permiso:usuarios,editar')->put('/{id}', [UsuarioController::class, 'update'])->whereNumber('id');
        Route::middleware('permiso:usuarios,editar')->put('/{id}/contrasena', [UsuarioController::class, 'cambiarContrasena'])->whereNumber('id');
        Route::middleware('permiso:usuarios,editar')->post('/{id}/activar', [UsuarioController::class, 'activar'])->whereNumber('id');
        Route::middleware('permiso:usuarios,eliminar')->post('/{id}/desactivar', [UsuarioController::class, 'desactivar'])->whereNumber('id');
    });

    // ── Marcas ────────────────────────────────────────────
    Route::middleware('permiso:marcas,ver')->get('marcas', [MarcaController::class, 'index']);
    Route::middleware('permiso:marcas,crear')->post('marcas', [MarcaController::class, 'store']);
    Route::middleware('permiso:marcas,editar')->put('marcas/{id}', [MarcaController::class, 'update']);
    Route::middleware('permiso:marcas,eliminar')->delete('marcas/{id}', [MarcaController::class, 'destroy']);

    // ── Líneas ────────────────────────────────────────────
    Route::middleware('permiso:lineas,ver')->get('lineas', [LineaController::class, 'index']);
    Route::middleware('permiso:lineas,crear')->post('lineas', [LineaController::class, 'store']);
    Route::middleware('permiso:lineas,editar')->put('lineas/{id}', [LineaController::class, 'update']);
    Route::middleware('permiso:lineas,eliminar')->delete('lineas/{id}', [LineaController::class, 'destroy']);

    Route::middleware('permiso:proveedores,ver')->get('proveedores', [ProveedorController::class, 'index']);
    Route::middleware('permiso:proveedores,ver')->get('proveedores/{id}', [ProveedorController::class, 'show']);
    Route::middleware('permiso:proveedores,crear')->post('proveedores', [ProveedorController::class, 'store']);
    Route::middleware('permiso:proveedores,editar')->put('proveedores/{id}', [ProveedorController::class, 'update']);
    Route::middleware('permiso:proveedores,eliminar')->delete('proveedores/{id}', [ProveedorController::class, 'destroy']);

    Route::middleware('permiso:clientes,ver')->get('clientes', [ClienteController::class, 'index']);
    Route::middleware('permiso:clientes,ver')->get('clientes/{id}', [ClienteController::class, 'show']);
    Route::middleware('permiso:clientes,crear')->post('clientes', [ClienteController::class, 'store']);
    Route::middleware('permiso:clientes,editar')->put('clientes/{id}', [ClienteController::class, 'update']);
    Route::middleware('permiso:clientes,eliminar')->delete('clientes/{id}', [ClienteController::class, 'destroy']);

    Route::middleware('permiso:productos,ver')->get('productos/codigo/{cod}', [ProductoController::class, 'buscarCodigo']);
    Route::middleware('permiso:productos,ver')->get('productos', [ProductoController::class, 'index']);
    Route::middleware('permiso:productos,ver')->get('productos/{id}', [ProductoController::class, 'show']);
    Route::middleware('permiso:productos,crear')->post('productos', [ProductoController::class, 'store']);
    Route::middleware('permiso:productos,editar')->put('productos/{id}', [ProductoController::class, 'update']);
    Route::middleware('permiso:productos,eliminar')->delete('productos/{id}', [ProductoController::class, 'destroy']);
    Route::middleware('permiso:productos,editar')->patch('productos/{id}/reactivar', [ProductoController::class, 'reactivar']);

    Route::middleware('permiso:almacenes,ver')->get('almacenes', [AlmacenController::class, 'index']);
    Route::middleware('permiso:almacenes,crear')->post('almacenes', [AlmacenController::class, 'store']);
    Route::middleware('permiso:almacenes,editar')->put('almacenes/{id}', [AlmacenController::class, 'update'])->whereNumber('id');

    // ── Inventario ────────────────────────────────────────
    // Las existencias solo cambian por ajustes aprobados, tomas físicas o los demás módulos
    // (ventas, compras, traslados...), siempre con su movimiento registrado.
    Route::middleware('permiso:inventario.consulta,ver')->get('inventario/stock/{id_almacen}', [InventarioController::class, 'stockAlmacen']);
    Route::middleware('permiso:inventario.consulta,exportar')->get('inventario/stock/{id_almacen}/exportar', [InventarioController::class, 'exportarStock']);
    Route::middleware('permiso:inventario.consulta,ver')->get('inventario/alertas', [InventarioController::class, 'alertas']);
    Route::middleware('permiso:inventario.movimientos,ver')->get('inventario/movimientos', [InventarioController::class, 'movimientos']);
    Route::middleware('permiso:inventario.ajustes,crear')->post('inventario/stock-minimo', [InventarioController::class, 'actualizarStockMinimo']);
    Route::middleware('permiso:inventario.tomas|inventario.ajustes|inventario.consulta|traslados|embalajes|devoluciones.proveedor|devoluciones.cliente,ver')->get('inventario/productos', [InventarioController::class, 'productos']);

    // Ajustes: se solicitan (crear) y otra persona los aprueba o rechaza (aprobar)
    Route::prefix('inventario/ajustes')->group(function () {
        Route::middleware('permiso:inventario.ajustes,ver')->get('/', [AjusteInventarioController::class, 'index']);
        Route::middleware('permiso:inventario.ajustes,ver')->get('/motivos', [AjusteInventarioController::class, 'motivos']);
        Route::middleware('permiso:inventario.ajustes,crear')->post('/', [AjusteInventarioController::class, 'store']);
        Route::middleware('permiso:inventario.ajustes,crear')->post('/{id}/anular', [AjusteInventarioController::class, 'anular'])->whereNumber('id');
        Route::middleware('permiso:inventario.ajustes,aprobar')->post('/{id}/aprobar', [AjusteInventarioController::class, 'aprobar'])->whereNumber('id');
        Route::middleware('permiso:inventario.ajustes,aprobar')->post('/{id}/rechazar', [AjusteInventarioController::class, 'rechazar'])->whereNumber('id');
    });

    // Tomas físicas: crear = abrir y contar; editar = cerrar (aplica ajustes) o anular
    Route::prefix('inventario/tomas')->middleware('permiso:inventario.tomas,ver')->group(function () {
        Route::get('/', [TomaInventarioController::class, 'index']);
        Route::get('/{id}', [TomaInventarioController::class, 'show'])->whereNumber('id');
        Route::get('/alcances', [TomaInventarioController::class, 'alcances']);
        Route::get('/{id}/detalles', [TomaInventarioController::class, 'detalles'])->whereNumber('id');
        Route::get('/{id}/detalles/buscar/{cod}', [TomaInventarioController::class, 'buscarDetalle'])->whereNumber('id');
        Route::get('/{id}/comparativo', [TomaInventarioController::class, 'comparativo'])->whereNumber('id');
    });

    Route::prefix('inventario/tomas')->middleware('permiso:inventario.tomas,crear')->group(function () {
        Route::post('/', [TomaInventarioController::class, 'abrir']);
        Route::post('/{id}/conteo', [TomaInventarioController::class, 'registrarConteo'])->whereNumber('id');
    });

    Route::prefix('inventario/tomas')->middleware('permiso:inventario.tomas,editar')->group(function () {
        Route::post('/{id}/cerrar', [TomaInventarioController::class, 'cerrar'])->whereNumber('id');
        Route::post('/{id}/anular', [TomaInventarioController::class, 'anular'])->whereNumber('id');
    });

    // Listas para la pantalla de vender: solo quien puede vender
    Route::middleware('permiso:ventas,crear')->get('ventas/productos', [VentaCatalogosController::class, 'productos']);
    Route::middleware('permiso:ventas,crear')->get('ventas/vendedores', [VentaCatalogosController::class, 'vendedores']);
    Route::middleware('permiso:ventas,crear')->get('ventas/clientes', [VentaCatalogosController::class, 'clientes']);
    Route::middleware('permiso:ventas,crear')->get('ventas/borradores', [VentaController::class, 'borradores']);
    Route::middleware('permiso:ventas,ver')->get('ventas', [VentaController::class, 'index']);
    Route::middleware('permiso:ventas,ver')->get('ventas/{id}', [VentaController::class, 'show']);
    Route::middleware('permiso:ventas,crear')->post('ventas/borrador', [VentaController::class, 'guardarBorrador']);
    Route::middleware('permiso:ventas,crear')->delete('ventas/borrador/{id}', [VentaController::class, 'eliminarBorrador']);
    Route::middleware('permiso:ventas,crear')->post('ventas/cobrar', [VentaController::class, 'cobrar']);

    // ── Pagos por transferencia ───────────────────────────
    // El cajero (ventas:crear) espera, revisa y sube el comprobante de los suyos; quien tiene
    // pagos.transferencias:aprobar valida o rechaza a mano (nunca lo que registró él mismo, salvo un admin).
    Route::prefix('pagos-transferencia')->group(function () {
        Route::middleware('permiso:pagos.transferencias,ver')->get('/', [PagoTransferenciaController::class, 'index']);
        Route::middleware('permiso:ventas|pagos.transferencias,ver')->get('/{id}', [PagoTransferenciaController::class, 'show'])->whereNumber('id');
        Route::middleware(['permiso:ventas|pagos.transferencias,ver', 'throttle:30,1'])->post('/revisar', [PagoTransferenciaController::class, 'revisar']);
        Route::middleware('permiso:ventas,crear')->post('/{id}/comprobante', [PagoTransferenciaController::class, 'subirComprobante'])->whereNumber('id');
        Route::middleware('permiso:ventas|pagos.transferencias,ver')->get('/{id}/comprobante', [PagoTransferenciaController::class, 'verComprobante'])->whereNumber('id');
        Route::middleware('permiso:ventas,crear')->post('/{id}/cancelar', [PagoTransferenciaController::class, 'cancelar'])->whereNumber('id');
        Route::middleware('permiso:pagos.transferencias,aprobar')->get('/{id}/candidatas', [PagoTransferenciaController::class, 'candidatas'])->whereNumber('id');
        Route::middleware('permiso:pagos.transferencias,aprobar')->get('/{id}/comparacion', [PagoTransferenciaController::class, 'comparacion'])->whereNumber('id');
        Route::middleware(['permiso:pagos.transferencias,aprobar', 'throttle:20,1'])->post('/{id}/comprobante/leer', [PagoTransferenciaController::class, 'leerComprobante'])->whereNumber('id');
        Route::middleware('permiso:pagos.transferencias,aprobar')->put('/{id}/comprobante/datos', [PagoTransferenciaController::class, 'datosComprobante'])->whereNumber('id');
        Route::middleware('permiso:pagos.transferencias,aprobar')->post('/{id}/validar', [PagoTransferenciaController::class, 'validar'])->whereNumber('id');
        Route::middleware('permiso:pagos.transferencias,aprobar')->post('/{id}/rechazar', [PagoTransferenciaController::class, 'rechazar'])->whereNumber('id');
    });
    Route::middleware('permiso:ventas,eliminar')->post('ventas/{id}/anular', [VentaController::class, 'anular']);

    // ── Compras ──────────────────────────────────────────
    // Órdenes → facturas → recibir (comparar y procesar: entra al inventario) → novedades.
    Route::middleware('permiso:compras.ordenes|compras.facturas|compras.comparacion|compras.novedades|devoluciones.proveedor|productos,ver')->get('compras/proveedores', [CompraCatalogosController::class, 'proveedores']);
    Route::middleware('permiso:compras.ordenes|compras.facturas|devoluciones.proveedor,ver')->get('compras/productos', [CompraCatalogosController::class, 'productos']);

    Route::prefix('ordenes-compra')->group(function () {
        Route::middleware('permiso:compras.ordenes|compras.facturas,ver')->get('/', [OrdenCompraController::class, 'index']);
        Route::middleware('permiso:compras.ordenes|compras.facturas,ver')->get('/{id}', [OrdenCompraController::class, 'show'])->whereNumber('id');
        Route::middleware('permiso:compras.ordenes,ver')->get('/{id}/pdf', [OrdenCompraController::class, 'pdf'])->whereNumber('id');
        Route::middleware('permiso:compras.ordenes,crear')->post('/', [OrdenCompraController::class, 'store']);
        Route::middleware('permiso:compras.ordenes,editar')->put('/{id}', [OrdenCompraController::class, 'update'])->whereNumber('id');
        Route::middleware('permiso:compras.ordenes,eliminar')->post('/{id}/anular', [OrdenCompraController::class, 'anular'])->whereNumber('id');
    });

    Route::prefix('facturas')->group(function () {
        Route::middleware('permiso:compras.facturas|compras.comparacion,ver')->get('/', [FacturaController::class, 'index']);
        Route::middleware('permiso:compras.facturas|compras.comparacion,ver')->get('/{id}', [FacturaController::class, 'show'])->whereNumber('id');
        Route::middleware('permiso:compras.facturas,crear')->post('/', [FacturaController::class, 'store']);
        Route::middleware('permiso:compras.facturas,editar')->put('/{id}', [FacturaController::class, 'update'])->whereNumber('id');
        Route::middleware('permiso:compras.facturas,eliminar')->post('/{id}/anular', [FacturaController::class, 'anular'])->whereNumber('id');
        // Cargar los productos es parte de registrar la factura
        Route::middleware('permiso:compras.facturas,crear')->post('/{id}/detalles', [FacturaController::class, 'guardarDetalle'])->whereNumber('id');
        Route::middleware('permiso:compras.facturas,crear')->post('/{id}/copiar-orden', [FacturaController::class, 'copiarOrden'])->whereNumber('id');
        Route::middleware('permiso:compras.facturas,crear')->put('/{id}/detalles/{idDetalle}', [FacturaController::class, 'actualizarDetalle'])->whereNumber(['id', 'idDetalle']);
        Route::middleware('permiso:compras.facturas,crear')->delete('/{id}/detalles/{idDetalle}', [FacturaController::class, 'eliminarDetalle'])->whereNumber(['id', 'idDetalle']);

        Route::middleware('permiso:compras.comparacion,ver')->get('/{id}/comparativo', [RecepcionCompraController::class, 'comparativo'])->whereNumber('id');
        Route::middleware('permiso:compras.comparacion,crear')->post('/{id}/procesar', [RecepcionCompraController::class, 'procesar'])->whereNumber('id');
    });

    Route::middleware('permiso:compras.novedades,ver')->get('novedades', [NovedadController::class, 'index']);
    Route::middleware('permiso:compras.novedades,crear')->post('novedades/{id}/resolver', [NovedadController::class, 'resolver'])->whereNumber('id');

    // ── Traslados ─────────────────────────────────────────
    // crear = despachar (sale del origen); editar = recibir (entra al destino); eliminar = anular en tránsito
    Route::prefix('traslados')->group(function () {
        Route::middleware('permiso:traslados,ver')->get('/', [TrasladoController::class, 'index']);
        Route::middleware('permiso:traslados,crear')->get('/almacenes', [TrasladoController::class, 'almacenes']);
        Route::middleware('permiso:traslados,ver')->get('/{id}', [TrasladoController::class, 'show'])->whereNumber('id');
        Route::middleware('permiso:traslados,crear')->get('/borradores', [TrasladoController::class, 'borradores']);
        Route::middleware('permiso:traslados,crear')->post('/borrador', [TrasladoController::class, 'guardarBorrador']);
        Route::middleware('permiso:traslados,crear')->delete('/borrador/{id}', [TrasladoController::class, 'eliminarBorrador'])->whereNumber('id');
        Route::middleware('permiso:traslados,crear')->post('/{id}/despachar', [TrasladoController::class, 'despachar'])->whereNumber('id');
        Route::middleware('permiso:traslados,editar')->post('/{id}/recibir', [TrasladoController::class, 'recibir'])->whereNumber('id');
        Route::middleware('permiso:traslados,eliminar')->post('/{id}/anular', [TrasladoController::class, 'anular'])->whereNumber('id');
    });

    // ── Devoluciones ──────────────────────────────────────
    // A proveedor: documento con varios productos del proveedor, cada uno con su motivo.
    Route::middleware('permiso:devoluciones.proveedor,ver')->get('motivos-devolucion', [MotivoDevolucionController::class, 'index']);
    Route::middleware('permiso:devoluciones.proveedor,crear')->post('motivos-devolucion', [MotivoDevolucionController::class, 'store']);
    Route::middleware('permiso:devoluciones.proveedor,crear')->put('motivos-devolucion/{id}', [MotivoDevolucionController::class, 'update'])->whereNumber('id');

    Route::prefix('devoluciones-proveedor')->group(function () {
        Route::middleware('permiso:devoluciones.proveedor,ver')->get('/', [DevolucionProveedorController::class, 'index']);
        Route::middleware('permiso:devoluciones.proveedor,ver')->get('/{id}', [DevolucionProveedorController::class, 'show'])->whereNumber('id');
        Route::middleware('permiso:devoluciones.proveedor,crear')->post('/', [DevolucionProveedorController::class, 'store']);
    });

    // De cliente: ligada a una venta; los valores los calcula el servidor.
    Route::prefix('devoluciones-cliente')->group(function () {
        Route::middleware('permiso:devoluciones.cliente,ver')->get('/', [DevolucionClienteController::class, 'index']);
        Route::middleware('permiso:devoluciones.cliente,ver')->get('/{id}', [DevolucionClienteController::class, 'show'])->whereNumber('id');
        Route::middleware('permiso:devoluciones.cliente,crear')->get('/venta', [DevolucionClienteController::class, 'venta']);
        Route::middleware('permiso:devoluciones.cliente,crear')->post('/calcular', [DevolucionClienteController::class, 'calcular']);
        Route::middleware('permiso:devoluciones.cliente,crear')->post('/', [DevolucionClienteController::class, 'store']);
    });

    // ── Embalajes ─────────────────────────────────────────
    // editar = configurar relaciones padre → hijo; crear = convertir (armar / desarmar)
    Route::prefix('embalajes')->group(function () {
        Route::middleware('permiso:embalajes,ver')->get('/', [EmbalajeController::class, 'index']);
        Route::middleware('permiso:embalajes,ver')->get('/conversiones', [EmbalajeController::class, 'conversiones']);
        Route::middleware('permiso:embalajes,editar')->post('/', [EmbalajeController::class, 'store']);
        Route::middleware('permiso:embalajes,editar')->put('/{id}', [EmbalajeController::class, 'update'])->whereNumber('id');
        Route::middleware('permiso:embalajes,crear')->post('/{id}/convertir', [EmbalajeController::class, 'convertir'])->whereNumber('id');
    });

    // ── Informes ──────────────────────────────────────────
    // Cada familia tiene su permiso; la utilidad (con costos) tiene uno aparte.
    Route::middleware('permiso:informes.ventas,ver')->prefix('reportes/ventas')->group(function () {
        Route::get('general', [ReporteVentasController::class, 'general']);
        Route::get('proveedor', [ReporteVentasController::class, 'porProveedor']);
        Route::get('marca', [ReporteVentasController::class, 'porMarca']);
        Route::get('linea', [ReporteVentasController::class, 'porLinea']);
        Route::get('codigo', [ReporteVentasController::class, 'porCodigo']);
        Route::get('vendedor', [ReporteVentasController::class, 'porVendedor']);
        Route::get('vendedor-codigo', [ReporteVentasController::class, 'porVendedorCodigo']);
    });
    Route::middleware('permiso:informes.utilidad,ver')->get('reportes/ventas/utilidad', [ReporteVentasController::class, 'utilidad']);

    Route::middleware('permiso:informes.compras,ver')->prefix('reportes/compras')->group(function () {
        Route::get('general', [ReporteComprasController::class, 'general']);
        Route::get('proveedor', [ReporteComprasController::class, 'porProveedor']);
        Route::get('tipo', [ReporteComprasController::class, 'porTipoCompra']);
        Route::get('producto', [ReporteComprasController::class, 'porProducto']);
    });

    Route::middleware('permiso:informes.devoluciones,ver')->prefix('reportes/devoluciones')->group(function () {
        Route::get('proveedor', [ReporteDevolucionesController::class, 'proveedor']);
        Route::get('cliente', [ReporteDevolucionesController::class, 'cliente']);
    });

    Route::middleware('permiso:informes.traslados,ver')->get('reportes/traslados', [ReporteTrasladosController::class, 'general']);

    Route::middleware('permiso:pagos.transferencias,ver')->prefix('reportes/transferencias')->group(function () {
        Route::get('resumen', [ReporteTransferenciasController::class, 'resumen']);
        Route::get('estado', [ReporteTransferenciasController::class, 'porEstado']);
        Route::get('canal', [ReporteTransferenciasController::class, 'porCanal']);
        Route::get('detalle', [ReporteTransferenciasController::class, 'detalle']);
    });

    Route::middleware('permiso:informes.inventario,ver')->prefix('reportes/inventario')->group(function () {
        Route::get('valorizado', [ReporteInventarioController::class, 'valorizado']);
        Route::get('movimientos', [ReporteInventarioController::class, 'movimientos']);
    });

    Route::middleware('permiso:usuarios,ver')->get('roles', [RolController::class, 'index']);
    Route::middleware('permiso:usuarios,ver')->get('roles/catalogo-permisos', [RolController::class, 'catalogoPermisos']);
    Route::middleware('permiso:usuarios,ver')->get('roles/{id}', [RolController::class, 'show'])->whereNumber('id');
    Route::middleware('permiso:usuarios,crear')->post('roles', [RolController::class, 'store']);
    Route::middleware('permiso:usuarios,editar')->put('roles/{id}', [RolController::class, 'update'])->whereNumber('id');
    Route::middleware('permiso:usuarios,eliminar')->delete('roles/{id}', [RolController::class, 'destroy'])->whereNumber('id');
    Route::middleware('permiso:usuarios,editar')->put('roles/{id}/permisos', [RolController::class, 'asignarPermisos'])->whereNumber('id');

});
