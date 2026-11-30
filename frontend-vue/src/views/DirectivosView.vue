<script setup>
import { ref, onMounted } from 'vue'
import { RouterLink } from 'vue-router'
import TablaSimple from '../components/TablaSimple.vue'
import { directivosApi, catalogoApi } from '../api/cliente'
import { ESTADO_INSCRIPCION } from '../api/formato'
import { descargarCsv } from '../api/csv'

const resumen = ref(null)
const carreras = ref([])
const error = ref('')

const filtroAlumnos = ref({ q: '', id_carrera: '', anio: '' })
const alumnos = ref(null)
const filtroDocentes = ref({ q: '', id_carrera: '' })
const docentes = ref(null)

onMounted(async () => {
  try {
    ;[resumen.value, carreras.value] = await Promise.all([directivosApi.resumen(), catalogoApi.carreras()])
  } catch (e) {
    error.value = e.message
  }
})

const sinVacios = (o) => Object.fromEntries(Object.entries(o).filter(([, v]) => v !== '' && v !== null))

async function buscarAlumnos() {
  try {
    const filas = await directivosApi.alumnos(sinVacios(filtroAlumnos.value))
    alumnos.value = filas.map((a) => ({
      ...a,
      nombre_completo: `${a.apellido}, ${a.nombre}`,
      anio: a.anio_actual + '°',
      estado: ESTADO_INSCRIPCION[a.estado_general]?.texto ?? a.estado_general,
    }))
  } catch (e) {
    error.value = e.message
  }
}

async function buscarDocentes() {
  try {
    const filas = await directivosApi.docentes(sinVacios(filtroDocentes.value))
    docentes.value = filas.map((d) => ({ ...d, nombre_completo: `${d.apellido}, ${d.nombre}` }))
  } catch (e) {
    error.value = e.message
  }
}

const COL_ALUMNOS = [
  { campo: 'nombre_completo', titulo: 'Apellido y nombre' }, { campo: 'dni', titulo: 'DNI' },
  { campo: 'nombre_carrera', titulo: 'Carrera' }, { campo: 'anio', titulo: 'Año' }, { campo: 'estado', titulo: 'Estado' },
]
const COL_DOCENTES = [
  { campo: 'nombre_completo', titulo: 'Apellido y nombre' }, { campo: 'email', titulo: 'Correo' }, { campo: 'carreras', titulo: 'Carrera/s' },
]

const exportar = (nombre, columnas, filas) =>
  descargarCsv(nombre, columnas.map((c) => c.titulo), filas.map((f) => columnas.map((c) => f[c.campo])))
</script>

<template>
  <div class="page-hero">
    <h1>Panel Directivos</h1>
    <p>Consultas y reportes generales del instituto. Solo lectura.</p>
  </div>
  <div v-if="error" class="alert alert-error" style="margin-bottom: 12px">{{ error }}</div>

  <div class="card">
    <h3 class="card-title">📊 Estadísticas de finales y cursadas</h3>
    <p class="card-subtitle">Anotados, presentes, aprobados y ausentes por turno; resultados de cursadas por año. Con detalle por materia.</p>
    <RouterLink to="/directivos/estadisticas" class="btn btn-primary btn-full" style="text-align: center">Ver estadísticas</RouterLink>
  </div>

  <p v-if="!resumen && !error" class="text-muted">Cargando reportes...</p>
  <template v-if="resumen">
    <div class="grid grid-2" style="gap: 20px; align-items: start">
      <div class="card">
        <h3 class="card-title">Alumnos activos por carrera</h3>
        <p class="card-subtitle">Con inscripción vigente (no rechazados ni inactivos).</p>
        <TablaSimple :columnas="[{ campo: 'nombre_carrera', titulo: 'Profesorado' }, { campo: 'total', titulo: 'Alumnos' }]"
          :filas="resumen.alumnos_por_carrera" />
      </div>
      <div class="card">
        <h3 class="card-title">Docentes por carrera</h3>
        <p class="card-subtitle">Docentes activos con al menos una materia asignada.</p>
        <TablaSimple :columnas="[{ campo: 'nombre_carrera', titulo: 'Profesorado' }, { campo: 'total', titulo: 'Docentes' }]"
          :filas="resumen.docentes_por_carrera" />
      </div>
    </div>

    <div class="card">
      <h3 class="card-title">Alumnos por año</h3>
      <div class="por-anio">
        <div v-for="a in resumen.alumnos_por_anio" :key="a.anio_actual" class="card mini">
          <b>{{ a.total }}</b><span>{{ a.anio_actual }}° año</span>
        </div>
      </div>
      <TablaSimple :columnas="[{ campo: 'nombre_carrera', titulo: 'Profesorado' }, { campo: 'anio_actual', titulo: 'Año' }, { campo: 'total', titulo: 'Alumnos' }]"
        :filas="resumen.alumnos_por_carrera_y_anio" />
    </div>
  </template>

  <div class="card">
    <h3 class="card-title">Buscar alumnos</h3>
    <form class="filter-bar" @submit.prevent="buscarAlumnos">
      <input v-model="filtroAlumnos.q" type="search" placeholder="Nombre, apellido o DNI">
      <select v-model="filtroAlumnos.id_carrera" style="max-width: 240px">
        <option value="">Todas las carreras</option>
        <option v-for="c in carreras" :key="c.id_carrera" :value="c.id_carrera">{{ c.nombre_carrera }}</option>
      </select>
      <select v-model="filtroAlumnos.anio" style="max-width: 130px">
        <option value="">Todos los años</option>
        <option v-for="n in 4" :key="n" :value="n">{{ n }}° año</option>
      </select>
      <button class="btn btn-primary" type="submit">Buscar</button>
      <button v-if="alumnos?.length" class="btn btn-secondary" type="button"
        @click="exportar('alumnos_ifdc.csv', COL_ALUMNOS, alumnos)">⭳ CSV</button>
    </form>
    <template v-if="alumnos">
      <p class="text-sm text-muted">{{ alumnos.length }} alumno(s){{ alumnos.length === 200 ? ' (se muestran los primeros 200; acotá la búsqueda)' : '' }}.</p>
      <TablaSimple :columnas="COL_ALUMNOS" :filas="alumnos" vacio="No se encontraron alumnos con ese criterio." />
    </template>
  </div>

  <div class="card">
    <h3 class="card-title">Buscar docentes</h3>
    <form class="filter-bar" @submit.prevent="buscarDocentes">
      <input v-model="filtroDocentes.q" type="search" placeholder="Nombre o apellido">
      <select v-model="filtroDocentes.id_carrera" style="max-width: 240px">
        <option value="">Todas las carreras</option>
        <option v-for="c in carreras" :key="c.id_carrera" :value="c.id_carrera">{{ c.nombre_carrera }}</option>
      </select>
      <button class="btn btn-primary" type="submit">Buscar</button>
      <button v-if="docentes?.length" class="btn btn-secondary" type="button"
        @click="exportar('docentes_ifdc.csv', COL_DOCENTES, docentes)">⭳ CSV</button>
    </form>
    <template v-if="docentes">
      <p class="text-sm text-muted">{{ docentes.length }} docente(s).</p>
      <TablaSimple :columnas="COL_DOCENTES" :filas="docentes" vacio="No se encontraron docentes con ese criterio." />
    </template>
  </div>
</template>

<style scoped>
.por-anio { display: grid; grid-template-columns: repeat(auto-fit, minmax(110px, 1fr)); gap: 10px; margin-bottom: 16px; }
.mini { margin: 0; padding: 14px; text-align: center; display: flex; flex-direction: column; }
.mini b { font-size: 24px; color: var(--primary); }
.mini span { font-size: 13px; color: var(--text-3); }
</style>
