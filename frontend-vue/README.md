# Frontend Vue de sysifdc

Pantallas nuevas hechas con **Vue 3 + Vite**. Se compilan a `frontend/app/` y las sirve el mismo nginx del
frontend en `https://.../app/...`. Hablan con la API Yii2 en `/api/v2/`.

Panel de Secretaría completo: **Ingresantes** (`/app/ingresantes`), **Alumnos cursando** (`/app/cursadas`), **Mesas de examen** (`/app/mesas`), **Actas de exámenes** (`/app/actas-examen`), **Actas de cursado** (`/app/actas-cursado`) e **Inscriptos por materia** (`/app/inscriptos`). Panel Docente: **/app/docente**, **/app/docente/cursadas** y **/app/docente/finales** (login y registro siguen en `/docente/`).

Panel de Directivos: **/app/directivos** y **/app/directivos/estadisticas** (el login sigue en `/directivos/`). Las direcciones viejas redirigen a estas.

Cada ruta indica su panel en `meta.rol` (router/index.js); el cliente usa el token de ese rol.

## Desarrollo (en tu PC)

```bash
npm install
npm run dev      # http://localhost:5173/app/mesas — las llamadas a /api/v2 van a svr2
```

El token de sesión lo toma de `localStorage` (`ifdc_token_secretaria`), igual que el resto del sistema.

## Publicar cambios

```bash
npm run build    # genera ../frontend/app
```
y subir `frontend/app` con git. En svr2 no hace falta Node: nginx sirve los archivos compilados.

## Estructura

```
src/
├── api/cliente.js     llamadas a la API (token, errores 401/422)
├── api/formato.js     turnos y fechas
├── router/index.js    rutas (/app/mesas)
├── views/MesasView.vue
└── components/        MesaCard, MesaFormModal, InscriptosModal, ModalBase
```
