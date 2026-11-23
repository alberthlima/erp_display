# ERP Display

ERP foundation developed in phases. The backend is a Laravel API; the Vue frontend runs locally on the host.

## Stack

- PHP 8.2 and Laravel 12
- PostgreSQL
- JWT authentication and Spatie Laravel Permission
- Vue 3, Vite, Vuetify, and Pinia
- Docker Compose for the backend

## Development setup

### Requirements

- Docker with Compose
- Node.js and pnpm 9
- The PostgreSQL container reachable on the Docker network `docker-databases_default` with the network alias `postgres_server`

### Backend

In PowerShell, create the Laravel environment file:

```powershell
Copy-Item backend\.env.example backend\.env
```

Set the database values in `backend\.env` to match the PostgreSQL database and user:

```dotenv
DB_CONNECTION=pgsql
DB_HOST=postgres_server
DB_PORT=5432
DB_DATABASE=your_database
DB_USERNAME=your_app_user
DB_PASSWORD=your_app_password
```

To create the initial administrator when seeding, also set:

```dotenv
INITIAL_ADMIN_NAME=System Administrator
INITIAL_ADMIN_EMAIL=admin@example.test
INITIAL_ADMIN_PASSWORD=use-a-unique-password-of-at-least-12-characters
```

The password is required only when creating the local administrator; there is no hard-coded default account.

Create the database in PostgreSQL first, then build and start the API:

```powershell
docker compose up -d --build
docker compose exec laravel php artisan key:generate
docker compose exec laravel php artisan migrate --seed
```

The API is available at <http://localhost:8002>. Use `migrate` for normal setup; `migrate:fresh` drops existing tables and data.

### Frontend

Create `frontend\.env.local` with:

```dotenv
VITE_API_BASE_URL=http://localhost:8002/api
```

Then install and run the frontend locally:

```powershell
Set-Location frontend
pnpm install
pnpm dev
```

The frontend is available at <http://localhost:5173>. If the browser reports a CORS error, allow the Vite origin `http://localhost:5173` in Laravel.
