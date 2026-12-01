<script setup>
// Menú del panel de Secretaría (antes frontend/secretaria/index.html)
import { ref, onMounted } from 'vue'
import { secretariaApi } from '../api/cliente'

const resumen = ref(null)

onMounted(async () => {
  try {
    resumen.value = await secretariaApi.resumen()
  } catch { /* los contadores son opcionales */ }
})

const plural = (n) => n + ' pendiente' + (n === 1 ? '' : 's')
</script>

<template>
  <div class="page-hero">
    <h1>Panel Secretaría</h1>
    <p>Seleccioná la sección que querés gestionar.</p>
  </div>

  <div v-if="resumen" class="grid grid-2" style="gap: 16px; margin-bottom: 24px">
    <div class="card contador aviso">
      <b>{{ resumen.ingresantes_pendientes || 0 }}</b><span class="text-sm text-muted">Ingresantes pendientes</span>
    </div>
    <div class="card contador info">
      <b>{{ resumen.cursadas_pendientes || 0 }}</b><span class="text-sm text-muted">Cursadas por verificar</span>
    </div>
  </div>

  <div class="menu-grid">
    <RouterLink class="menu-card" :to="{ name: 'ingresantes' }">
      <div class="menu-card-icon green">📋</div>
      <h3>Ingresantes</h3>
      <p>Revisá y aprobá las inscripciones de los nuevos estudiantes. Verificá documentación y datos personales.</p>
      <div class="pie">
        <span v-if="resumen?.ingresantes_pendientes" class="pill pill-observado">{{ plural(resumen.ingresantes_pendientes) }}</span>
        <span class="menu-card-arrow">→</span>
      </div>
    </RouterLink>
    <RouterLink class="menu-card" :to="{ name: 'cursadas' }">
      <div class="menu-card-icon blue">📚</div>
      <h3>Alumnos cursando</h3>
      <p>Verificá inscripciones a materias. Controlá correlativas y habilitá o rechazá cursadas.</p>
      <div class="pie">
        <span v-if="resumen?.cursadas_pendientes" class="pill pill-observado">{{ plural(resumen.cursadas_pendientes) }}</span>
        <span class="menu-card-arrow">→</span>
      </div>
    </RouterLink>
    <RouterLink class="menu-card" :to="{ name: 'mesas' }">
      <div class="menu-card-icon amber">📝</div>
      <h3>Mesas de examen</h3>
      <p>Creá mesas de examen final, verificá condiciones y cargá los resultados de los alumnos.</p>
      <div class="pie"><span></span><span class="menu-card-arrow">→</span></div>
    </RouterLink>
    <RouterLink class="menu-card" :to="{ name: 'actas-cursado' }">
      <div class="menu-card-icon blue">📋</div>
      <h3>Actas de cursado</h3>
      <p>Genera el listado de alumnos por materia y profesorado para imprimir o exportar.</p>
      <div class="pie"><span></span><span class="menu-card-arrow">→</span></div>
    </RouterLink>
    <RouterLink class="menu-card" :to="{ name: 'actas-examen' }">
      <div class="menu-card-icon green">📜</div>
      <h3>Actas de exámenes</h3>
      <p>Cargá las notas de las mesas de examen final y generá el acta para imprimir o guardar como PDF.</p>
      <div class="pie"><span></span><span class="menu-card-arrow">→</span></div>
    </RouterLink>
    <RouterLink class="menu-card" :to="{ name: 'inscriptos' }">
      <div class="menu-card-icon blue">📊</div>
      <h3>Inscriptos por materia</h3>
      <p>Consultá inscriptos habilitados por profesorado y materia, con exportación a CSV.</p>
      <div class="pie"><span></span><span class="menu-card-arrow">→</span></div>
    </RouterLink>
    <RouterLink class="menu-card" :to="{ name: 'directivos' }">
      <div class="menu-card-icon blue">📈</div>
      <h3>Directivos Consulta</h3>
      <p>Reportes generales y búsqueda de alumnos y docentes del instituto.</p>
      <div class="pie"><span></span><span class="menu-card-arrow">→</span></div>
    </RouterLink>
  </div>
</template>

<style scoped>
.contador { margin: 0; }
.contador b { display: block; font-size: 28px; font-weight: 700; }
.contador.aviso { background: var(--warn-bg); border-color: #f5dcb0; }
.contador.aviso b { color: var(--warn); }
.contador.info { background: var(--info-bg); border-color: #c0d4f5; }
.contador.info b { color: var(--info); }
.pie { display: flex; align-items: center; justify-content: space-between; margin-top: 8px; }
</style>
