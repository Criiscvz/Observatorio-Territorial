# Desarrollo local

Esta guía levanta PostgreSQL y MongoDB con Docker Compose, y ejecuta Laravel y Angular desde la computadora. Para ejecutar también la API y el frontend en contenedores, sigue el [ensayo portable](ENSAYO_PORTABLE_FASE4.md).

## Requisitos

- Docker en ejecución con Docker Compose v2.
- Node según [`.nvmrc`](../.nvmrc) y npm según [`frontend/package.json`](../frontend/package.json).
- PHP 8.4 y Composer 2. PHP debe incluir las extensiones que necesita Laravel, incluidas PDO PostgreSQL y MongoDB.

## 1. Configurar el entorno

Desde la raíz, crea `backend/.env` a partir de [`backend/.env.example`](../backend/.env.example) si todavía no existe.

**Windows PowerShell**

```powershell
if (-not (Test-Path backend/.env)) {
    Copy-Item backend/.env.example backend/.env
}
```

**Linux o macOS**

```sh
test -f backend/.env || cp backend/.env.example backend/.env
```

Crea también un archivo `.env` en la raíz. [`docker-compose.yml`](../docker-compose.yml) lee de ahí `DB_PASSWORD` y `MONGODB_ROOT_PASSWORD`. Asigna contraseñas locales a ambos valores. Git ignora los dos archivos `.env`.

En `backend/.env`, ajusta los valores de la API. Conserva la `APP_KEY` si el entorno ya tiene una configurada.

```dotenv
APP_ENV=local
APP_URL=http://localhost:8000
FRONTEND_URL=http://localhost:4200

DATABASE_URL=
DB_CONNECTION=pgsql
DB_HOST=127.0.0.1
DB_PORT=5432
DB_DATABASE=observatorio_uleam
DB_USERNAME=postgres
DB_SSLMODE=prefer

MONGODB_DATABASE=observatorio_nosql
SESSION_DOMAIN=
SESSION_SECURE_COOKIE=false
SANCTUM_STATEFUL_DOMAINS=localhost:4200
FILESYSTEM_DISK=local
L5_SWAGGER_CONST_HOST=http://localhost:8000/api
```

- Pon en `DB_PASSWORD` la misma contraseña local definida en el `.env` de la raíz.
- Configura `MONGODB_URI` con el usuario `root`, la contraseña local de MongoDB y el servidor `127.0.0.1:27017`. Usa `admin` como base de autenticación (`authSource`). Codifica los caracteres especiales de la contraseña al construir la URI.
- Usa `localhost` para abrir el portal y la API desde el navegador. Si cambias el puerto de Angular, ajusta también `FRONTEND_URL` y `SANCTUM_STATEFUL_DOMAINS`.

## 2. Iniciar las bases de datos

Inicia PostgreSQL y MongoDB desde la raíz y comprueba su estado.

```sh
docker compose up -d --wait postgres mongodb
docker compose ps
```

El Compose de la raíz usa el puerto **5432** para PostgreSQL y el **27017** para MongoDB. Si hay otro servicio en uno de esos puertos, puedes usar el [ensayo portable](ENSAYO_PORTABLE_FASE4.md), que mantiene sus bases en la red de Docker.

## 3. Instalar e iniciar Laravel

Instala las dependencias desde `backend/`.

```sh
composer install
```

Si `APP_KEY` está vacía en una instalación nueva, ejecuta `php artisan key:generate` antes de aplicar las migraciones.

```sh
php artisan migrate
```

Si necesitas una cuenta administrativa de prueba, configura `ADMIN_NAME`, `ADMIN_EMAIL` y `ADMIN_PASSWORD` en `backend/.env`. Ejecuta el siguiente comando después de migrar y antes de iniciar el servidor. El seeder crea o actualiza la cuenta que coincida con el correo configurado.

```sh
php artisan db:seed --class=AdminUserSeeder
```

Inicia la API en el puerto `8000`.

```sh
php artisan serve --host=127.0.0.1 --port=8000
```

## 4. Iniciar Angular

En otra terminal, instala las dependencias e inicia Angular desde `frontend/`.

```sh
npm ci
npm start
```

Abre el [portal local](http://localhost:4200). Consulta el [estado de la API](http://localhost:8000/api/health) para verificar que Laravel responde. Si vas a usar [Swagger](http://localhost:8000/api/docs), genera su especificación con `php artisan l5-swagger:generate` desde `backend/`.

En VS Code están disponibles las [tareas del repositorio](../.vscode/tasks.json) para iniciar los servicios por separado. Para detener el arranque manual, pulsa `Ctrl+C` en las terminales de Angular y Laravel y ejecuta `docker compose stop postgres mongodb` desde la raíz. Los volúmenes quedan disponibles para el siguiente arranque.
