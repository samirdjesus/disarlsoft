# Instalación en producción (servidor con WAMP compartido)

Guía para montar Disarlsoft en el servidor de producción **sin afectar el otro sistema** que ya corre allí.

## El servidor

| Dato | Valor |
|---|---|
| WampServer | 3.4.0 |
| PHP del sistema que ya existe | 8.0.30 — **no se cambia** |
| PHP que necesita Disarlsoft | 8.3 o superior (Laravel y jwt-auth lo exigen) → se instala aparte y se usa **solo** en el sitio nuevo (modo FCGI) |
| PostgreSQL | 18.1 (la misma versión del desarrollo) |
| RAM | 32 GB |
| Carpeta del sistema | `C:\sistemas\disarlsoft` (fuera de `c:\wamp64\www`, para que el sitio viejo no pueda servir el `.env`) |
| API (backend) | puerto 8080 |
| Pantallas (frontend) | puerto 8081 |

En los comandos, `IP_DEL_SERVIDOR` es la IP del servidor y `8.3.X` la versión exacta de la carpeta de PHP instalada.

## Paso 0. Respaldo de lo que existe
Copiar `httpd.conf`, `conf\extra\httpd-vhosts.conf`, `pg_hba.conf` y sacar un `pg_dump` de la base del sistema actual. Es la vía de regreso.

## Paso 1. PHP 8.3 sin cambiar el actual
1. Instalar el complemento **PHP 8.3.x para WampServer** (wampserver.aviatechno.net) y, si lo pide, los paquetes Visual C++.
2. **No cambiar** la versión de PHP en el menú de WAMP (sigue 8.0.30).
3. WAMP → Apache → Módulos → activar `fcgid_module`.
4. En `c:\wamp64\bin\php\php8.3.X\php.ini` (no `phpForApache.ini`) activar: `pdo_pgsql`, `pgsql`, `mbstring`, `openssl`, `fileinfo`, `curl`, `intl`, `gd`, `zip`, `sodium`.

## Paso 2. Código
```powershell
git clone https://github.com/samirdjesus/disarlsoft.git C:\sistemas\disarlsoft
```

## Paso 3. Base de datos y usuario propios (como `postgres`)
```sql
CREATE ROLE disarlsoft LOGIN PASSWORD 'una-contraseña-larga-y-única';
CREATE DATABASE inventarios_disarlsoft OWNER disarlsoft ENCODING 'UTF8' TEMPLATE template0;
```
No hace falta tocar `pg_hba.conf`. Nunca usar el usuario `postgres` en el `.env`.

## Paso 4. Backend (siempre con PHP 8.3 por ruta completa: el `php` de la consola es el 8.0)
```powershell
$php = "C:\wamp64\bin\php\php8.3.X\php.exe"
cd C:\sistemas\disarlsoft\backend
& $php C:\ProgramData\ComposerSetup\bin\composer.phar install --no-dev --optimize-autoloader
copy .env.example .env
```
En `.env`:
```
APP_ENV=production
APP_DEBUG=false
LOG_LEVEL=warning
APP_URL=http://IP_DEL_SERVIDOR:8080
DB_DATABASE=inventarios_disarlsoft
DB_USERNAME=disarlsoft
DB_PASSWORD=la-contraseña-del-paso-3
CORS_ALLOWED_ORIGINS=http://IP_DEL_SERVIDOR:8081
PG_DUMP_PATH="C:/Program Files/PostgreSQL/18/bin/pg_dump.exe"
```
Luego:
```powershell
& $php artisan key:generate
& $php artisan jwt:secret
& $php artisan migrate --seed --force
& $php artisan instalar:admin
& $php artisan config:cache
& $php artisan route:cache
& $php artisan view:cache
```

## Paso 5. Frontend (se compila en el equipo de desarrollo)
`frontend/.env.production`:
```
VITE_API_URL=http://IP_DEL_SERVIDOR:8080/api
```
`npm.cmd run build` y copiar `dist` a `C:\sistemas\disarlsoft\frontend\dist`. El servidor no necesita Node.

## Paso 6. Apache: dos sitios nuevos (sin tocar los existentes)
Verificar puertos libres: `netstat -ano | findstr ":8080 :8081"` (no debe mostrar nada).

`httpd.conf`, junto a los demás `Listen`:
```apache
Listen 0.0.0.0:8080
Listen 0.0.0.0:8081
```
Al final de `httpd-vhosts.conf`:
```apache
# ── Disarlsoft: API (PHP 8.3 solo para este sitio) ──
<VirtualHost *:8080>
    ServerName disarlsoft-api
    DocumentRoot "C:/sistemas/disarlsoft/backend/public"
    <IfModule fcgid_module>
        Define FCGIPHPVERSION "8.3.X"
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
        Require all granted
    </Directory>
</VirtualHost>

# ── Disarlsoft: pantallas (archivos estáticos, sin PHP) ──
<VirtualHost *:8081>
    ServerName disarlsoft
    DocumentRoot "C:/sistemas/disarlsoft/frontend/dist"
    <Directory "C:/sistemas/disarlsoft/frontend/dist/">
        Require all granted
        FallbackResource /index.html
    </Directory>
</VirtualHost>
```
- El bloque `fcgid` sigue el patrón de WAMP; se puede generar con su asistente (`http://localhost/add_vhost.php`, PHP 8.3 en modo FCGI) y comparar.
- Laravel necesita `rewrite_module`. Si estuviera apagado, antes de encenderlo revisar los `.htaccess` del sistema viejo (empezarían a aplicarse).
- Solo red local: cambiar `Require all granted` por `Require ip 192.168.1` (según la red).
- Reiniciar Apache **fuera del horario** (el sitio viejo se cae unos segundos) y abrir el firewall:
```powershell
New-NetFirewallRule -DisplayName "Disarlsoft" -Direction Inbound -Protocol TCP -LocalPort 8080,8081 -Action Allow
```

## Paso 7. Respaldo diario
```powershell
schtasks /Create /TN "Disarlsoft respaldo" /SC DAILY /ST 23:30 /RU SYSTEM /TR "C:\wamp64\bin\php\php8.3.X\php.exe C:\sistemas\disarlsoft\backend\artisan respaldo:crear"
```
Copiar de vez en cuando `backend\storage\app\respaldos` fuera del servidor.

## Paso 8. Comprobar
1. El sistema viejo sigue funcionando igual.
2. Crear un momento `backend\public\v.php` con `<?php echo PHP_VERSION;`, abrir `http://IP_DEL_SERVIDOR:8080/v.php` (debe decir 8.3.X) y **borrarlo**.
3. Abrir `http://IP_DEL_SERVIDOR:8081`, entrar con el administrador y probar una operación.

## Actualizar después (cambios hechos y probados en el equipo de desarrollo)
```powershell
$php = "C:\wamp64\bin\php\php8.3.X\php.exe"
cd C:\sistemas\disarlsoft\backend
& $php artisan respaldo:crear
& $php artisan down
git pull
& $php C:\ProgramData\ComposerSetup\bin\composer.phar install --no-dev --optimize-autoloader
& $php artisan migrate --force
& $php artisan config:cache
& $php artisan route:cache
& $php artisan view:cache
# si cambió el frontend: copiar el dist nuevo
& $php artisan up
```
Una migración que ya corrió en producción no se edita nunca: los cambios a la base van en migraciones nuevas.
