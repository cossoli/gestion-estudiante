<script setup>
import { ref, computed, onMounted, watch } from 'vue'
import SelectorMateria from '../components/SelectorMateria.vue'
import { secretariaApi } from '../api/cliente'

const anio = ref(new Date().getFullYear())
const anios = ref([])
const materias = ref([])
const soloConInscriptos = ref(true)
const cargando = ref(true)
const error = ref('')

const idCarrera = ref('')
const idMateria = ref('')
const materiaElegida = ref(null)
const alumnos = ref(null)

async function cargarTotales() {
  cargando.value = true
  error.value = ''
  try {
    const d = await secretariaApi.inscriptosPorMateria(anio.value)
    materias.value = d.materias
    anios.value = d.anios.includes(anio.value) ? d.anios : [anio.value, ...d.anios]
  } catch (e) {
    error.value = e.message
  } finally {
    cargando.value = false
  }
}
onMounted(cargarTotales)
watch(anio, () => { cargarTotales(); cargarAlumnos() })

const visibles = computed(() => materias.value.filter((m) => !soloConInscriptos.value || m.inscriptos > 0))
const total = computed(() => visibles.value.reduce((s, m) => s + m.inscriptos, 0))

async function cargarAlumnos() {
  alumnos.value = null
  if (!idMateria.value) return
  try {
    alumnos.value = await secretariaApi.alumnosDeMateria(idMateria.value, anio.value)
  } catch (e) {
    error.value = e.message
  }
}
watch(idMateria, cargarAlumnos)

function csv(filas, nombre) {
  const texto = filas.map((f) => f.map((v) => `"${String(v ?? '').replace(/"/g, '""')}"`).join(';')).join('\r\n')
  const a = document.createElement('a')
  a.href = URL.createObjectURL(new Blob(['﻿' + texto], { type: 'text/csv;charset=utf-8' }))
  a.download = nombre
  a.click()
  URL.revokeObjectURL(a.href)
}
const exportarTotales = () => csv([['Profesorado', 'Año', 'Materia', 'Inscriptos habilitados'],
  ...visibles.value.map((m) => [m.nombre_carrera, m.anio_plan, m.nombre_materia, m.inscriptos])], `inscriptos_por_materia_${anio.value}.csv`)
const exportarAlumnos = () => csv([['Apellido', 'Nombre', 'DNI', 'Correo'], ...alumnos.value.map((a) => [a.apellido, a.nombre, a.dni, a.correo])],
  `inscriptos_${materiaElegida.value.nombre_materia.replace(/[^a-z0-9]+/gi, '_')}_${anio.value}.csv`)
</script>

<template>
  <div class="page-hero">
    <h1>Inscriptos por materia</h1>
    <p>Inscriptos habilitados por Secretaría en cada materia del año lectivo.</p>
  </div>
  <div v-if="error" class="alert alert-error" style="margin-bottom: 12px">{{ error }}</div>

  <div class="grid grid-2 columnas" style="gap: 20px; align-items: start">
    <div class="card">
      <div class="filter-bar">
        <select v-model.number="anio" style="max-width: 140px">
          <option v-for="a in anios" :key="a" :value="a">Año {{ a }}</option>
        </select>
        <label class="check"><input v-model="soloConInscriptos" type="checkbox"> Solo con inscriptos</label>
        <button class="btn btn-secondary" :disabled="!visibles.length" @click="exportarTotales">⭳ CSV</button>
      </div>
      <p v-if="cargando" class="text-muted">Cargando...</p>
      <div v-else class="table-wrap" style="max-height: 65vh; overflow-y: auto">
        <table>
          <thead><tr><th>Profesorado</th><th>Materia</th><th>Inscriptos</th></tr></thead>
          <tbody>
            <tr v-for="m in visibles" :key="m.id_materia">
              <td class="text-sm">{{ m.nombre_carrera }}</td>
              <td><strong>{{ m.nombre_materia }}</strong> <span class="text-muted text-sm">({{ m.anio_plan }}°)</span></td>
              <td><span class="pill" :class="m.inscriptos ? 'pill-aprobado' : 'pill-pendiente'">{{ m.inscriptos }}</span></td>
            </tr>
          </tbody>
          <tfoot v-if="visibles.length"><tr><td colspan="2"><b>Total</b></td><td><b>{{ total }}</b></td></tr></tfoot>
        </table>
        <div v-if="!visibles.length" class="empty-state"><p>No hay inscriptos habilitados en {{ anio }}.</p></div>
      </div>
    </div>

    <div class="card">
      <h3 style="margin-top: 0">Alumnos de una materia</h3>
      <div class="grid" style="gap: 12px">
        <SelectorMateria v-model:carrera="idCarrera" v-model:materia="idMateria" @materia-elegida="materiaElegida = $event" />
      </div>
      <template v-if="alumnos">
        <div style="display: flex; justify-content: space-between; align-items: center; margin: 16px 0 8px">
          <b>{{ alumnos.length }} inscripto{{ alumnos.length === 1 ? '' : 's' }} en {{ anio }}</b>
          <button class="btn btn-secondary" :disabled="!alumnos.length" @click="exportarAlumnos">⭳ CSV</button>
        </div>
        <div class="table-wrap">
          <table>
            <thead><tr><th>Apellido</th><th>Nombre</th><th>DNI</th><th>Correo</th></tr></thead>
            <tbody>
              <tr v-for="a in alumnos" :key="a.dni">
                <td>{{ a.apellido }}</td><td>{{ a.nombre }}</td><td>{{ a.dni }}</td><td class="text-sm">{{ a.correo || '—' }}</td>
              </tr>
            </tbody>
          </table>
          <div v-if="!alumnos.length" class="empty-state"><p>No hay alumnos habilitados en esta materia.</p></div>
        </div>
      </template>
      <p v-else class="text-muted text-sm" style="margin-top: 12px">Elegí profesorado y materia para ver los alumnos.</p>
    </div>
  </div>
</template>

<style scoped>
.check { display: flex; align-items: center; gap: 6px; white-space: nowrap; cursor: pointer; }
.check input { width: 18px; height: 18px; min-width: 0; flex: none; padding: 0; appearance: auto; accent-color: #4caf1a; }
@media (max-width: 900px) { .columnas { grid-template-columns: 1fr; } }
</style>
