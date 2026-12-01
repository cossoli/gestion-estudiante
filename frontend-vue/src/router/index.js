import { createRouter, createWebHistory } from 'vue-router'
import MesasView from '../views/MesasView.vue'
import ActaExamenView from '../views/ActaExamenView.vue'
import ActaCursadoView from '../views/ActaCursadoView.vue'
import IngresantesView from '../views/IngresantesView.vue'
import CursadasView from '../views/CursadasView.vue'
import InscriptosView from '../views/InscriptosView.vue'
import DirectivosView from '../views/DirectivosView.vue'
import DocenteView from '../views/docente/DocenteView.vue'
import DocenteCursadasView from '../views/docente/DocenteCursadasView.vue'
import DocenteFinalesView from '../views/docente/DocenteFinalesView.vue'
import EstadisticasView from '../views/EstadisticasView.vue'
import AlumnoView from '../views/alumno/AlumnoView.vue'
import AlumnoMateriasView from '../views/alumno/AlumnoMateriasView.vue'
import AlumnoFinalesView from '../views/alumno/AlumnoFinalesView.vue'
import AlumnoHistorialView from '../views/alumno/AlumnoHistorialView.vue'
import AlumnoDatosView from '../views/alumno/AlumnoDatosView.vue'
import ConstanciaView from '../views/alumno/ConstanciaView.vue'
import InscripcionView from '../views/alumno/InscripcionView.vue'
import TicView from '../views/tic/TicView.vue'
import TicIngresantesView from '../views/tic/TicIngresantesView.vue'
import TicEstudiantesView from '../views/tic/TicEstudiantesView.vue'
import TicMateriasView from '../views/tic/TicMateriasView.vue'
import TicRecursosView from '../views/tic/TicRecursosView.vue'
import TicCuentasView from '../views/tic/TicCuentasView.vue'
import IngresarView from '../views/acceso/IngresarView.vue'
import RegistroDocenteView from '../views/acceso/RegistroDocenteView.vue'
import SecretariaView from '../views/SecretariaView.vue'
import InicioView from '../views/InicioView.vue'
import { usarRol, haySesion } from '../api/cliente'
import { PANELES, ROLES } from '../api/paneles'

// Cada módulo que se migra a Vue suma su ruta acá.
const routes = [
  // Menú principal (antes /inicio/)
  { path: '/', name: 'inicio', component: InicioView, meta: { titulo: 'Inicio', publico: true, menuPrincipal: true } },
  // Inicio y cierre de sesión de cada panel (?salir=1 cierra la sesión)
  ...ROLES.map((rol) => ({
    path: '/ingresar/' + rol, name: 'ingresar-' + rol, component: IngresarView,
    meta: { titulo: 'Ingresar', rol, publico: true },
  })),
  { path: '/docente/registro', name: 'docente-registro', component: RegistroDocenteView, meta: { titulo: 'Registro', rol: 'docente', publico: true } },
  { path: '/secretaria', name: 'secretaria', component: SecretariaView, meta: { titulo: 'Inicio', rol: 'secretaria', inicioPanel: true } },
  { path: '/mesas', name: 'mesas', component: MesasView, meta: { titulo: 'Mesas de examen', rol: 'secretaria' } },
  { path: '/actas-examen', name: 'actas-examen', component: ActaExamenView, meta: { titulo: 'Actas de exámenes', rol: 'secretaria' } },
  { path: '/actas-cursado', name: 'actas-cursado', component: ActaCursadoView, meta: { titulo: 'Actas de cursado', rol: 'secretaria' } },
  { path: '/ingresantes', name: 'ingresantes', component: IngresantesView, meta: { titulo: 'Ingresantes', rol: 'secretaria' } },
  { path: '/cursadas', name: 'cursadas', component: CursadasView, meta: { titulo: 'Alumnos cursando', rol: 'secretaria' } },
  { path: '/inscriptos', name: 'inscriptos', component: InscriptosView, meta: { titulo: 'Inscriptos por materia', rol: 'secretaria' } },
  { path: '/docente', name: 'docente', component: DocenteView, meta: { titulo: 'Mi panel', rol: 'docente' } },
  { path: '/docente/cursadas', name: 'docente-cursadas', component: DocenteCursadasView, meta: { titulo: 'Cursadas', rol: 'docente' } },
  { path: '/docente/finales', name: 'docente-finales', component: DocenteFinalesView, meta: { titulo: 'Exámenes finales', rol: 'docente' } },
  { path: '/directivos', name: 'directivos', component: DirectivosView, meta: { titulo: 'Panel', rol: 'directivos' } },
  { path: '/directivos/estadisticas', name: 'estadisticas', component: EstadisticasView, meta: { titulo: 'Estadísticas', rol: 'directivos' } },
  {
    // Panel del alumno: pestañas como rutas hijas
    path: '/alumno', component: AlumnoView, meta: { rol: 'estudiante' },
    children: [
      { path: '', redirect: { name: 'alumno-materias' } },
      { path: 'materias', name: 'alumno-materias', component: AlumnoMateriasView, meta: { titulo: 'Mis materias' } },
      { path: 'finales', name: 'alumno-finales', component: AlumnoFinalesView, meta: { titulo: 'Exámenes finales' } },
      { path: 'historial', name: 'alumno-historial', component: AlumnoHistorialView, meta: { titulo: 'Historial académico' } },
      { path: 'datos', name: 'alumno-datos', component: AlumnoDatosView, meta: { titulo: 'Mis datos' } },
    ],
  },
  { path: '/alumno/constancia/:id(\\d+)', name: 'alumno-constancia', component: ConstanciaView, meta: { titulo: 'Comprobante de inscripción', rol: 'estudiante' } },
  // Sin sesión: la inscripción de ingresantes
  { path: '/inscripcion', name: 'inscripcion', component: InscripcionView, meta: { titulo: 'Inscripción', rol: 'estudiante', publico: true } },
  {
    // Panel TIC: pestañas como rutas hijas (el meta.rol del padre vale para todas)
    path: '/tic', component: TicView, meta: { rol: 'tic' },
    children: [
      { path: '', redirect: { name: 'tic-ingresantes' } },
      { path: 'ingresantes', name: 'tic-ingresantes', component: TicIngresantesView, meta: { titulo: 'Carga en plataforma' } },
      { path: 'estudiantes', name: 'tic-estudiantes', component: TicEstudiantesView, meta: { titulo: 'Estudiantes' } },
      { path: 'materias', name: 'tic-materias', component: TicMateriasView, meta: { titulo: 'Materias nuevas' } },
      { path: 'inscriptos', name: 'tic-inscriptos', component: InscriptosView, meta: { titulo: 'Inscriptos por materia' } },
      { path: 'recursos', name: 'tic-recursos', component: TicRecursosView, meta: { titulo: 'Recursos y reservas' } },
      { path: 'cuentas', name: 'tic-cuentas', component: TicCuentasView, meta: { titulo: 'Contraseñas y backup' } },
    ],
  },
]

const router = createRouter({
  history: createWebHistory(import.meta.env.BASE_URL),
  routes,
})

router.beforeEach((to) => {
  const rol = to.meta.rol || 'secretaria'
  usarRol(rol)
  // Sin sesión en ese panel: a iniciar sesión, y después de vuelta a esta pantalla
  if (to.matched.length && !to.meta.publico && !haySesion()) {
    return { name: 'ingresar-' + rol, query: { volver: to.fullPath } }
  }
})

router.afterEach((to) => {
  // "Inicio — IFDC Río Colorado", "Mesas de examen — Secretaría IFDC"
  const panel = PANELES[to.meta.rol]?.nombre
  const sitio = to.meta.menuPrincipal || !panel ? 'IFDC Río Colorado' : panel + ' IFDC'
  document.title = (to.meta.titulo ? to.meta.titulo + ' — ' : '') + sitio
})

export default router
