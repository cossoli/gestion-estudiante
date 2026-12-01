// Botón "Instalar app": Chrome/Android avisan que la app se puede instalar con el evento
// beforeinstallprompt, que puede llegar antes de que se monte la pantalla de inicio.
import { ref } from 'vue'

let aviso = null
export const sePuedeInstalar = ref(false)

window.addEventListener('beforeinstallprompt', (e) => {
  e.preventDefault()
  aviso = e
  sePuedeInstalar.value = true
})

window.addEventListener('appinstalled', () => {
  aviso = null
  sePuedeInstalar.value = false
})

/** Muestra el cuadro de instalación del navegador */
export async function instalar() {
  if (!aviso) return
  aviso.prompt()
  await aviso.userChoice.catch(() => {})
  aviso = null
  sePuedeInstalar.value = false
}

/** iPhone/iPad: no hay botón; se instala desde Compartir → "Agregar a inicio" */
export const esIOS = /iphone|ipad|ipod/i.test(navigator.userAgent)
export const yaInstalada = window.matchMedia?.('(display-mode: standalone)').matches || navigator.standalone === true
