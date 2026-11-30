// Cada panel del sistema: su rol (token), su nombre y la página donde se inicia sesión
export const PANELES = {
  secretaria: { nombre: 'Secretaría', inicio: '/secretaria/', volver: '← Panel Secretaría' },
  docente: { nombre: 'Docente', inicio: '/docente/', volver: 'Salir', salir: '/docente/?salir=1' },
  directivos: { nombre: 'Directivos', inicio: '/directivos/', volver: 'Salir', salir: '/directivos/?salir=1' },
  estudiante: { nombre: 'Estudiante', inicio: '/acceso/', volver: 'Salir', salir: '/acceso/?salir=1' },
  tic: { nombre: 'Área TIC', inicio: '/tic/', volver: 'Salir', salir: '/tic/?salir=1' },
}
