# Disarlsoft (DISARBEL) — software de inventarios multi-almacén

Un solo cliente. Laravel (API) + Vue 3 + PostgreSQL. Responde siempre en español.
Se exige rigor en seguridad, escalabilidad y modularidad; al terminar cada módulo, anota observaciones de buenas prácticas.

## Estructura
- `backend/`  Laravel, API REST con JWT. Base de datos `inventarios_disarlsoft` (PostgreSQL, puerto 5432).
- `frontend/` Vue 3 + Vite + Tailwind 4 + Pinia + Vue Router + axios.
- Windows con WAMP y PowerShell. Usar `npm.cmd` (PowerShell bloquea `npm.ps1`). Composer puede no estar en el PATH.

## Arranque
- Backend: `cd backend; php artisan serve`
- Frontend: `cd frontend; npm.cmd run dev`
- Build: `npm.cmd run build`
- Pruebas frontend (listar los archivos; pasar la carpeta `tests/` sola falla):
  `node --test tests/precios.test.js tests/entrada.test.js tests/carrito.test.js tests/autoguardado.test.js tests/ventasAbiertas.test.js tests/fechas.test.js tests/inventario.test.js tests/compras.test.js tests/traslados.test.js tests/embalajes.test.js tests/devoluciones.test.js tests/informes.test.js tests/usuarios.test.js tests/pagos.test.js`
- Pruebas backend: `php artisan test`
- Instalación nueva (base vacía): `php artisan migrate --seed --force` (tablas, roles, permisos, motivos de devolución) y luego `php artisan instalar:admin` (primer administrador y primer almacén; pide la contraseña). Nunca se modifica una migración ya aplicada en producción: los cambios van en migraciones nuevas.
- Copia de seguridad: `php artisan respaldo:crear` (pg_dump a `storage/app/respaldos`, retención `RESPALDO_DIAS`; programada a diario a `RESPALDO_HORA`; en Windows hay que programar `php artisan schedule:run` cada minuto o el comando directamente). Ruta de pg_dump en `PG_DUMP_PATH`; todo se lee de `config/respaldo.php`. Con `config:cache`, `env()` solo funciona dentro de `config/` (lo vigila `tests/Unit/SinEnvFueraDeConfigTest.php`).

## Producción
- Servidor VENTAS02 compartido con otro sistema (`c:\wamp64\www`, puerto 3031, PHP 8.3.28 como módulo de Apache; WampServer 3.4.0, PostgreSQL 18.1, 32 GB). **No se cambia nada de ese sistema**: Disarlsoft usa PHP 8.3.28 por FCGI solo en su VirtualHost (con su propio `php.ini`), carpeta `C:\sistemas\disarlsoft` (fuera de `www`), base y usuario de PostgreSQL propios (`disarlsoft`).
- Un solo puerto publicado: `https://disarbel.duckdns.org:8081` sirve `frontend/dist` y pasa `/api/` por proxy a la API en `127.0.0.1:8080` (no accesible desde la red; `mod_remoteip` da la IP real). El frontend se compila en el servidor con `VITE_API_URL=/api` (`frontend/.env.production.local`), sin CORS. HTTPS con DuckDNS + Let's Encrypt (Posh-ACME), renovación, DuckDNS y respaldo como tareas de SYSTEM; scripts, certificado y token en `C:\sistemas\tareas-disarlsoft`.
- Reiniciar solo Apache (WAMP → Apache → Servicio), nunca «todos los servicios»: MySQL se traba y Apache no vuelve.
- En el servidor, los comandos de PHP van con la ruta completa de PHP 8.3 (el `php` de la consola es el 8.0.30).
- Guía completa de instalación y actualización: `docs/instalacion-produccion.md`.
- Se desarrolla y prueba en el equipo de desarrollo; al servidor solo llegan cambios por `git pull`. En el servidor no se edita código ni se corren comandos destructivos sobre la base sin respaldo previo.

## Reglas del proyecto
- Zona horaria `America/Bogota` (`APP_TIMEZONE`; `config/app.php` la lee). Idioma `es`: mensajes de validación en `lang/es/validation.php` (patrón «El campo …», nombres de campo en `attributes`).
- CORS: solo los orígenes de `CORS_ALLOWED_ORIGINS` (.env); se expone `Content-Disposition`.
- Una sola base de datos; las tablas transaccionales llevan `id_almacen`. El stock por almacén está en `inventario_almacen`; toda variación se registra en `inventario_movimientos`.
- Autenticación JWT (PHPOpenSourceSaver/jwt-auth): TTL 15 min, lista negra activa, refresh; el frontend renueva la sesión mientras hay actividad.
- Permisos dinámicos por módulo y acción (`modulos`, `permisos`, `rol_permiso`). Rutas con middleware `permiso:modulo,accion` y `almacen`. Roles: admin, cajero, bodeguero, encargado de inventario, vendedor.
- **Los precios solo se calculan en el servidor** (`app/Services/CalculadoraPrecio.php`). El navegador envía id de producto, cantidad y descuentos, nunca precios ni totales. `frontend/src/modules/ventas/precios.js` es una copia solo para mostrar; ambas se comprueban con `backend/tests/fixtures/precios.json`. Si cambia la fórmula, cambia en las dos y se actualizan las pruebas. La docena admite decimales (bonificaciones, ej. 12,827; `numeric(8,4)`) y la utilidad va hasta 5 (500 %).
- Concurrencia: transacciones, `lockForUpdate`, `pg_advisory_xact_lock` para el consecutivo `doc_venta` (nunca se reutiliza). Soft deletes.
- Tarjetas de descuento en Vender: código de barras Code 128 `DTOL` + 2 dígitos (al último producto agregado) o `DTOC` + 2 dígitos (a toda la venta); `00` quita el descuento. Solo porcentajes de `DESCUENTOS_LINEA` / `DESCUENTOS_CARRITO`. Se interpreta en `ventas/entrada.js` (`analizarCodigoDescuento`); el servidor valida igual que un descuento elegido a mano.
- Pagos por transferencia: medio de pago al cobrar (efectivo / transferencia / mixto). Con transferencia la venta queda `por_validar` (sin número ni inventario, no editable) y se cierra con `Services\CierreVenta` cuando el pago se valida: solo con una notificación de Bancolombia con firma DKIM válida (`FirmaCorreo`: solo cuenta el primer `Authentication-Results` de `mx.google.com`), leída del buzón dedicado por IMAP (`LectorCorreoBanco`, librería `webklex/php-imap`; reenvío AUTOMÁTICO, nunca manual), a la cuenta `TRANSFERENCIAS_CUENTA`, del mismo valor y dentro de la ventana. Cruce en `CruceTransferencias` (ante ambigüedad, dudoso; nunca adivina); una notificación sirve a un solo pago. Validar/rechazar a mano: `pagos.transferencias:aprobar`, con nota, nunca lo propio salvo admin. A las 24 h sin validar: no validado (se puede validar a mano después). SMS no se usan (no se puede verificar su origen). La foto del comprobante es evidencia, no prueba. Comando `transferencias:revisar` cada minuto.
- Vender por debajo del valor mínimo exige autorización de un administrador (permiso `ventas.aprobar`), con límite de intentos.
- Ventas: el carrito se guarda como borrador en la base de datos en cada cambio (sobrevive a cortes de luz); puede haber varias ventas abiertas a la vez. Un borrador solo lo ve quien lo creó (o un admin).
- Anular una venta devuelve el inventario; se rechaza si ya tiene devoluciones de cliente.
- No se envían costos ni utilidades a quien consulta ventas ni inventario.
- Inventario: en todo el sistema, las existencias cambian solo por `app/Services/Inventario.php` (bloquea la fila, registra el movimiento; debe ir dentro de una transacción). Los ajustes manuales se solicitan (`inventario.ajustes:crear`) y los aprueba otra persona (`aprobar`); nadie aprueba lo suyo salvo un admin. Ventas usan `permitirNegativo: true`; nada más puede dejar negativos. Referencias de movimientos: `V-`, `ANULACION-V-`, `AJ-`, `TOMA-`, `FAC-` (compra), `NOV-` (novedad de compra), `TRAS-` (traslado), `EMB-` (conversión de embalaje), `DEVCLI-` (devolución de cliente), `DEVPROV-` (devolución a proveedor).
- Tomas físicas: una abierta por almacén (índice parcial), completa o parcial por línea, marca y/o proveedor (no se agregan productos fuera del alcance; el cierre solo ajusta los de la toma). La diferencia se mide contra el stock al contar y se aplica sobre el stock al cerrar, así no se pierden las ventas hechas con la toma abierta; el cierre nunca deja negativos. Escáner = suma; conteo manual = reemplaza.
- Ventas puede dejar existencias negativas (con advertencia); los ajustes negativos no.
- Compras: orden (abierta → cerrada/anulada) → factura (registrada → procesada/anulada; con o sin orden, una factura vigente por orden, número único por proveedor salvo anuladas) → Recibir (comparar y procesar) → novedades. Comparativo y proceso usan el mismo cálculo (`app/Services/ComparadorCompra.php`): con orden entra el mínimo entre pedido y facturado; el resto queda como novedad sobrante/faltante. Resolver una novedad con "ingresar" siempre suma (nunca resta); "descartar" no mueve. Consecutivo `OC-ALM-AAAAMMDD-NNNN` con `pg_advisory_xact_lock`. Nada se borra: se anula con motivo. Compras ya usa `Services\Inventario`.
- Traslados: se arman como borrador en la BD (estado `borrador`, guardado automático en cada cambio con `ventas/autoguardado.js`; solo lo ve su creador o un admin; sin destino mientras es borrador; no toca existencias). Luego, en dos pasos: despachar (`traslados:crear`, quien opera en el origen) saca del origen y deja "en_transito"; recibir (`traslados:editar`, quien opera en el destino) mete lo que llegó, nunca más de lo enviado, y si falta exige observación; anular (`traslados:eliminar`, solo en tránsito, desde el origen) devuelve al origen. No deja negativos en el origen. Cálculo de la recepción en `app/Services/RecepcionTraslado.php`. Las acciones de permiso son una lista cerrada en la BD (`ver, crear, editar, eliminar, exportar, aprobar`).
- Embalajes: relación padre → hijo con factor (una por pareja de productos, sin la inversa; se desactiva, no se borra; `embalajes:editar`). Convertir (`embalajes:crear`): desarmar (salen N padres, entran N × factor hijos) o armar (al revés); se escribe siempre N padres. Cada conversión queda en `conversiones_embalaje` con el factor usado; movimientos `embalaje_salida`/`embalaje_entrada`. Cálculo en `app/Services/Embalaje.php`, copia para mostrar en `frontend/src/modules/embalajes/embalajes.js` (mismos casos de prueba).
- Devoluciones de cliente: documento ligado a una venta pagada, en el almacén de la venta; varios productos devueltos (cada uno: vuelve o no a la venta) y varios de cambio. El navegador envía solo qué y cuánto; el servidor calcula lo devuelto (a lo pagado, el último cierra exacto contra `total_linea`), el cambio (al precio de hoy, redondeado al peso) y la compensación, que se deduce: dinero / cambio / combinado (mixto) / cobro si el cambio vale más (`app/Services/DevolucionCliente.php`; vista previa en `POST devoluciones-cliente/calcular`). Bloquea la venta (`lockForUpdate`) como la anulación. El cambio no deja negativos.
- Devoluciones a proveedor: documento con varios productos del proveedor, motivo por producto (catálogo `motivos_devolucion`, se desactivan), costo de referencia guardado; no deja negativos.
- Informes: una sola pantalla (`frontend/src/modules/informes/InformeView.vue`) configurada por familia en `informes.js` (columnas, pestañas, permiso por vista); exportación CSV en el navegador (`;`, BOM, coma decimal, celdas protegidas contra fórmulas) con permiso `exportar`. Ventas muestran vendido, devuelto y neto. La utilidad (costos) exige `informes.utilidad`, aparte de `informes.ventas`, y descuenta lo devuelto. El valorizado de inventario va almacén por almacén (los negativos no restan) con `CalculadoraPrecio::costoNeto`. Filtros validados con `Controller::validarFiltrosInforme`.
- Usuarios: solo un admin crea, edita, desactiva o cambia la contraseña de un admin, o asigna el rol admin; nadie cambia su propio rol, almacenes ni estado; quien no es admin solo pone o quita almacenes en los que él opera; siempre queda un admin activo. Contraseñas: mínimo 8, con letras y números. Nada se borra: se desactiva. `usuario.sesion_version` viaja en el token (claim `sv`); desactivar, cambiar contraseña o rol la incrementa y el middleware `activo` (en todas las rutas autenticadas) rechaza los tokens viejos, también los renovados. Al probar con varios usuarios en un mismo proceso, reiniciar `Auth::forgetGuards()` y `app('tymon.jwt')->unsetToken()` entre peticiones.
- Roles: solo un admin asigna permisos; al guardar, cualquier acción agrega el «ver» de su módulo. El rol admin no se configura.
- Almacenes: se desactivan, no se borran, y solo sin pendientes (existencias, traslados, tomas abiertas, órdenes, facturas por recibir, ventas sin cobrar, ajustes por aprobar). En un almacén inactivo no se registran operaciones (`VerificarAlmacen`, también para el admin); quien no es admin solo ve sus almacenes activos.
- El middleware `permiso` acepta varios módulos: `permiso:mod_a|mod_b,accion` (basta uno).

## Convenciones del frontend
- Módulos en `src/modules/<modulo>/` con su `api.js`. Pantallas nuevas se registran en `IMPLEMENTADAS` de `src/router/index.js`; las rutas del menú sin pantalla muestran "en construcción".
- Componentes reutilizables: `useListado`, `useAvisos`, `ModalDialog`, `FormField`, `PaginationBar`, `mensajeError`, `formatoMoneda`.
- Estilos: tokens ink/plum/mist/jade/honey/crimson y clases `.campo`, `.btn-primario`, `.btn-secundario`. Accesibilidad: etiquetas, `role`, foco, teclado.
- Imports con alias `@/` (no rutas relativas largas). Lógica pura en archivos `.js` con pruebas `node:test`.

## Avance
Hecho y verificado: login/JWT, permisos, Administración (productos, marcas, líneas, proveedores, clientes), Ventas (Vender con autoguardado y varias ventas, Ventas realizadas con detalle y anulación), informes de ventas en el backend, Inventario (existencias con exportación CSV y stock mínimo, movimientos, tomas físicas con escáner, ajustes con aprobación), Compras (órdenes con PDF, facturas con lector, recibir con comparación, novedades), Traslados (borrador en la base de datos con guardado automático, despacho con lector, recepción con diferencias, anulación), Embalajes (relaciones, armar/desarmar con historial), Devoluciones (de cliente con cambio/dinero/mixto calculado en el servidor; a proveedor con motivos), Informes (ventas, utilidad, compras, devoluciones, traslados, inventario valorizado y movimientos, con CSV), Usuarios (con protección contra escalada de privilegios y cierre de sesiones), Roles y permisos (matriz por módulo y acción), Almacenes, Pagos por transferencia validados con la notificación de Bancolombia (con informe).

Pendiente: los módulos del menú están completos; quedan los pendientes menores.

Instalado en producción el 8-dic-2026 (ver `docs/instalacion-produccion.md`).

Pendientes menores: certificado vence el 8-mar-2027 (se renueva solo; revisar `C:\sistemas\tareas-disarlsoft\renovacion.log`); registro DNS local en el router para trabajar sin internet desde celulares. Los datos de prueba anteriores al 4-dic-2026 tienen horas en UTC (la zona horaria no se aplicaba).

## Cómo trabajar aquí
- Entregar cambios completos y probados; correr las pruebas y el build antes de dar algo por terminado.
- Si el editor reescribe imports (extensión de importaciones automáticas de VS Code), revisar con:
  `Get-ChildItem src -Recurse -Include *.vue,*.js | Select-String "\.vue/index|\.\./\.\./modules"`
