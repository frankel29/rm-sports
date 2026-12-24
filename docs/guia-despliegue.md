# Guía de despliegue a producción

Despliegue limpio en una VM Ubuntu con Docker: AWS Lightsail 1 GB ($7/mes,
Ohio us-east-2, IP estática: en la consola de Lightsail y en `~/.rmsports-servidor` de tu PC, nunca en el repositorio). En Lightsail se puede crecer (snapshot → instancia de 2 GB) pero
no achicar, por eso se empieza en 1 GB.
Dirección: https://app.rmsports-lat.com (dominio en Cloudflare).
El repositorio es público: aquí no van contraseñas ni datos reales; los
secretos viven solo en el `.env` del servidor.

## 0. Antes de salir de tu equipo

- [ ] `php artisan test` en verde.
- [ ] Commits hechos y `git push` a `main` (el servidor clona desde GitHub).

## 1. Correo con Brevo (sin esto nadie puede entrar)

El registro, la invitación, "¿Olvidaste tu contraseña?" y el código de dos
pasos del administrador general salen por correo.

1. Crea la cuenta en brevo.com.
2. **Senders, Domains & Dedicated IPs → Domains**: agrega `rmsports-lat.com`
   y crea en Cloudflare los registros que da Brevo (TXT `brevo-code`, CNAME
   `brevo1/brevo2._domainkey` en nube **gris**, TXT `_dmarc`).
3. Cloudflare → **Email Routing**: `no-responder@rmsports-lat.com` → tu Gmail
   (para recibir verificaciones). Un solo SPF:
   `v=spf1 include:_spf.mx.cloudflare.net include:spf.brevo.com ~all`.
4. **Senders**: remitente `RM Sports <no-responder@rmsports-lat.com>`.
5. **SMTP & API → SMTP**: anota el *login* (`…@smtp-brevo.com`) y genera una
   **SMTP key** (`xsmtpsib-…`; las `xkeysib-` son de API y no sirven).

Hecho y probado el 2026-11-03.

## 2. Servidor

1. Instancia Lightsail en Ohio (us-east-2), Linux, Ubuntu 24.04 LTS, plan
   $7 (1 GB, dual-stack). En *Advanced settings* pega
   `deploy/preparar-servidor.sh` como *launch script* (Docker, rotación de
   logs de Docker, 2 GB de swap) y sube la llave pública
   `~/.ssh/rmsports_azure.pub`. Si el script no corrió (`docker --version`
   falla): `sudo bash -s < deploy/preparar-servidor.sh` desde tu PC por SSH, o
   cópialo y córrelo con sudo. Si pide reinicio
   (`/var/run/reboot-required`), `sudo reboot`.
2. *Automatic snapshots* activados a las 03:00 hora de Ecuador (guarda 7 días).
3. IP estática asignada a la instancia.
4. Firewall IPv4: 80 y 443 abiertos; 22 solo desde tu IP, con "Allow
   Lightsail browser SSH" como respaldo. En IPv6, lo mismo o sin 22.
5. DNS en Cloudflare: registro A `app` → la IP estática, nube **gris**
   (DNS only). Espera a que resuelva (`nslookup app.rmsports-lat.com`) antes
   del paso 4: el certificado HTTPS se pide al arrancar.
6. AWS Budgets: presupuesto de $12/mes con aviso al 80 %.

## 3. Código y `.env`

```bash
ssh ubuntu@<IP>
docker --version && free -h     # Docker instalado y 2 GB de swap
git clone https://github.com/frankel29/rm-sports.git /opt/rm-sports
cd /opt/rm-sports
cp .env.example .env
nano .env
```

Valores que cambian respecto a `.env.example`:

```dotenv
APP_ENV=production
APP_DEBUG=false
APP_URL=https://app.rmsports-lat.com
SERVER_NAME=app.rmsports-lat.com   # FrankenPHP pide el certificado para este nombre
LOG_LEVEL=warning
LOG_STACK=daily                    # un archivo por día; se borran solos al día 14
LOG_DAILY_DAYS=14

DB_HOST=db
DB_DATABASE=rm_sports
DB_USERNAME=rm_sports
DB_PASSWORD=<generada, ver abajo>

SESSION_SECURE_COOKIE=true
QUEUE_CONNECTION=sync              # sin worker: el código de dos pasos de Filament va en cola y se quedaría sin enviar

MAIL_MAILER=smtp
MAIL_HOST=smtp-relay.brevo.com
MAIL_PORT=587
MAIL_USERNAME=<login SMTP de Brevo>
MAIL_PASSWORD=<SMTP key de Brevo>
MAIL_FROM_ADDRESS=no-responder@rmsports-lat.com
MAIL_FROM_NAME="RM Sports"
```

- **No** pongas `DOS_PASOS_ADMIN_GENERAL` (por defecto está activo). Solo en
  una emergencia, si el correo deja de llegar: `DOS_PASOS_ADMIN_GENERAL=false`
  y reiniciar; vuelve a quitarlo apenas se arregle.
- Contraseña de la base sin que quede en pantalla ni en el historial:
  `sed -i "s/^DB_PASSWORD=.*/DB_PASSWORD=$(openssl rand -hex 24)/" .env`
- Clave de la aplicación (`APP_KEY`), **una sola vez y antes del primer
  arranque**. `php artisan key:generate` no sirve aquí: el contenedor no
  tiene el archivo `.env` (lo excluye `.dockerignore`), recibe las variables
  por `env_file`:
  `sed -i "s|^APP_KEY=.*|APP_KEY=base64:$(openssl rand -base64 32)|" .env`
  y comprueba con `grep -c '^APP_KEY=base64:' .env` (debe decir 1). Si se
  cambia después, se cierran todas las sesiones.
- `chmod 600 .env`

## 4. Arrancar

```bash
docker compose -f docker-compose.prod.yml up -d --build     # 5–10 min la primera vez
docker compose -f docker-compose.prod.yml exec app php artisan migrate --force
docker compose -f docker-compose.prod.yml exec app php artisan db:seed --force
```

`db:seed` en producción solo crea las líneas RM y GL; los datos de ejemplo
se niegan a correr. `migrate:fresh` y `db:wipe` están bloqueados en
producción.

Revisa: `https://app.rmsports-lat.com` abre el ingreso con candado.

## 5. Primer administrador general

```bash
bash deploy/crear-admin.sh
```

Usa un correo real tuyo: al entrar te llegará el código de dos pasos. Si
el código llega, el correo funciona.

## 6. El resto de la familia

Opción A: cada uno entra a `https://app.rmsports-lat.com`, toca **Crear
cuenta**, confirma su correo, y tú lo apruebas en **Configuración →
Usuarios → Pendientes** (roles y línea).

Opción B: tú creas la cuenta en **Usuarios → Nueva cuenta**; le llega el
enlace para elegir su contraseña (72 horas; "Reenviar correo" si vence).

## 7. Respaldos (antes de cargar datos reales)

- Lightsail: activa **snapshots automáticos** diarios de la instancia.
- Copia de la base cada noche con `deploy/respaldar.sh` (guarda 7, uno por
  día de la semana, en `/home/ubuntu/respaldos`; si el volcado sale
  incompleto no reemplaza el anterior). Corre a las 02:00 Ecuador, antes del
  snapshot de las 03:00, así el snapshot también se lleva los respaldos:

```bash
cp /opt/rm-sports/deploy/respaldar.sh ~/respaldar.sh && chmod +x ~/respaldar.sh
~/respaldar.sh                       # el primero, a mano
(crontab -l 2>/dev/null; echo '0 7 * * * /home/ubuntu/respaldar.sh >> /home/ubuntu/respaldos/respaldos.log 2>&1') | crontab -
```

  Revisar que corre: `tail ~/respaldos/respaldos.log` (una línea `OK` por noche).
- Una vez por semana baja uno a tu equipo: si se pierde el servidor o la
  cuenta de AWS, se pierden también los respaldos y snapshots que están ahí.
  Desde tu PC (Git Bash):

```bash
scp -i ~/.ssh/rmsports_azure "$(cat ~/.rmsports-servidor):respaldos/*.sql.gz" ~/respaldos-rmsports/
```

- Prueba de restauración (hecha el 2026-11-03: conteos idénticos). Repetirla
  de vez en cuando, en una base temporal sin tocar la real; cambia `Wed` por
  el día del respaldo:

```bash
cd /opt/rm-sports; C="docker compose -f docker-compose.prod.yml exec -T db sh -c"
$C 'createdb -U "$POSTGRES_USER" prueba' </dev/null
gunzip -c ~/respaldos/respaldo-Wed.sql.gz | $C 'psql -q -v ON_ERROR_STOP=1 -U "$POSTGRES_USER" prueba'
$C 'psql -U "$POSTGRES_USER" prueba -c "select count(*) from colegios"' </dev/null
$C 'dropdb -U "$POSTGRES_USER" prueba' </dev/null
```

- Restaurar de verdad (solo si se dañó la base): snapshot manual primero,
  luego `docker compose -f docker-compose.prod.yml stop app`, `dropdb` +
  `createdb` de la base real, el `gunzip | psql` de arriba hacia ella, y
  `start app`.

## Actualizar después

Antes, un snapshot manual en Lightsail (sirve para volver atrás).

```bash
cd /opt/rm-sports
git pull
docker compose -f docker-compose.prod.yml up -d --build
docker compose -f docker-compose.prod.yml exec app php artisan migrate --force
docker image prune -f      # libera el disco de imágenes viejas
```

Si en temporada se pone lento (`free -h` muestra el swap en uso constante):
snapshot → "Create new instance" de 2 GB → mueve la IP estática.

## Si algo falla

- Ver errores: `docker compose -f docker-compose.prod.yml logs app --tail=100`
- Sin candado HTTPS: el DNS no apuntaba a la IP al arrancar, o el puerto 80
  está cerrado. Corrige y `docker compose -f docker-compose.prod.yml restart app`.
- No llegan correos: revisa `MAIL_*` en `.env`, que el remitente esté
  verificado en Brevo y el log de envíos en Brevo. Tras cambiar el `.env`:
  `docker compose -f docker-compose.prod.yml up -d` (recrea el contenedor).
