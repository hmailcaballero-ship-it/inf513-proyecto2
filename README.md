# INF513 - Proyecto 2: HelpDesk DEDTE

Sistema de tickets con API en Laravel e interfaz en React.

## Estructura
- `laravel/`: código del backend
- `backend/`: punto de entrada público de la API
- `index.html`, `assets/`: interfaz React compilada

## Instalación del backend
1. `cd laravel && composer install`
2. `cp .env.example .env` y completar los valores
3. Si `APP_KEY` está vacío: `php artisan key:generate`
4. `php artisan migrate --seed`
