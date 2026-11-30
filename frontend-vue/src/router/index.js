import { createRouter, createWebHistory } from 'vue-router'
import MesasView from '../views/MesasView.vue'
import ActaExamenView from '../views/ActaExamenView.vue'
import ActaCursadoView from '../views/ActaCursadoView.vue'

// Cada módulo que se migra a Vue suma su ruta acá.
const routes = [
  { path: '/', redirect: '/mesas' },
  { path: '/mesas', name: 'mesas', component: MesasView, meta: { titulo: 'Mesas de examen' } },
  { path: '/actas-examen', name: 'actas-examen', component: ActaExamenView, meta: { titulo: 'Actas de exámenes' } },
  { path: '/actas-cursado', name: 'actas-cursado', component: ActaCursadoView, meta: { titulo: 'Actas de cursado' } },
]

const router = createRouter({
  history: createWebHistory(import.meta.env.BASE_URL),
  routes,
})

router.afterEach((to) => {
  document.title = (to.meta.titulo ? to.meta.titulo + ' — ' : '') + 'Secretaría IFDC'
})

export default router
