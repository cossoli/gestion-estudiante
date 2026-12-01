// Cada panel del sistema: su rol (token), su nombre, la pantalla de inicio después de ingresar
// y el botón del encabezado (`volver` → `volverA`). Todas son rutas de la app Vue.
const salir = (rol) => ({ name: 'ingresar-' + rol, query: { salir: 1 } })

export const PANELES = {
  secretaria: { nombre: 'Secretaría', inicio: '/secretaria', volver: '← Panel Secretaría', volverA: '/secretaria' },
  docente: { nombre: 'Docente', inicio: '/docente', volver: 'Salir', volverA: salir('docente') },
  directivos: { nombre: 'Directivos', inicio: '/directivos', volver: 'Salir', volverA: salir('directivos') },
  estudiante: { nombre: 'Estudiante', inicio: '/alumno', volver: 'Salir', volverA: salir('estudiante') },
  tic: { nombre: 'Área TIC', inicio: '/tic', volver: 'Salir', volverA: salir('tic') },
}

export const ROLES = Object.keys(PANELES)
export { salir as rutaSalir }
