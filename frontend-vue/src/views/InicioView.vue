<script setup>
// Menú principal del sistema (antes frontend/inicio/index.html): un acceso por panel.
// Directivos no tiene tarjeta: entran por /app/ingresar/directivos.
import { ref, onMounted } from 'vue'

const PANELES = [
  { a: { name: 'ingresar-estudiante' }, color: 'lima', icono: '🎓', titulo: 'Estudiantes',
    texto: 'Ingresá con tu DNI para completar tu inscripción, ver el estado de tu trámite y gestionar tus materias.' },
  { a: { name: 'ingresar-secretaria' }, color: 'naranja', icono: '📋', titulo: 'Secretaría',
    texto: 'Revisá ingresantes, verificá cursadas y gestioná las inscripciones a materias.' },
  { a: { name: 'ingresar-tic' }, color: 'celeste', icono: '💻', titulo: 'Área TIC',
    texto: 'Gestioná la carga de estudiantes aprobados en la plataforma institucional.' },
  { a: { name: 'ingresar-docente' }, color: 'tierra', icono: '🧑‍🏫', titulo: 'Docentes',
    texto: 'Cargá resultados de cursadas y notas de exámenes finales de tus materias.' },
]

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
  <div class="page-banner">
    <strong>Ciclo lectivo 2026</strong>
    <span class="banner-pill">Inscripciones abiertas</span>
  </div>

  <div class="page-hero text-center" style="margin-bottom: 8px">
    <h1>Gestión Académica</h1>
    <p>Seleccioná tu acceso según tu rol en la institución.</p>
  </div>

  <div class="menu-grid">
    <RouterLink v-for="p in PANELES" :key="p.titulo" :to="p.a" class="menu-card" :class="'menu-card--' + p.color">
      <div class="menu-card-top">{{ p.icono }}</div>
      <div class="menu-card-body">
        <h3>{{ p.titulo }}</h3>
        <p>{{ p.texto }}</p>
        <div class="menu-card-footer">
          <span class="menu-card-go">Ingresar</span>
          <span class="menu-card-arrow">→</span>
        </div>
      </div>
    </RouterLink>
  </div>

  <div v-if="sinServidor" class="alert alert-warn" style="margin-top: 24px">
    <span>⚠</span><span>El servidor no responde. Algunos servicios pueden no estar disponibles.</span>
  </div>
</template>
