// Cada panel del sistema: su rol (token), su nombre y la página donde se inicia sesión
export const PANELES = {
  secretaria: { nombre: 'Secretaría', inicio: '/secretaria/', volver: '← Panel Secretaría' },
  directivos: { nombre: 'Directivos', inicio: '/directivos/', volver: 'Salir', salir: '/directivos/?salir=1' },
}
