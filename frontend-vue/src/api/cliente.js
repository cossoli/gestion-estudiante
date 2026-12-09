// Cliente de la API Yii2 (/api/v2). Agrega el token de la sesión del panel actual
// (secretaria, directivos, ...), que guarda auth.js cuando se inicia sesión en ese panel.

const BASE = '/api/v2'
let rolActual = 'secretaria'

/** Lo llama el router al entrar a cada pantalla (meta.rol) */
export function usarRol(rol) {
  rolActual = rol
}

export class ErrorApi extends Error {
  constructor(status, mensaje, campos = {}) {
    super(mensaje)
    this.status = status
    this.campos = campos // { atributo: 'mensaje' } en errores de validación (422)
  }
}

export function token() {
  try { return localStorage.getItem('ifdc_token_' + rolActual) } catch { return null }
}

export function haySesion() {
  return !!token()
}

export function guardarToken(rol, t) {
  try { localStorage.setItem('ifdc_token_' + rol, t) } catch { /* modo privado */ }
}

/** Borra la sesión del navegador (y las marcas de las páginas viejas de antes del token) */
export function borrarToken(rol) {
  try {
    localStorage.removeItem('ifdc_token_' + rol)
    if (rol === 'estudiante') localStorage.removeItem('estudiante_dni')
    if (rol === 'docente') { localStorage.removeItem('docente_auth'); localStorage.removeItem('docente_data') }
    sessionStorage.removeItem({ secretaria: 'sec_auth', tic: 'tic_auth', directivos: 'dir_auth' }[rol] || '_')
  } catch { /* modo privado */ }
}

/** Token vencido o inválido: se borra y se manda a iniciar sesión, volviendo después a esta pantalla */
function sesionVencida() {
  borrarToken(rolActual)
  if (location.pathname.startsWith('/app/ingresar/')) return
  const volver = location.pathname.replace(/^\/app/, '') + location.search
  location.assign('/app/ingresar/' + rolActual + '?' + new URLSearchParams({ volver, vencida: 1 }))
}

async function pedir(metodo, ruta, cuerpo, { archivo = false, espera = 10000 } = {}) {
  const headers = { Accept: 'application/json' }
  const t = token()
  if (t) headers.Authorization = 'Bearer ' + t
  if (cuerpo !== undefined) headers['Content-Type'] = 'application/json'

  let res
  try {
    res = await fetch(BASE + ruta, {
      method: metodo,
      headers,
      body: cuerpo !== undefined ? JSON.stringify(cuerpo) : undefined,
      signal: AbortSignal.timeout(espera),
    })
  } catch {
    throw new ErrorApi(0, 'No se pudo conectar con el servidor.')
  }

  if (res.status === 204) return null
  if (archivo && res.ok) {
    const nombre = /filename="([^"]+)"/.exec(res.headers.get('Content-Disposition') || '')?.[1] || 'descarga'
    return { blob: await res.blob(), nombre }
  }
  const datos = await res.json().catch(() => null)

  if (res.ok) return datos

  if (res.status === 422 && datos && !Array.isArray(datos)) {
    throw new ErrorApi(422, datos.message || 'Datos inválidos.', datos.errores || {})
  }
  if (res.status === 422 && Array.isArray(datos)) {
    const campos = Object.fromEntries(datos.map((e) => [e.field, e.message]))
    throw new ErrorApi(422, 'Revisá los datos del formulario.', campos)
  }
  if (res.status === 401) {
    // Login con datos incorrectos: no es una sesión vencida
    if (datos?.credenciales) throw new ErrorApi(401, datos.message)
    sesionVencida()
    throw new ErrorApi(401, 'La sesión venció. Volvé a iniciar sesión.')
  }
  throw new ErrorApi(res.status, datos?.message || 'Error del servidor (' + res.status + ').')
}

export const api = {
  get: (ruta) => pedir('GET', ruta),
  post: (ruta, cuerpo) => pedir('POST', ruta, cuerpo),
  put: (ruta, cuerpo) => pedir('PUT', ruta, cuerpo),
  patch: (ruta, cuerpo) => pedir('PATCH', ruta, cuerpo),
  del: (ruta) => pedir('DELETE', ruta),
}

// ── Endpoints ───────────────────────────────────────────────
export const mesasApi = {
  listar: (filtros = {}) => api.get('/mesas' + (Object.keys(filtros).length ? '?' + new URLSearchParams(filtros) : '')),
  obtener: (id) => api.get('/mesas/' + id),
  guardarNotas: (id, notas) => api.put('/mesas/' + id + '/notas', { notas }),
  crear: (mesa) => api.post('/mesas', mesa),
  editar: (id, mesa) => api.put('/mesas/' + id, mesa),
  cambiarActiva: (id, activa) => api.patch('/mesas/' + id, { activa }),
  eliminar: (id) => api.del('/mesas/' + id),
  inscriptos: (id) => api.get('/mesas/' + id + '/inscriptos'),
  verificarCondicion: (idInsc, estado) => api.patch('/inscripciones-mesa/' + idInsc, { estado_condicion: estado }),
  cargarResultado: (idInsc, datos) => api.patch('/inscripciones-mesa/' + idInsc, datos),
}

export const actasApi = {
  cursado: (idMateria, anio) => api.get('/actas-cursado?' + new URLSearchParams({ id_materia: idMateria, anio })),
}

export const secretariaApi = {
  resumen: () => api.get('/secretaria/resumen'),
  ingresantes: () => api.get('/ingresantes'),
  revisar: (id, accion, observaciones) => api.post('/ingresantes/' + id + '/revision', { accion, observaciones }),
  documento: (id, tipo) => pedir('GET', '/ingresantes/' + id + '/documentos/' + tipo, undefined, { archivo: true, espera: 30000 }),
  agregarCarrera: (id, datos) => api.post('/ingresantes/' + id + '/carreras', datos),
  quitarCarrera: (id, idCarrera) => api.del('/ingresantes/' + id + '/carreras/' + idCarrera),
  carreraVista: (id, idCarrera) => api.post('/ingresantes/' + id + '/carreras/' + idCarrera + '/visto'),
  cursadas: (anio) => api.get('/cursadas?anio=' + anio),
  verificarCursada: (idInsc, estado, observaciones) =>
    api.patch('/inscripciones-materia/' + idInsc, { estado, observaciones }),
  resultadoCursada: (idInsc, resultado) => api.put('/inscripciones-materia/' + idInsc + '/resultado', { resultado }),
  inscriptosPorMateria: (anio, idCarrera) =>
    api.get('/inscriptos-por-materia?' + new URLSearchParams({ anio, ...(idCarrera ? { id_carrera: idCarrera } : {}) })),
  alumnosDeMateria: (idMateria, anio) => api.get('/inscriptos-por-materia/' + idMateria + '?anio=' + anio),
}

export const docenteApi = {
  yo: () => api.get('/docente/yo'),
  agregarMateria: (idMateria) => api.post('/docente/materias', { id_materia: idMateria }),
  quitarMateria: (idMateria) => api.del('/docente/materias/' + idMateria),
  cambiarPassword: (actual, nueva) => api.put('/docente/password', { actual, nueva }),
  cursadas: (idMateria, anio) => api.get('/docente/cursadas?' + new URLSearchParams({ id_materia: idMateria, anio })),
  resultadoCursada: (idInsc, resultado) => api.put('/docente/cursadas/' + idInsc, { resultado }),
  mesas: () => api.get('/docente/mesas'),
  inscriptosMesa: (idMesa) => api.get('/docente/mesas/' + idMesa + '/inscriptos'),
  notaFinal: (idInsc, resultado, nota) => api.put('/docente/inscripciones-mesa/' + idInsc, { resultado, nota_obtenida: nota }),
  recursos: () => api.get('/docente/recursos'),
  reservas: () => api.get('/docente/reservas'),
  reservar: (datos) => api.post('/docente/reservas', datos),
  cancelarReserva: (id) => api.del('/docente/reservas/' + id),
}

export const directivosApi = {
  resumen: () => api.get('/directivos/resumen'),
  alumnos: (filtros) => api.get('/directivos/alumnos?' + new URLSearchParams(filtros)),
  docentes: (filtros) => api.get('/directivos/docentes?' + new URLSearchParams(filtros)),
  finales: (filtros) => api.get('/directivos/estadisticas/finales?' + new URLSearchParams(filtros)),
  cursadas: (filtros) => api.get('/directivos/estadisticas/cursadas?' + new URLSearchParams(filtros)),
}

export const ticApi = {
  ingresantes: () => api.get('/tic/ingresantes'),
  marcarCargado: (id, observaciones) => api.post('/tic/ingresantes/' + id + '/cargado', { observaciones }),
  cambiarCuenta: (id, activo) => api.patch('/tic/estudiantes/' + id + '/cuenta', { activo }),
  buscarEstudiantes: (filtros) => api.get('/tic/estudiantes?' + new URLSearchParams(filtros)),
  crearEstudiante: (datos) => api.post('/tic/estudiantes', datos),
  editarEstudiante: (id, datos) => api.put('/tic/estudiantes/' + id, datos),
  materiasPendientes: () => api.get('/tic/materias-pendientes'),
  materiaCargada: (id) => api.post('/tic/materias-pendientes/' + id + '/cargada'),
  recursos: () => api.get('/tic/recursos'),
  crearRecurso: (datos) => api.post('/tic/recursos', datos),
  estadoRecurso: (id, estado) => api.patch('/tic/recursos/' + id, { estado }),
  reservas: () => api.get('/tic/reservas'),
  cancelarReserva: (id) => api.del('/tic/reservas/' + id),
  resetPassword: (datos) => api.post('/tic/passwords', datos),
  // pg_dump puede tardar: hasta 2 minutos
  backup: (claveTic) => pedir('POST', '/tic/backup', { clave_tic: claveTic }, { archivo: true, espera: 120000 }),
}

export const alumnoApi = {
  yo: () => api.get('/alumno/yo'),
  guardarDatos: (datos) => api.put('/alumno/datos', datos),
  materias: () => api.get('/alumno/materias'),
  disponibles: (idCarrera) => api.get('/alumno/materias-disponibles?id_carrera=' + idCarrera),
  pedirMateria: (idMateria) => api.post('/alumno/materias', { id_materia: idMateria }),
  mesas: () => api.get('/alumno/mesas'),
  inscribirMesa: (idMesa) => api.post('/alumno/mesas/' + idMesa + '/inscripcion'),
  constancia: (idMesa) => api.get('/alumno/mesas/' + idMesa + '/constancia'),
  historial: () => api.get('/alumno/historial'),
  agregarCarrera: (idCarrera) => api.post('/alumno/carreras', { id_carrera: idCarrera }),
}

export const publicoApi = {
  carreras: () => api.get('/publico/carreras'),
  materias: (idCarrera) => api.get('/publico/carreras/' + idCarrera + '/materias'),
  inscribir: (datos) => api.post('/publico/inscripcion', datos),
}

export const catalogoApi = {
  carreras: () => api.get('/carreras'),
  materias: (idCarrera) => api.get('/carreras/' + idCarrera + '/materias'),
  docentes: () => api.get('/docentes'),
}

export const authApi = {
  // estudiante y docente: {dni, password}; secretaria, tic y directivos: {password}
  ingresar: (rol, datos) => api.post('/auth/' + rol, datos),
  salir: () => api.post('/auth/salir'),
  registrarDocente: (datos) => api.post('/auth/registro-docente', datos),
}
