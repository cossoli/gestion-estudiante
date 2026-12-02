<script setup>
// Menú principal del sistema (antes frontend/inicio/index.html): un acceso por panel.
// Directivos no tiene tarjeta: entran por /app/ingresar/directivos.
import { ref, onMounted } from 'vue'
import { sePuedeInstalar, instalar, esIOS, yaInstalada } from '../pwa'

const PANELES = [
  { a: { name: 'ingresar-estudiante' }, color: 'verde', icono: '🎓', titulo: 'Estudiantes',
    texto: 'Ingresá con tu DNI para completar tu inscripción, ver el estado de tu trámite y gestionar tus materias.' },
  { a: { name: 'ingresar-secretaria' }, color: 'naranja', icono: '📋', titulo: 'Secretaría',
    texto: 'Revisá ingresantes, verificá cursadas y gestioná las inscripciones a materias.' },
  { a: { name: 'ingresar-tic' }, color: 'azul', icono: '💻', titulo: 'Área TIC',
    texto: 'Gestioná la carga de estudiantes aprobados en la plataforma institucional.' },
  { a: { name: 'ingresar-docente' }, color: 'lima', icono: '🧑‍🏫', titulo: 'Docentes',
    texto: 'Cargá resultados de cursadas y notas de exámenes finales de tus materias.' },
]

// Logo servido por el nginx del sitio (no se empaqueta con Vite)
const LOGO = '/assets/logo-320.png'
const sinServidor = ref(false)

onMounted(async () => {
  try {
    const res = await fetch('/api/v2/health', { signal: AbortSignal.timeout(4000) })
    if (!res.ok) throw new Error()
  } catch {
    sinServidor.value = true
  }
})
</script>

<template>
  <div class="page-hero text-center inicio-hero">
    <img :src="LOGO" alt="Logo del IFDC Río Colorado" class="inicio-logo">
    <h1>Gestión Académica</h1>
    <p>Seleccioná tu acceso según tu rol en la institución.</p>
  </div>

  <RouterLink to="/inscripcion" class="page-banner banner-link">
    <strong>Ciclo lectivo 2027</strong>
    <span class="banner-pill">Inscripciones abiertas</span>
  </RouterLink>

  <div class="menu-grid inicio-grid">
    <RouterLink v-for="p in PANELES" :key="p.titulo" :to="p.a" class="menu-card" :class="'menu-card--' + p.color">
      <div class="menu-card-top" aria-hidden="true">{{ p.icono }}</div>
      <h3>{{ p.titulo }}</h3>
      <p>{{ p.texto }}</p>
      <div class="menu-card-footer">
        <span class="menu-card-go">Ingresar</span>
        <span class="menu-card-arrow">→</span>
      </div>
    </RouterLink>
  </div>

  <div v-if="sePuedeInstalar" class="instalar">
    <div>
      <strong>Instalá la app en tu celular</strong>
      <span>Abrila desde la pantalla de inicio, como cualquier aplicación.</span>
    </div>
    <button class="btn btn-primary" @click="instalar">Instalar</button>
  </div>
  <p v-else-if="esIOS && !yaInstalada" class="instalar-ios text-sm text-muted">
    Para instalarla en iPhone: tocá <strong>Compartir</strong> y después <strong>Agregar a inicio</strong>.
  </p>

  <div v-if="sinServidor" class="alert alert-warn" style="margin-top: 24px">
    <span>⚠</span><span>El servidor no responde. Algunos servicios pueden no estar disponibles.</span>
  </div>
</template>

<style scoped>
.inicio-hero { margin-bottom: 22px; }
.inicio-logo { width: 120px; height: auto; display: block; margin: 0 auto 14px; }
.inicio-grid { grid-template-columns: repeat(4, minmax(0, 1fr)); }
/* Nunca queda una tarjeta sola: 4 → 2 → 1 columnas */
.instalar {
  margin-top: 20px; padding: 14px 18px; border: 1px solid var(--lima); border-radius: var(--radius);
  background: var(--lima-claro); display: flex; align-items: center; justify-content: space-between; gap: 14px;
}
.instalar strong { display: block; color: var(--verde-oscuro); }
.instalar span { font-size: 14px; color: var(--text-2); }
.instalar-ios { margin-top: 18px; text-align: center; }
@media (max-width: 1100px) { .inicio-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); } }
@media (max-width: 600px) {
  .inicio-logo { width: 96px; }
  .inicio-grid { grid-template-columns: 1fr; }
}
</style>

<style scoped>
.banner-link { text-decoration: none; color: inherit; cursor: pointer; transition: filter .15s; }
.banner-link:hover { filter: brightness(0.95); }
</style>

<style scoped>
.menu-card--azul,
.menu-card--azul:hover,
.menu-card--azul:focus,
.menu-card--azul:active,
.menu-card--azul:visited,
.menu-card--azul * {
  color: #000 !important;
}
</style>
