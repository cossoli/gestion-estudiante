# API sysifdc — Yii2

Backend de sysifdc hecho con **Yii2** (template *basic*, usado solo como API REST).
La interfaz es la app Vue de `frontend-vue/`. El nginx del frontend manda `/api/v2/...` a este
proyecto (contenedor `ifdc_api`, sin puertos publicados).

## Estructura

```
api/
├── config/         web.php (rutas REST), console.php, db.php, params.php
├── components/     Comportamientos (JSON, CORS, token Bearer, rol), AccesoPorRol
├── controllers/    MesaController (REST), InscripcionMesaController, CatalogoController
├── models/         ActiveRecord: Mesa, InscripcionMesa, Materia, Carrera, Docente, Estudiante, Sesion
├── migrations/     esquema base + ajustes 2026 + cambios nuevos
└── web/index.php   punto de entrada
```

## Autenticación

Los logins (`AuthController`: `POST /auth/estudiante`, `/auth/docente`, `/auth/secretaria`,
`/auth/tic`, `/auth/directivos`, `POST /auth/salir`) guardan el token en la tabla `sesiones` (8 horas).
`HttpBearerAuth` valida ese token (`models/Sesion.php` es la identidad) y `AccesoPorRol`
controla el rol de cada controlador.

## Endpoints (rol secretaría, salvo que se indique otro)

| Método | Ruta                          | Acción |
|--------|-------------------------------|--------|
| GET    | /mesas                        | listado (`anio`, `turno`, `id_carrera`, `id_materia`, `condicion`, `solo_con_inscriptos=1`) |
| GET    | /mesas/{id}                   | detalle |
| POST   | /mesas                        | crear |
| PUT/PATCH | /mesas/{id}                | editar |
| DELETE | /mesas/{id}                   | eliminar (409 si tiene inscriptos) |
| GET    | /mesas/{id}/inscriptos        | inscriptos |
| PUT    | /mesas/{id}/notas             | acta de examen: guarda todas las notas juntas (aprueba con 6) |
| PATCH  | /inscripciones-mesa/{id}      | verificar condición o cargar resultado |
| GET    | /actas-cursado?id_materia&anio | acta de cursado con docentes y resumen |
| GET    | /ingresantes                  | inscripciones de estudiantes nuevos (con carreras y documentos) |
| POST   | /ingresantes/{id}/revision    | aprobar / observar / rechazar (transacción; al aprobar pasa a la cola de TIC) |
| GET    | /cursadas?anio=               | alumnos aceptados con sus materias del año y correlativas |
| PATCH  | /inscripciones-materia/{id}   | verificar: apto / no_apto / pendiente |
| PUT    | /inscripciones-materia/{id}/resultado | resultado de la cursada |
| GET    | /inscriptos-por-materia?anio=&id_carrera= | totales por materia |
| GET    | /inscriptos-por-materia/{id}?anio= | alumnos de una materia |
| GET    | /secretaria/resumen           | contadores del panel |
| GET    | /docente/yo                   | datos y materias del docente de la sesión (rol docente) |
| POST/DELETE | /docente/materias[/{id}] | sumar / quitar una materia propia |
| PUT    | /docente/password             | cambiar la contraseña |
| GET/PUT | /docente/cursadas[/{id}]     | alumnos de una materia propia / resultado de la cursada |
| GET    | /docente/mesas[/{id}/inscriptos] | mesas propias e inscriptos |
| PUT    | /docente/inscripciones-mesa/{id} | nota de final (solo alumnos aptos) |
| GET/POST/DELETE | /docente/recursos, /docente/reservas[/{id}] | recursos y reservas (validaciones en el modelo Reserva) |
| GET    | /directivos/resumen           | alumnos activos por carrera y año, docentes por carrera (rol directivos) |
| GET    | /directivos/alumnos, /directivos/docentes | buscadores (rol directivos) |
| GET    | /directivos/estadisticas/finales, /cursadas | estadísticas con detalle por materia (rol directivos) |
| GET    | /tic/ingresantes · POST /tic/ingresantes/{id}/cargado | cola de carga en plataforma (rol tic) |
| GET/POST/PUT | /tic/estudiantes[/{id}] · PATCH /tic/estudiantes/{id}/cuenta | ABM de estudiantes y habilitar/deshabilitar cuenta (rol tic) |
| GET    | /tic/materias-pendientes · POST /tic/materias-pendientes/{id}/cargada | materias habilitadas a mano sin cargar (rol tic) |
| GET/POST/PATCH | /tic/recursos[/{id}] · GET/DELETE /tic/reservas[/{id}] | catálogo de recursos y reservas (rol tic) |
| POST   | /tic/passwords, /tic/backup | reseteo de contraseñas y backup .sql (rol tic + clave de TIC) |
| GET    | /alumno/yo · PUT /alumno/datos | datos y estado del alumno; corregir la inscripción mientras está pendiente (rol estudiante) |
| GET/POST | /alumno/materias, /alumno/materias-disponibles | materias del año y pedido de inscripción (rol estudiante) |
| GET/POST | /alumno/mesas, /alumno/mesas/{id}/inscripcion, /alumno/mesas/{id}/constancia | finales y comprobante (rol estudiante) |
| GET    | /alumno/historial | cursadas y finales con resultado (rol estudiante) |
| GET    | /publico/carreras · POST /publico/inscripcion | inscripción de ingresantes, sin sesión |
| GET    | /ingresantes/{id}/documentos/{dni\|titulo} | PDF viejos del ingresante (rol secretaria) |
| GET    | /carreras, /carreras/{id}/materias, /docentes | listas para formularios |
| POST   | /auth/registro-docente        | alta de docente, sin sesión |
| GET    | /health                       | chequeo del servidor, sin sesión |

Errores de validación: **422** con `[{ "field": "...", "message": "..." }]`.

## Comandos útiles (dentro del contenedor)

```bash
docker exec -it ifdc_api php yii migrate              # aplicar migraciones
docker exec -it ifdc_api php yii migrate/history      # ver aplicadas
docker exec -it ifdc_api php yii migrate/create nombre_del_cambio   # nueva migración
```

Gii (generador de modelos/CRUD) queda disponible en desarrollo con `YII_ENV=dev` e instalando las
dependencias de desarrollo (`composer install`).
