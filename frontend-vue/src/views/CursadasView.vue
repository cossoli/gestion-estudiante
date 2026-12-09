<script setup>
import { ref, computed, onMounted } from 'vue'
import ModalConfirmar from '../components/ModalConfirmar.vue'
import ModalObservaciones from '../components/ModalObservaciones.vue'
import ModalCorreo from '../components/ModalCorreo.vue'
import { secretariaApi } from '../api/cliente'
import { correoNoApto } from '../api/correo'
import { RESULTADO_CURSADA, textoCarga } from '../api/formato'

const VERIFICACION = {
  pendiente: { texto: 'Pendiente', clase: 'pill-pendiente' },
  apto: { texto: 'Apto', clase: 'pill-aprobado' },
  no_apto: { texto: 'No apto', clase: 'pill-rechazado' },
}

const anio = ref(new Date().getFullYear())
const alumnos = ref([])
const cargando = ref(true)
const error = ref('')
const filtros = ref({ texto: '', estado: '', carrera: '' })
const abiertos = ref(new Set())
const resultadoElegido = ref({}) // id_inscripcion_materia → resultado elegido en el select

const pedido = ref(null)  // { alumno, materia, estado }
const correo = ref(null)

async function cargar() {
  cargando.value = true
  error.value = ''
  try {
    alumnos.value = await secretariaApi.cursadas(anio.value)
    resultadoElegido.value = Object.fromEntries(
      alumnos.value.flatMap((a) => a.materias.map((m) => [m.id_inscripcion_materia, m.resultado ?? ''])))
  } catch (e) {
    error.value = e.message
  } finally {
    cargando.value = false
  }
}
onMounted(cargar)

const carreras = computed(() => [...new Set(alumnos.value.map((a) => a.nombre_carrera))].sort())

const contadores = computed(() => {
  let pendientes = 0, noAptos = 0
  alumnos.value.forEach((a) => a.materias.forEach((m) => {
    if (m.verificacion === 'pendiente') pendientes++
    if (m.verificacion === 'no_apto') noAptos++
  }))
  return { pendientes, noAptos }
})

const filtrados = computed(() => {
  const f = filtros.value
  const t = f.texto.trim().toLowerCase()
  return alumnos.value.filter((a) =>
    (!t || `${a.apellido} ${a.nombre} ${a.dni} ${a.nombre_carrera}`.toLowerCase().includes(t)) &&
    (!f.carrera || a.nombre_carrera === f.carrera) &&
    (!f.estado || a.materias.some((m) => m.verificacion === f.estado)))
})

const cuenta = (a, estado) => a.materias.filter((m) => m.verificacion === estado).length

function alternar(id) {
  const s = new Set(abiertos.value)
  s.has(id) ? s.delete(id) : s.add(id)
  abiertos.value = s
}

const nombreDe = (a) => `${a.apellido} ${a.nombre}`

async function verificar(observaciones = '', conCorreo = false) {
  const { alumno, materia, estado } = pedido.value
  pedido.value = null
  try {
    const r = await secretariaApi.verificarCursada(materia.id_inscripcion_materia, estado, observaciones)
    materia.verificacion = r.verificacion
    materia.observaciones = observaciones || null
    if (conCorreo && alumno.correo) {
      correo.value = { para: alumno.correo, correo: correoNoApto(nombreDe(alumno), materia.nombre_materia, observaciones) }
    }
  } catch (e) {
    error.value = e.message
  }
}

async function guardarResultado(materia) {
  const resultado = resultadoElegido.value[materia.id_inscripcion_materia]
  if (!resultado) return
  try {
    const act = await secretariaApi.resultadoCursada(materia.id_inscripcion_materia, resultado)
    materia.resultado = resultado
    materia.cargado_por = act?.cargado_por ?? null
    materia.fecha_carga = act?.fecha_carga ?? null
  } catch (e) {
    error.value = e.message
  }
}
</script>

<template>
  <div class="page-hero">
    <h1>Alumnos cursando</h1>
    <p>Verificá las inscripciones a materias, controlá las correlativas y cargá el resultado de cada cursada.</p>
  </div>

  <div class="grid grid-2" style="gap: 16px; margin-bottom: 20px">
    <div class="card contador pendientes"><b>{{ contadores.pendientes }}</b><span>Inscripciones pendientes de verificación</span></div>
    <div class="card contador no-aptos"><b>{{ contadores.noAptos }}</b><span>No aptos</span></div>
  </div>

  <div v-if="error" class="alert alert-error" style="margin-bottom: 12px">{{ error }}</div>

  <div class="card">
    <div class="filter-bar">
      <input v-model="filtros.texto" type="search" placeholder="Buscar por nombre, DNI o carrera...">
      <select v-model="filtros.estado" style="max-width: 210px">
        <option value="">Todos los estados</option>
        <option value="pendiente">Pendientes de verificación</option>
        <option value="apto">Aptos</option>
        <option value="no_apto">No aptos</option>
      </select>
      <select v-model="filtros.carrera" style="max-width: 220px">
        <option value="">Todas las carreras</option>
        <option v-for="c in carreras" :key="c" :value="c">{{ c }}</option>
      </select>
      <input v-model.number="anio" type="number" title="Año lectivo" style="max-width: 110px" @change="cargar">
      <button class="btn btn-secondary" @click="cargar">⟳ Actualizar</button>
    </div>

    <p v-if="cargando" class="text-muted">Cargando...</p>
    <div v-else class="table-wrap">
      <table>
        <thead>
          <tr><th></th><th>Alumno</th><th>DNI</th><th>Carrera</th><th>Año</th><th>Materias {{ anio }}</th><th>Estado</th></tr>
        </thead>
        <tbody>
          <template v-for="a in filtrados" :key="a.id_estudiante">
            <tr>
              <td><button class="expandir" @click="alternar(a.id_estudiante)">{{ abiertos.has(a.id_estudiante) ? '▼' : '▶' }}</button></td>
              <td>
                <div class="td-name">{{ a.apellido }}, {{ a.nombre }}</div>
                <div class="td-sub">{{ a.correo || '' }}<span v-if="!a.correo" style="color: var(--warn)">Sin correo</span></div>
              </td>
              <td>{{ a.dni }}</td>
              <td>{{ a.nombre_carrera }}</td>
              <td>{{ a.anio_actual }}°</td>
              <td class="text-sm">{{ a.materias.length }} materia{{ a.materias.length === 1 ? '' : 's' }}</td>
              <td>
                <span v-if="cuenta(a, 'pendiente')" class="pill pill-observado">{{ cuenta(a, 'pendiente') }} pendiente{{ cuenta(a, 'pendiente') > 1 ? 's' : '' }}</span>
                <span v-if="cuenta(a, 'no_apto')" class="pill pill-rechazado" style="margin-left: 4px">{{ cuenta(a, 'no_apto') }} no apto{{ cuenta(a, 'no_apto') > 1 ? 's' : '' }}</span>
                <span v-if="!cuenta(a, 'pendiente') && !cuenta(a, 'no_apto') && a.materias.length" class="pill pill-aprobado">Todo verificado</span>
              </td>
            </tr>
            <template v-if="abiertos.has(a.id_estudiante)">
              <tr v-if="!a.materias.length" class="fila-materia"><td></td><td colspan="6" class="text-muted text-sm">Sin inscripciones a materias en {{ anio }}.</td></tr>
              <tr v-for="m in a.materias" :key="m.id_inscripcion_materia" class="fila-materia">
                <td></td>
                <td style="padding-left: 28px">
                  <strong>{{ m.nombre_materia }}</strong>
                  <div class="text-sm text-muted">{{ m.codigo_materia }} — {{ m.formato }} — {{ m.carrera_materia }}</div>
                  <div v-if="m.observaciones" class="text-sm" style="color: var(--warn)">{{ m.observaciones }}</div>
                </td>
                <td colspan="2">
                  <div v-for="c in m.correlativas_ok" :key="c" class="corr ok">✓ {{ c }}</div>
                  <div v-for="c in m.correlativas_fail" :key="c" class="corr fail">✕ {{ c }}</div>
                  <span v-if="!m.correlativas_ok.length && !m.correlativas_fail.length" class="text-muted text-sm">Sin correlativas</span>
                </td>
                <td>
                  <div v-if="m.verificacion === 'pendiente'" class="actions" style="gap: 6px">
                    <button class="btn btn-ok chico" @click="pedido = { alumno: a, materia: m, estado: 'apto' }">✓ Apto</button>
                    <button class="btn btn-bad chico" @click="pedido = { alumno: a, materia: m, estado: 'no_apto' }">✕ No apto</button>
                  </div>
                  <div v-else class="actions" style="gap: 6px">
                    <span class="pill" :class="VERIFICACION[m.verificacion].clase">{{ VERIFICACION[m.verificacion].texto }}</span>
                    <button class="btn btn-secondary chico" @click="pedido = { alumno: a, materia: m, estado: 'pendiente' }">↩ Revertir</button>
                  </div>
                </td>
                <td colspan="2">
                  <div v-if="m.resultado" class="cartel-pasada">
                    🔒 <b>Cursada pasada:</b> {{ RESULTADO_CURSADA[m.resultado] }}
                    <div v-if="m.cargado_por" class="text-sm">{{ textoCarga(m.cargado_por, m.fecha_carga) }}</div>
                  </div>
                  <div class="actions" style="gap: 6px; flex-wrap: nowrap">
                    <select v-model="resultadoElegido[m.id_inscripcion_materia]" class="sel-chico">
                      <option value="">— Resultado —</option>
                      <option v-for="(texto, clave) in RESULTADO_CURSADA" :key="clave" :value="clave">{{ texto }}</option>
                    </select>
                    <button class="btn btn-primary chico" :disabled="!resultadoElegido[m.id_inscripcion_materia] || resultadoElegido[m.id_inscripcion_materia] === m.resultado"
                      @click="guardarResultado(m)">{{ m.resultado ? 'Corregir' : 'Guardar' }}</button>
                  </div>
                </td>
              </tr>
            </template>
          </template>
        </tbody>
      </table>
      <div v-if="!filtrados.length" class="empty-state"><div class="empty-state-icon">📚</div><p>No hay alumnos con ese criterio.</p></div>
    </div>
  </div>

  <ModalConfirmar v-if="pedido && pedido.estado !== 'no_apto'"
    :titulo="pedido.estado === 'apto' ? 'Habilitar cursada' : 'Volver a pendiente'"
    :mensaje="pedido.estado === 'apto'
      ? `¿Confirmás que ${nombreDe(pedido.alumno)} está apto para cursar ${pedido.materia.nombre_materia}?`
      : `La inscripción de ${nombreDe(pedido.alumno)} a ${pedido.materia.nombre_materia} vuelve a quedar pendiente de verificación.`"
    :clase-ok="pedido.estado === 'apto' ? 'btn-ok' : 'btn-primary'"
    :texto-ok="pedido.estado === 'apto' ? 'Sí, habilitar' : 'Revertir'"
    @cerrar="pedido = null" @confirmar="verificar()" />

  <ModalObservaciones v-if="pedido?.estado === 'no_apto'" :titulo="`No apto — ${nombreDe(pedido.alumno)}`"
    :placeholder="`Indicá por qué no puede cursar ${pedido.materia.nombre_materia}...`" :tiene-correo="!!pedido.alumno.correo"
    @cerrar="pedido = null" @guardar="({ texto, conCorreo }) => verificar(texto, conCorreo)" />

  <ModalCorreo v-if="correo" :para="correo.para" :correo="correo.correo" @cerrar="correo = null" />
</template>

<style scoped>
.cartel-pasada { background: var(--ok-bg, #e6f4ea); color: var(--ok, #2e7d32); border-radius: 8px; padding: 6px 10px; font-size: 13px; margin-bottom: 6px; }
.contador { margin: 0; display: flex; flex-direction: column; }
.contador b { font-size: 28px; }
.contador span { font-size: 13px; color: var(--text-3); }
.contador.pendientes { background: var(--warn-bg); border-color: #f5dcb0; }
.contador.pendientes b { color: var(--warn); }
.contador.no-aptos { background: var(--bad-bg); border-color: #f5c2c2; }
.contador.no-aptos b { color: var(--bad); }
.expandir { background: none; border: none; cursor: pointer; font-size: 12px; padding: 4px 8px; }
.fila-materia td { background: var(--surface2, #f7faf5); }
.chico { padding: 4px 10px; font-size: 12px; }
.sel-chico { padding: 4px 8px; font-size: 12px; min-width: 150px; width: auto; }
.corr { font-size: 12px; }
.corr.ok { color: var(--ok, #2e7d32); }
.corr.fail { color: var(--bad, #c0392b); font-weight: 600; }
</style>
