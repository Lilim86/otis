# Sistema OTIS en Docker

Todo el sistema corre en contenedores: la base de datos, el backend (Laravel), las tareas programadas y el frontend (Vue).

```
otis/
├── compose.yaml                  ← qué contenedores hay y cómo se configuran
├── .env                          ← usuario y clave de la base, puertos (NO se sube a git)
├── .env.example                  ← plantilla del .env
├── backend/
│   ├── Dockerfile                ← imagen de Laravel (FrankenPHP + PHP 8.4)
│   ├── .env                      ← configuración de Laravel (APP_KEY, correo, pagos…), se monta en el contenedor
│   └── docker/                   ← entrypoint.sh (migraciones al arrancar) y php.ini
├── frontend/
│   ├── Dockerfile                ← compila Vue y lo sirve con nginx
│   └── docker/nginx.conf
└── docker/
    ├── README.md                 ← esta guía
    └── postgres/
        ├── init/                 ← scripts .sql que corren solo la primera vez que se crea la base
        └── respaldos/            ← respaldos .dump (NO se suben a git: tienen datos reales)
```

| Contenedor       | Qué es                                              | Dónde                    |
|------------------|-----------------------------------------------------|--------------------------|
| `otis-frontend`  | La aplicación Vue (nginx)                            | http://127.0.0.1:5173    |
| `otis-backend`   | API y páginas de Laravel                             | http://127.0.0.1:8000    |
| `otis-scheduler` | Tareas programadas (avisos a clientes, emergencias)  | —                        |
| `otis-db`        | PostgreSQL 18 con la base `otis`                     | `127.0.0.1:5433`         |
| `otis-adminer`   | Página web para ver la base                          | http://127.0.0.1:8080    |

- Los datos de la base viven en el volumen `otis_pgdata`: apagar o borrar los contenedores **no** borra los datos.
- Los archivos subidos (`backend/storage/app`) y los logs (`backend/storage/logs`) se comparten con la carpeta del proyecto.
- Al arrancar, el backend corre `php artisan migrate --force` (se apaga con `MIGRAR_AL_INICIAR=false` en `.env`).
- Usa 127.0.0.1 (no `localhost`) en el navegador, igual que sin Docker, para que la cookie de sesión funcione.

## Primera vez en una PC nueva

```bash
cp .env.example .env                  # y pon una clave en DB_PASSWORD
cp backend/.env.example backend/.env  # y llena APP_KEY, correo, etc.
docker compose up -d --build
docker compose exec backend php artisan key:generate --show   # copia la clave a APP_KEY de backend/.env si estaba vacía
docker compose restart backend scheduler
```

## Comandos del día a día (desde la carpeta `otis/`)

```bash
docker compose up -d              # encender todo
docker compose up -d --build      # encender reconstruyendo (después de cambiar código)
docker compose ps                 # ver si están corriendo y "healthy"
docker compose logs -f backend    # ver lo que pasa en Laravel (Ctrl+C para salir)
docker compose stop               # apagar sin borrar nada
docker compose down               # apagar y quitar los contenedores (los datos se quedan)
```

**Importante:** el código va *dentro* de la imagen. Si cambias algo en `backend/` o `frontend/`, corre
`docker compose up -d --build` para verlo. Si cambias solo `backend/.env`, basta con `docker compose restart backend scheduler`.

Comandos de Laravel dentro del contenedor:

```bash
docker compose exec backend php artisan migrate:status
docker compose exec backend php artisan tinker
docker compose exec backend php artisan db:seed --class=NombreDelSeeder
```

## Programar sin Docker (php artisan serve / npm run dev)

Los puertos 8000 y 5173 los ocupan los contenedores. Para programar a mano deja solo la base encendida:

```bash
docker compose stop backend scheduler frontend
```

`backend/.env` sigue apuntando a `127.0.0.1:5433`, así que `php artisan serve` y `npm run dev` usan la misma base.

## Mirar los datos

**Con Adminer (navegador):** abre http://127.0.0.1:8080 y llena:
- Sistema: `PostgreSQL`
- Servidor: `db`
- Usuario y contraseña: los de `DB_USERNAME` / `DB_PASSWORD` del `.env`
- Base de datos: `otis`

**Con la consola de PostgreSQL dentro del contenedor:**

```bash
docker compose exec db psql -U postgres -d otis
#   \dt                     lista las tablas
#   \d cobranzas            columnas de una tabla
#   select count(*) from users;
#   \q                      salir
```

## Respaldos

```bash
# Sacar un respaldo (queda en docker/postgres/respaldos/)
docker compose exec db pg_dump -U postgres -d otis -Fc -f /respaldos/otis-$(date +%Y%m%d-%H%M).dump

# Cargar un respaldo (BORRA lo que haya y lo reemplaza por el respaldo)
docker compose exec db pg_restore -U postgres -d otis --clean --if-exists --no-owner /respaldos/ARCHIVO.dump
```

## Volver al PostgreSQL instalado en la PC

En `backend/.env` cambia `DB_PORT=5433` por `DB_PORT=5432` y corre `php artisan config:clear`.
(La copia del `.env` de antes del cambio quedó en `backend/.env.backup`.)
