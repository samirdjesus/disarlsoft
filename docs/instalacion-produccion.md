# Instalación en producción (servidor con WAMP compartido)

Guía para montar Disarlsoft en el servidor de producción **sin afectar el otro sistema** que ya corre allí.
Refleja la instalación real del 8-dic-2026 en el servidor VENTAS02.

## El servidor

| Dato | Valor |
|---|---|
| WampServer | 3.4.0, Apache 2.4.65 |
| Sistema que ya existe | `c:\wamp64\www`, puerto **3031**, PHP **8.3.28 como módulo de Apache** (lee `apache2.4.65\bin\php.ini`), base en PostgreSQL — **no se cambia** |
| PHP de la consola | 8.0.30 (está en el PATH; no sirve para Disarlsoft) → los comandos usan la ruta completa de PHP 8.3 |
| PHP de Disarlsoft | `c:\wamp64\bin\php\php8.3.28`, por **FCGI** solo en su sitio, con su propio `php.ini` |
| PostgreSQL | 18.1 (la misma versión del desarrollo) |
| Carpeta del sistema | `C:\sistemas\disarlsoft` (fuera de `c:\wamp64\www`, para que el sitio viejo no pueda servir el `.env`) |
| Tareas, certificado y secretos | `C:\sistemas\tareas-disarlsoft` (solo SYSTEM, Administradores y el usuario del servidor) |
| IP en la oficina | 10.144.137.164 (reservada en el router) |
| Dirección del sistema | `https://disarbel.duckdns.org:8081` (dentro y fuera de la oficina) |

## Esquema: un solo puerto publicado

```
Navegador ──► :8081 HTTPS (Apache)
                ├─ /        → C:\sistemas\disarlsoft\frontend\dist
                └─ /api/*   → proxy → 127.0.0.1:8080 (Laravel, PHP 8.3 por FCGI)
```
- El frontend se compila con `VITE_API_URL=/api`: no lleva IP ni dominio, y no hay CORS (mismo origen).
- El 8080 solo escucha en `127.0.0.1`: desde la red no se llega a la API directamente.
- `mod_remoteip` en el sitio 8080 entrega a Laravel la IP real del cliente (límite de intentos de inicio de sesión por persona). En ese sitio **no** usar `Require local`: con remoteip la IP ya no es local y Apache responde 403.
- En el router y el firewall solo se abre el **8081**.

## Paso 0. Respaldo de lo que existe
Copiar `httpd.conf`, `conf\extra\httpd-vhosts.conf`, `apache2.4.65\bin\php.ini`, `pg_hba.conf` y sacar un `pg_dump` de la base del sistema actual (como `postgres`, en una consola propia porque pide contraseña). Es la vía de regreso.

## Paso 1. PHP 8.3 sin cambiar el sitio viejo
1. Si no está, instalar el complemento **PHP 8.3.x para WampServer** (wampserver.aviatechno.net). **No cambiar** la versión de PHP del menú de WAMP.
2. Verificar que `fcgid_module` y `rewrite_module` estén cargados en `httpd.conf`.
3. En `c:\wamp64\bin\php\php8.3.28\php.ini` (no el de Apache) activar `pdo_pgsql` y `pgsql` (y que estén `mbstring`, `openssl`, `fileinfo`, `curl`, `intl`, `gd`, `zip`, `sodium`). **Desactivar Xdebug** (`zend_extension=...php_xdebug...`): en producción lo hace todo lento. Ese `php.ini` solo lo leen la consola de 8.3 y el FCGI de Disarlsoft.

## Paso 2. Código
```powershell
git clone https://github.com/samirdjesus/disarlsoft.git C:\sistemas\disarlsoft
```

## Paso 3. Base de datos y usuario propios (como `postgres`)
```sql
CREATE ROLE disarlsoft LOGIN PASSWORD 'una-contraseña-larga-y-única';
CREATE DATABASE inventarios_disarlsoft OWNER disarlsoft ENCODING 'UTF8' TEMPLATE template0;
```
No hace falta tocar `pg_hba.conf`. Nunca usar el usuario `postgres` en el `.env`. Conviene generar la contraseña al azar, escribirla directo en el `.env` y en un script SQL temporal que se corre con `psql -U postgres -f` y luego se borra.

## Paso 4. Backend (siempre con PHP 8.3 por ruta completa)
```powershell
$php = "C:\wamp64\bin\php\php8.3.28\php.exe"
cd C:\sistemas\disarlsoft\backend
& $php C:\ProgramData\ComposerSetup\bin\composer.phar install --no-dev --optimize-autoloader
copy .env.example .env
```
En `.env` (`.env.example` ya trae PostgreSQL y `JWT_TTL=15`):
```
APP_NAME=Disarlsoft
APP_ENV=production
APP_DEBUG=false
APP_URL=https://disarbel.duckdns.org:8081
LOG_STACK=daily
LOG_LEVEL=warning
DB_PASSWORD=la-contraseña-del-paso-3
CORS_ALLOWED_ORIGINS=https://disarbel.duckdns.org:8081
PG_DUMP_PATH="C:/Program Files/PostgreSQL/18/bin/pg_dump.exe"
JWT_TTL=15
```
Luego:
```powershell
& $php artisan key:generate
& $php artisan jwt:secret
& $php artisan migrate --seed --force
& $php artisan instalar:admin     # interactivo: primer administrador y primer almacén
& $php artisan config:cache
& $php artisan route:cache
& $php artisan view:cache
```
Con `config:cache`, `env()` solo funciona dentro de `config/`; todo lo demás lee `config()` (lo vigila `tests/Unit/SinEnvFueraDeConfigTest.php`).

## Paso 5. Frontend (se compila en el servidor)
Node LTS está instalado en el servidor. Crear `frontend\.env.production.local` (git lo ignora):
```
VITE_API_URL=/api
```
```powershell
cd C:\sistemas\disarlsoft\frontend
npm.cmd ci
npm.cmd run build      # deja frontend\dist
```

## Paso 6. Apache: dos sitios nuevos (sin tocar los existentes)
Verificar puertos libres: `netstat -ano | findstr ":8080 :8081"`.

`httpd.conf`:
- Junto a los demás `Listen`:
  ```apache
  Listen 127.0.0.1:8080
  Listen 0.0.0.0:8081
  ```
- Quitar el `#` de: `proxy_module`, `proxy_http_module`, `remoteip_module`, `socache_shmcb_module`, `ssl_module`. Solo actúan donde se configuran; el sitio viejo no usa proxy ni `.htaccess`.

Al final de `httpd-vhosts.conf`:
```apache
# ── Disarlsoft: API (PHP 8.3 por FCGI; solo escucha en 127.0.0.1) ──
<VirtualHost *:8080>
    ServerName disarlsoft-api
    DocumentRoot "C:/sistemas/disarlsoft/backend/public"
    # La IP real del cliente llega en X-Forwarded-For desde el proxy del puerto 8081
    RemoteIPHeader X-Forwarded-For
    RemoteIPInternalProxy 127.0.0.1 ::1
    <IfModule fcgid_module>
        Define FCGIPHPVERSION "8.3.28"
        FcgidInitialEnv PHPRC ${PHPROOT}${FCGIPHPVERSION}
        <Files ~ "\.php$">
            Options +Indexes +Includes +FollowSymLinks +MultiViews +ExecCGI
            AddHandler fcgid-script .php
            FcgidWrapper "${PHPROOT}${FCGIPHPVERSION}/php-cgi.exe" .php
        </Files>
    </IfModule>
    <Directory "C:/sistemas/disarlsoft/backend/public/">
        Options +FollowSymLinks
        AllowOverride All
        # El puerto 8080 solo escucha en 127.0.0.1 (Listen); no usar Require local: remoteip cambia la IP
        Require all granted
    </Directory>
</VirtualHost>

SSLSessionCache "shmcb:C:/wamp64/bin/apache/apache2.4.65/logs/ssl_scache(512000)"
<VirtualHost *:8081>
    ServerName disarbel.duckdns.org
    ServerAlias disarlsoft
    SSLEngine on
    SSLCertificateFile "C:/sistemas/tareas-disarlsoft/certificado/fullchain.cer"
    SSLCertificateKeyFile "C:/sistemas/tareas-disarlsoft/certificado/cert.key"
    SSLProtocol -all +TLSv1.2 +TLSv1.3
    # Quien entre por http:// a este puerto se envía a la dirección https
    ErrorDocument 400 "https://disarbel.duckdns.org:8081/"
    RequestHeader set X-Forwarded-Proto "https"
    DocumentRoot "C:/sistemas/disarlsoft/frontend/dist"
    ProxyRequests Off
    ProxyPreserveHost On
    ProxyTimeout 120
    ProxyPass        "/api/" "http://127.0.0.1:8080/api/"
    ProxyPassReverse "/api/" "http://127.0.0.1:8080/api/"
    Header always set X-Content-Type-Options "nosniff"
    Header always set X-Frame-Options "DENY"
    Header always set Referrer-Policy "same-origin"
    <Directory "C:/sistemas/disarlsoft/frontend/dist/">
        Options -Indexes
        Require all granted
        FallbackResource /index.html
    </Directory>
    <Files "index.html">
        Header set Cache-Control "no-cache"
    </Files>
</VirtualHost>
```
- Antes de reiniciar: `C:\wamp64\bin\apache\apache2.4.65\bin\httpd.exe -t` debe decir `Syntax OK`. Los archivos de Apache usan finales de línea CRLF: editarlos con un editor normal o un script que los conserve.
- Reiniciar **solo Apache** (WAMP → Apache → Servicio → Reiniciar servicio), fuera del horario: el sitio viejo se cae unos segundos. **No** usar «Reiniciar todos los servicios»: el servicio de MySQL se traba al detenerse y Apache no vuelve a arrancar.
- Firewall (consola de administrador) y, en el router, redirigir el 8081 a 10.144.137.164:
```powershell
New-NetFirewallRule -DisplayName "Disarlsoft" -Direction Inbound -Protocol TCP -LocalPort 8081 -Action Allow
```

## Paso 7. HTTPS gratis (DuckDNS + Let's Encrypt)
1. En https://www.duckdns.org crear el subdominio `disarbel` con la IP pública. Guardar el token **solo** en `C:\sistemas\tareas-disarlsoft\duckdns-token.txt` (es un secreto: no en git ni en mensajes).
2. Certificado con **Posh-ACME** (validación por DNS: no hace falta abrir el puerto 80). El módulo se copia a `tareas-disarlsoft\modulos` y sus datos van en `tareas-disarlsoft\posh-acme` (`POSHACME_HOME`), con `Set-PAAccount -UseAltPluginEncryption` para que la tarea de SYSTEM pueda leer el token:
```powershell
$env:POSHACME_HOME = "C:\sistemas\tareas-disarlsoft\posh-acme"
Import-Module "C:\sistemas\tareas-disarlsoft\modulos\Posh-ACME\4.36.0\Posh-ACME.psd1"
Set-PAServer LE_PROD
New-PAAccount -AcceptTOS
Set-PAAccount -UseAltPluginEncryption
$tok = ConvertTo-SecureString ((Get-Content C:\sistemas\tareas-disarlsoft\duckdns-token.txt -Raw).Trim()) -AsPlainText -Force
New-PACertificate 'disarbel.duckdns.org' -Plugin DuckDNS -PluginArgs @{ DuckToken = $tok; DuckDomain = 'disarbel' } -DnsSleep 60
```
3. Copiar `fullchain.cer` y `cert.key` a `tareas-disarlsoft\certificado` (rutas fijas que usa Apache).
4. Permisos de la carpeta: solo SYSTEM, Administradores y el usuario del servidor (`icacls ... /inheritance:r /grant:r` en la carpeta y `/reset /T` en su contenido, para que los archivos hereden).
5. Scripts en `tareas-disarlsoft`: `duckdns-actualizar.ps1` (mantiene la IP), `renovar-certificado.ps1` (`Submit-Renewal`; si hay certificado nuevo lo copia, prueba la configuración y recarga Apache con `httpd -k restart -n wampapache64`; anota en `renovacion.log`).

## Paso 8. Tareas programadas (consola de administrador)
```powershell
schtasks /Create /TN "Disarlsoft respaldo" /SC DAILY /ST 23:30 /RU SYSTEM /TR "C:\sistemas\tareas-disarlsoft\respaldo.bat"
schtasks /Create /TN "Disarlsoft DuckDNS" /SC MINUTE /MO 5 /RU SYSTEM /TR "powershell -NoProfile -ExecutionPolicy Bypass -File C:\sistemas\tareas-disarlsoft\duckdns-actualizar.ps1"
schtasks /Create /TN "Disarlsoft certificado" /SC DAILY /ST 03:15 /RU SYSTEM /TR "powershell -NoProfile -ExecutionPolicy Bypass -File C:\sistemas\tareas-disarlsoft\renovar-certificado.ps1"
schtasks /Run /TN "Disarlsoft respaldo"
```
`respaldo.bat` corre `php artisan respaldo:crear` con PHP 8.3 y anota en `backend\storage\logs\respaldo.log`. Los respaldos quedan en `backend\storage\app\respaldos`: copiarlos fuera del servidor de vez en cuando. Las tareas de SYSTEM solo se ven desde una consola de administrador.

## Paso 9. Comprobar
1. El sistema viejo sigue respondiendo en el 3031.
2. Crear un momento `backend\public\v.php` con `<?php echo PHP_VERSION, ' ', $_SERVER['REMOTE_ADDR'];`, abrir `http://127.0.0.1:8080/v.php` en el servidor (debe decir 8.3.28) y **borrarlo**.
3. `https://disarbel.duckdns.org:8081` abre con candado; `http://10.144.137.164:8081` redirige a esa dirección; `http://10.144.137.164:8080` no responde desde otro equipo.
4. Entrar con el administrador y probar una operación.

## Validación de pagos por transferencia (Bancolombia)
Las ventas por transferencia esperan la **notificación de Bancolombia** en un buzón dedicado (`validadorpago@gmail.com`). Solo valen correos con **firma digital (DKIM) válida del banco**. Al cobrar, el cajero elige por dónde pagó el cliente (Addi, BOLD, Bancolombia, Nequi, Davivienda o Daviplata) y adjunta la **foto del comprobante, obligatoria**. Todos los canales pagan a la **llave de la cuenta Bancolombia**, así que todos se validan solos con la notificación del banco; si no llega o hay duda, los valida una persona en *Pagos por transferencia*. Cuando el pago queda validado, la caja suena (el equipo debe tener el sonido activado).

**1. Reenvío AUTOMÁTICO (no manual) desde la cuenta que recibe las notificaciones** (`disarbel2015@gmail.com`). Un reenvío manual («Fwd:») pierde la firma del banco y no sirve.
- Configuración → *Reenvío y correo POP/IMAP* → *Añadir una dirección de reenvío* → el buzón dedicado (confirmar con el código).
- Filtro: *De* `alertasynotificaciones@an.notificacionesbancolombia.com` → *Reenviar a* el buzón dedicado.
- Comprobar con la primera notificación reenviada: en el buzón dedicado, ⋮ → *Mostrar original*: `Authentication-Results` de `mx.google.com` debe decir `dkim=pass header.i=@…notificacionesbancolombia.com`. Si el dominio fuera otro, ajustarlo en `TRANSFERENCIAS_DOMINIOS_FIRMA`.

**2. Buzón dedicado:** activar la *verificación en dos pasos* y crear una **contraseña de aplicación** (Cuenta de Google → Seguridad → Contraseñas de aplicaciones). Esa clave solo sirve para leer el correo.

**3. `backend\.env`** (nunca en git):
```
TRANSFERENCIAS_IMAP_USUARIO=validadorpago@gmail.com
TRANSFERENCIAS_IMAP_CONTRASENA=la-contraseña-de-aplicación
TRANSFERENCIAS_CUENTA=0331
```
`TRANSFERENCIAS_CUENTA` son los últimos dígitos de la cuenta que recibe los pagos: transferencias a otra cuenta no validan ventas. Luego `& $php artisan config:cache`.

**4. PHP 8.3** (`c:\wamp64\bin\php\php8.3.28\php.ini`): la lectura del correo necesita las extensiones `iconv`, `libxml`, `zip`, `mbstring`, `openssl` y `fileinfo` (verificar con `& $php -m`).

**5. Permiso y roles:** `& $php artisan db:seed --class=ModulosPermisosSeeder --force` crea el permiso *Pagos por transferencia* (ver, aprobar, exportar). Darlo en *Roles y permisos* a quien valida a mano; el cajero solo necesita *Ventas*. Nadie valida un pago que registró él mismo (salvo un administrador).

**6. Tarea cada minuto** (consola de administrador). Crear `C:\sistemas\tareas-disarlsoft\transferencias.bat`:
```bat
@echo off
"C:\wamp64\bin\php\php8.3.28\php.exe" "C:\sistemas\disarlsoft\backend\artisan" transferencias:revisar >> "C:\sistemas\disarlsoft\backend\storage\logs\transferencias.log" 2>&1
```
```powershell
schtasks /Create /TN "Disarlsoft transferencias" /SC MINUTE /MO 1 /RU SYSTEM /TR "C:\sistemas\tareas-disarlsoft\transferencias.bat"
```
Además, mientras una caja espera, la pantalla pide revisar el correo cada pocos segundos (el servidor lee el buzón como mucho una vez cada 10 s). A las 24 horas sin validar, el pago queda *no validado* (se puede validar a mano después).

**7. Probar:** `& $php artisan transferencias:revisar` debe decir `Notificaciones nuevas: N` (no un error de conexión). Hacer una venta por transferencia pequeña y verla validarse sola.

### Comprobante frente a la notificación (lector Tesseract)
Al validar a mano, la pantalla lee la foto del comprobante (Bancolombia, Nequi, Daviplata u otro banco) y la compara con las notificaciones candidatas: valor, fecha y hora, cuenta destino, referencia (si la notificación la trae) y nombre de quien paga. **Solo sugiere y avisa; siempre valida una persona.** La lectura es local (la imagen no sale del servidor). Si la foto no se puede leer o es un PDF, quien valida escribe los datos a mano y se comparan igual.

1. Instalar Tesseract para Windows (consola de administrador): instalador de UB Mannheim (`tesseract-ocr-w64-setup-*.exe`, https://github.com/UB-Mannheim/tesseract/wiki). En *Additional language data* marcar **Spanish**. Ruta por defecto: `C:\Program Files\Tesseract-OCR`.
2. Comprobar: `& "C:\Program Files\Tesseract-OCR\tesseract.exe" --list-langs` debe mostrar `spa`.
3. `backend\.env`:
   ```
   TRANSFERENCIAS_TESSERACT="C:/Program Files/Tesseract-OCR/tesseract.exe"
   ```
   Luego `& $php artisan config:cache`. Opcionales: `TRANSFERENCIAS_OCR_IDIOMA` (por defecto `spa`) y `TRANSFERENCIAS_OCR_PSM` (por defecto `6`).
4. La tarea `transferencias:revisar` lee los comprobantes nuevos (3 por minuto); también se leen al abrir *Validar*. Los que fallaron antes de instalar el lector se leen con *Volver a leer*.

Sin Tesseract todo sigue funcionando: la pantalla dice «No se pudo leer la foto» y se escriben los datos a mano.

## Trabajar sin internet (en la oficina)
Sin internet el nombre `disarbel.duckdns.org` no se resuelve. En cada **PC fijo** de la oficina (no en portátiles que salen), una vez, como administrador:
```powershell
Add-Content -Path "$env:windir\System32\drivers\etc\hosts" -Value "`r`n10.144.137.164`tdisarbel.duckdns.org"
ipconfig /flushdns
```
Así se usa la misma dirección, con certificado válido, con o sin internet. Para celulares y tablets, crear ese registro en el DNS del router. De emergencia: `https://10.144.137.164:8081` aceptando la advertencia del certificado.

## Actualizar después (cambios hechos y probados en el equipo de desarrollo)
```powershell
$php = "C:\wamp64\bin\php\php8.3.28\php.exe"
cd C:\sistemas\disarlsoft\backend
& $php artisan respaldo:crear
& $php artisan down
git pull
& $php C:\ProgramData\ComposerSetup\bin\composer.phar install --no-dev --optimize-autoloader
& $php artisan migrate --force
& $php artisan db:seed --class=ModulosPermisosSeeder --force   # si hay módulos o permisos nuevos (no duplica)
& $php artisan config:cache
& $php artisan route:cache
& $php artisan view:cache
# si cambió el frontend:
cd ..\frontend; npm.cmd ci; npm.cmd run build; cd ..\backend
& $php artisan up
```
Una migración que ya corrió en producción no se edita nunca: los cambios a la base van en migraciones nuevas.
