# Guía de despliegue a producción

Despliegue limpio en una VM Ubuntu con Docker (plan: AWS Lightsail 2 GB).
El repositorio es público: aquí no van contraseñas ni datos reales; los
secretos viven solo en el `.env` del servidor.

## 0. Antes de salir de tu equipo

- [ ] `php artisan test` en verde.
- [ ] Commits hechos y `git push` a `main` (el servidor clona desde GitHub).

## 1. Correo con Brevo (sin esto nadie puede entrar)

El registro, la invitación, "¿Olvidaste tu contraseña?" y el código de dos
pasos del administrador general salen por correo.

1. Crea la cuenta en brevo.com.
2. **Senders, Domains & Dedicated IPs → Senders**: agrega y verifica el
   remitente (ej. `no-responder@tudominio.com`; con dominio propio, verifica
   también el dominio para que no caiga en spam).
3. **SMTP & API → SMTP**: anota el *login* y genera una **SMTP key**.

## 2. Servidor

1. Instancia Ubuntu 24.04 LTS, 2 GB. Pega `deploy/cloud-init.yaml` como
   *launch script* (instala Docker y crea 2 GB de swap). En Lightsail el
   usuario es `ubuntu`, no `rmadmin`: cambia la línea `usermod -aG docker
   rmadmin` y el `chown` por `ubuntu` antes de pegarlo.
2. IP estática asignada a la instancia.
3. Firewall: 80 y 443 abiertos; 22 solo desde tu IP.
4. DNS: un registro A de tu dominio (ej. `app.tudominio.com`) → la IP
   estática. Espera a que resuelva (`nslookup app.tudominio.com`) antes del
   paso 4: el certificado HTTPS se pide al arrancar.

## 3. Código y `.env`

```bash
ssh ubuntu@<IP>
sudo git clone https://github.com/frankel29/rm-sports.git /opt/rm-sports
sudo chown -R ubuntu:ubuntu /opt/rm-sports
cd /opt/rm-sports
cp .env.example .env
nano .env
```

Valores que cambian respecto a `.env.example`:

```dotenv
APP_ENV=production
APP_DEBUG=false
APP_URL=https://app.tudominio.com
SERVER_NAME=app.tudominio.com      # FrankenPHP pide el certificado para este nombre
LOG_LEVEL=warning

DB_HOST=db
DB_DATABASE=rm_sports
DB_USERNAME=rm_sports
DB_PASSWORD=<generada, ver abajo>

SESSION_SECURE_COOKIE=true

MAIL_MAILER=smtp
MAIL_HOST=smtp-relay.brevo.com
MAIL_PORT=587
MAIL_USERNAME=<login SMTP de Brevo>
MAIL_PASSWORD=<SMTP key de Brevo>
MAIL_FROM_ADDRESS=<remitente verificado en Brevo>
MAIL_FROM_NAME="RM Sports"
```

- **No** pongas `DOS_PASOS_ADMIN_GENERAL` (por defecto está activo). Solo en
  una emergencia, si el correo deja de llegar: `DOS_PASOS_ADMIN_GENERAL=false`
  y reiniciar; vuelve a quitarlo apenas se arregle.
- Contraseña de la base sin que quede en pantalla ni en el historial:
  `sed -i "s/^DB_PASSWORD=.*/DB_PASSWORD=$(openssl rand -hex 24)/" .env`
- `chmod 600 .env`

## 4. Arrancar

```bash
docker compose -f docker-compose.prod.yml up -d --build
docker compose -f docker-compose.prod.yml exec app php artisan key:generate --force
docker compose -f docker-compose.prod.yml restart app
docker compose -f docker-compose.prod.yml exec app php artisan migrate --force
docker compose -f docker-compose.prod.yml exec app php artisan db:seed --force
```

`db:seed` en producción solo crea las líneas RM y GL; los datos de ejemplo
se niegan a correr. `migrate:fresh` y `db:wipe` están bloqueados en
producción.

Revisa: `https://app.tudominio.com` abre el ingreso con candado.

## 5. Primer administrador general

```bash
bash deploy/crear-admin.sh
```

Usa un correo real tuyo: al entrar te llegará el código de dos pasos. Si
el código llega, el correo funciona.

## 6. El resto de la familia

Opción A: cada uno entra a `https://app.tudominio.com`, toca **Crear
cuenta**, confirma su correo, y tú lo apruebas en **Configuración →
Usuarios → Pendientes** (roles y línea).

Opción B: tú creas la cuenta en **Usuarios → Nueva cuenta**; le llega el
enlace para elegir su contraseña (72 horas; "Reenviar correo" si vence).

## 7. Respaldos (antes de cargar datos reales)

- Lightsail: activa **snapshots automáticos** diarios de la instancia.
- Copia de la base cada noche (en `crontab -e` del usuario `ubuntu`):

```cron
0 3 * * * cd /opt/rm-sports && docker compose -f docker-compose.prod.yml exec -T db sh -c 'pg_dump -U "$POSTGRES_USER" "$POSTGRES_DB"' | gzip > /home/ubuntu/respaldo-$(date +\%a).sql.gz
```

  Guarda los últimos 7 días (uno por día de la semana). De vez en cuando
  baja uno a tu equipo (`scp`): si se pierde el servidor, se pierden también
  los respaldos que están en él.
- Prueba una restauración una vez antes de confiar en ellos.

## Actualizar después

```bash
cd /opt/rm-sports
git pull
docker compose -f docker-compose.prod.yml up -d --build
docker compose -f docker-compose.prod.yml exec app php artisan migrate --force
```

## Si algo falla

- Ver errores: `docker compose -f docker-compose.prod.yml logs app --tail=100`
- Sin candado HTTPS: el DNS no apuntaba a la IP al arrancar, o el puerto 80
  está cerrado. Corrige y `docker compose -f docker-compose.prod.yml restart app`.
- No llegan correos: revisa `MAIL_*` en `.env`, que el remitente esté
  verificado en Brevo y el log de envíos en Brevo. Tras cambiar el `.env`:
  `docker compose -f docker-compose.prod.yml up -d` (recrea el contenedor).
