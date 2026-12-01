# sysifdc — Sistema de Gestión Académica del IFDC Río Colorado

## Arquitectura

| Parte | Carpeta | Contenedor |
|-------|---------|------------|
| API REST (Yii2 basic) | `api/` | `ifdc_api` (sin puertos publicados) |
| Interfaz (Vue + Vite) | `frontend-vue/` → se compila a `frontend/app/` | servida por `ifdc_frontend` |
| nginx (sitio y proxy de la API) | `frontend/nginx.conf` | `ifdc_frontend` (puerto 3000) |
| Base PostgreSQL 16 | migraciones en `api/migrations/` | `ifdc_db` (solo 127.0.0.1:5432) |

- La app está en `/app/` (menú principal) y la API en `/api/v2/`.
- Las direcciones viejas (`/inicio/`, `/acceso/`, `/secretaria/`, `/tic/`, `/docente/`, `/directivos/`...)
  redirigen a su pantalla nueva desde `frontend/nginx.conf`.
- Paneles: estudiante, secretaría, TIC, docente y directivos (`/app/ingresar/<panel>`).
- Los PDF que subieron los ingresantes están en `backend/uploads/` del servidor (fuera de git) y la API
  los lee en solo lectura.

## Actualizar el servidor

```bash
git pull                                   # o git am con el parche
docker compose up -d --build --remove-orphans
docker exec -it ifdc_api php yii migrate   # si hay migraciones nuevas
```

## Cambiar la interfaz

```bash
cd frontend-vue
npm install
npm run dev     # desarrollo (manda /api/v2 al servidor)
npm run build   # compila a frontend/app (se sube al repo)
```

Más detalles de la API (endpoints, autenticación, migraciones) en `api/README.md`.
