<script setup>
import { ref, computed, onMounted, watch } from 'vue'
import { docenteApi } from '../../api/cliente'
import { RESULTADO_CURSADA, RESULTADO_CURSADA_PILL, textoCarga } from '../../api/formato'

const mes = new Date().getMonth() + 1
const periodo = ref(mes >= 8 ? '2' : '1') // '1' | '2' | 'anual'
const anio = ref(new Date().getFullYear())
const materias = ref([])
const alumnos = ref({})        // id_materia → [alumnos]
const elegido = ref({})        // id_inscripcion_materia → resultado elegido
const cargando = ref(true)
const error = ref('')
const guardado = ref({})       // id_inscripcion_materia → true (tilde temporal)

const delPeriodo = computed(() => materias.value.filter((m) =>
  periodo.value === 'anual' ? m.formato === 'anual' : m.formato === 'cuatrimestral' && String(m.cuatrimestre) === periodo.value))

const porCarrera = computed(() => {
  const g = {}
  for (const m of delPeriodo.value) (g[m.nombre_carrera] ??= []).push(m)
  return g
})

async function cargar() {
  cargando.value = true
  error.value = ''
  try {
    if (!materias.value.length) materias.value = (await docenteApi.yo()).materias
    const listas = await Promise.all(delPeriodo.value.map((m) => docenteApi.cursadas(m.id_materia, anio.value)))
    const nuevo = {}
    delPeriodo.value.forEach((m, i) => { nuevo[m.id_materia] = listas[i] })
    alumnos.value = nuevo
    elegido.value = Object.fromEntries(listas.flat().map((a) => [a.id_inscripcion_materia, a.resultado ?? '']))
  } catch (e) {
    error.value = e.message
  } finally {
    cargando.value = false
  }
}
onMounted(cargar)
watch([periodo, anio], cargar)

async function guardar(alumno) {
  const resultado = elegido.value[alumno.id_inscripcion_materia]
  try {
    const act = await docenteApi.resultadoCursada(alumno.id_inscripcion_materia, resultado)
    alumno.resultado = resultado
    alumno.cargado_por = act?.cargado_por ?? alumno.cargado_por
    alumno.fecha_carga = act?.fecha_carga ?? alumno.fecha_carga
    guardado.value = { ...guardado.value, [alumno.id_inscripcion_materia]: true }
    setTimeout(() => { guardado.value = { ...guardado.value, [alumno.id_inscripcion_materia]: false } }, 2000)
  } catch (e) {
    error.value = e.message
  }
}
</script>

<template>
  <div class="page-hero">
    <h1>Cursadas</h1>
    <p>Alumnos habilitados por Secretaría en tus materias. Cargá el resultado al cerrar la cursada.</p>
  </div>

  <div class="card" style="padding: 16px 20px">
    <div class="filter-bar" style="margin: 0">
      <select v-model="periodo" style="max-width: 200px">
        <option value="1">1° cuatrimestre</option>
        <option value="2">2° cuatrimestre</option>
        <option value="anual">Materias anuales</option>
      </select>
      <input v-model.number="anio" type="number" style="max-width: 120px">
      <button class="btn btn-secondary" @click="cargar">⟳ Actualizar</button>
    </div>
  </div>

  <div v-if="error" class="alert alert-error" style="margin-bottom: 12px">{{ error }}</div>
  <p v-if="cargando" class="text-muted">Cargando...</p>
  <div v-else-if="!delPeriodo.length" class="empty-state card"><div class="empty-state-icon">📚</div><p>No tenés materias en este período.</p></div>

  <div v-for="(mats, carrera) in porCarrera" v-else :key="carrera" class="card">
    <div class="carrera">{{ carrera }}</div>
    <div v-for="m in mats" :key="m.id_materia" class="materia">
      <div class="materia-titulo">{{ m.nombre_materia }}
        <span class="text-sm text-muted">· {{ m.codigo_materia }} · {{ (alumnos[m.id_materia] || []).length }} alumno(s)</span>
      </div>
      <p v-if="!(alumnos[m.id_materia] || []).length" class="text-sm text-muted">No hay alumnos habilitados en {{ anio }}.</p>
      <div v-else class="table-wrap">
        <table>
          <thead><tr><th>Alumno</th><th>DNI</th><th>Resultado de la cursada</th><th></th></tr></thead>
          <tbody>
            <tr v-for="a in alumnos[m.id_materia]" :key="a.id_inscripcion_materia">
              <td><div class="td-name">{{ a.apellido }}, {{ a.nombre }}</div><div class="td-sub">{{ a.correo }}</div></td>
              <td>{{ a.dni }}</td>
              <td v-if="a.resultado">
                <span class="pill" :class="RESULTADO_CURSADA_PILL[a.resultado]?.clase">🔒 Cursada pasada: {{ RESULTADO_CURSADA[a.resultado] }}</span>
                <div class="td-sub">{{ textoCarga(a.cargado_por, a.fecha_carga) }}</div>
              </td>
              <td v-if="a.resultado">
                <span v-if="guardado[a.id_inscripcion_materia]" class="ok">✓ Guardado</span>
                <span v-else class="text-sm text-muted">Cerrada. Para corregirla, pedíselo a Secretaría.</span>
              </td>
              <td v-if="!a.resultado">
                <select v-model="elegido[a.id_inscripcion_materia]" class="sel">
                  <option value="">— Sin resultado —</option>
                  <option v-for="(texto, clave) in RESULTADO_CURSADA" :key="clave" :value="clave">{{ texto }}</option>
                </select>
              </td>
              <td v-if="!a.resultado">
                <button class="btn btn-primary chico" :disabled="!elegido[a.id_inscripcion_materia] || elegido[a.id_inscripcion_materia] === a.resultado"
                  @click="guardar(a)">Guardar</button>
                <span v-if="guardado[a.id_inscripcion_materia]" class="ok">✓ Guardado</span>
              </td>
            </tr>
          </tbody>
        </table>
      </div>
    </div>
  </div>
</template>

<style scoped>
.carrera { font-size: 12px; font-weight: 700; text-transform: uppercase; letter-spacing: 0.04em; color: var(--text-3); margin-bottom: 8px; }
.materia { padding: 12px 0; border-top: 1px solid var(--border); }
.materia:first-of-type { border-top: none; }
.materia-titulo { font-weight: 700; margin-bottom: 8px; }
.sel { width: auto; min-width: 180px; padding: 6px 10px; font-size: 13px; }
.chico { padding: 6px 12px; font-size: 12px; }
.ok { color: var(--ok, #2e7d32); font-size: 13px; margin-left: 8px; }
</style>
