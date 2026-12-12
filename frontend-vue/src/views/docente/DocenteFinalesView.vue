<script setup>
import { ref, computed, onMounted } from 'vue'
import ModalBase from '../../components/ModalBase.vue'
import { docenteApi, ErrorApi } from '../../api/cliente'
import { TURNOS, textoTurno, fechaAR, textoCarga } from '../../api/formato'

const mesas = ref([])
const cargando = ref(true)
const error = ref('')
const filtros = ref({ turno: '', estado: '' })

onMounted(async () => {
  try {
    mesas.value = await docenteApi.mesas()
  } catch (e) {
    error.value = e.message
  } finally {
    cargando.value = false
  }
})

const porCarrera = computed(() => {
  const g = {}
  for (const m of mesas.value) {
    if (filtros.value.turno && m.turno !== filtros.value.turno) continue
    if (filtros.value.estado && m.activa !== (filtros.value.estado === '1')) continue
    ;(g[m.nombre_carrera] ??= []).push(m)
  }
  return g
})

// ── Modal de una mesa ──
const mesa = ref(null)
const inscriptos = ref([])
const edicion = ref({})   // id_inscripcion → { resultado, nota }
const errores = ref({})   // id_inscripcion → mensaje

async function abrir(m) {
  mesa.value = m
  inscriptos.value = []
  errores.value = {}
  try {
    inscriptos.value = await docenteApi.inscriptosMesa(m.id_mesa)
    edicion.value = Object.fromEntries(inscriptos.value.map((i) => [i.id_inscripcion, { resultado: i.resultado ?? '', nota: i.nota_obtenida ?? '' }]))
  } catch (e) {
    error.value = e.message
  }
}

async function guardar(i) {
  const e = edicion.value[i.id_inscripcion]
  errores.value = { ...errores.value, [i.id_inscripcion]: '' }
  try {
    const act = await docenteApi.notaFinal(i.id_inscripcion, e.resultado, e.resultado === 'ausente' ? null : e.nota)
    Object.assign(i, act)
  } catch (err) {
    const msg = err instanceof ErrorApi && err.status === 422 ? Object.values(err.campos).join(' ') : err.message
    errores.value = { ...errores.value, [i.id_inscripcion]: msg }
  }
}

const CONDICION = { pendiente: ['Pend. verificación', 'pill-pendiente'], apto: ['Apto', 'pill-aprobado'], no_apto: ['No apto', 'pill-rechazado'] }
const RESULTADO = { aprobado: ['Aprobado', 'pill-aprobado'], reprobado: ['Reprobado', 'pill-rechazado'], ausente: ['Ausente', 'pill-pendiente'] }
</script>

<template>
  <div class="page-hero">
    <h1>Exámenes finales</h1>
    <p>Tus mesas de examen. Podés cargar la nota de los alumnos que Secretaría marcó como aptos.</p>
  </div>

  <div class="card" style="padding: 16px 20px">
    <div class="filter-bar" style="margin: 0">
      <select v-model="filtros.turno" style="max-width: 190px">
        <option value="">Todos los turnos</option>
        <option v-for="t in TURNOS" :key="t.valor" :value="t.valor">{{ t.texto }}</option>
      </select>
      <select v-model="filtros.estado" style="max-width: 160px">
        <option value="">Todas</option><option value="1">Activas</option><option value="0">Cerradas</option>
      </select>
    </div>
  </div>

  <div v-if="error" class="alert alert-error" style="margin-bottom: 12px">{{ error }}</div>
  <p v-if="cargando" class="text-muted">Cargando...</p>
  <div v-else-if="!Object.keys(porCarrera).length" class="empty-state card"><div class="empty-state-icon">📝</div><p>No tenés mesas de examen asignadas.</p></div>

  <div v-for="(lista, carrera) in porCarrera" :key="carrera" class="card">
    <div class="carrera">{{ carrera }}</div>
    <div v-for="m in lista" :key="m.id_mesa" class="mesa">
      <div>
        <div class="mesa-titulo">{{ m.nombre_materia }} <span v-if="m.condicion === 'libre'" class="pill pill-libre">Libre</span></div>
        <div class="text-sm text-muted">{{ textoTurno(m.turno) }} {{ m.anio }}<template v-if="m.fecha_mesa"> · {{ fechaAR(m.fecha_mesa) }}</template><template v-if="m.hora_mesa"> · {{ m.hora_mesa }} h</template><template v-if="m.aula"> · 📍 {{ m.aula }}</template></div>
      </div>
      <div class="mesa-der">
        <span class="pill" :class="m.activa ? 'pill-aprobado' : 'pill-pendiente'">{{ m.activa ? 'Activa' : 'Cerrada' }}</span>
        <span class="text-sm text-muted">{{ m.total_inscriptos }} inscripto(s)</span>
        <button class="btn btn-primary chico" @click="abrir(m)">👥 Alumnos y notas</button>
      </div>
    </div>
  </div>

  <ModalBase v-if="mesa" :titulo="`${mesa.nombre_materia} — ${textoTurno(mesa.turno)} ${mesa.anio}`" ancho="860px" @cerrar="mesa = null">
    <p v-if="!inscriptos.length" class="text-muted">No hay alumnos inscriptos todavía.</p>
    <div v-else class="table-wrap">
      <table>
        <thead><tr><th>Alumno</th><th>DNI</th><th>Condición</th><th>Resultado</th><th>Cargar</th></tr></thead>
        <tbody>
          <tr v-for="i in inscriptos" :key="i.id_inscripcion">
            <td class="td-name">{{ i.apellido }}, {{ i.nombre }}</td>
            <td>{{ i.dni }}</td>
            <td><span class="pill" :class="CONDICION[i.estado_condicion]?.[1]">{{ CONDICION[i.estado_condicion]?.[0] }}</span></td>
            <td>
              <span v-if="i.resultado" class="pill" :class="RESULTADO[i.resultado][1]">{{ RESULTADO[i.resultado][0] }}</span>
              <b v-if="i.nota_obtenida != null"> {{ i.nota_obtenida }}</b>
              <span v-if="!i.resultado" class="text-muted">—</span>
              <div v-if="i.resultado && i.cargado_por" class="td-sub">{{ textoCarga(i.cargado_por, i.fecha_carga) }}</div>
            </td>
            <td>
              <span v-if="i.resultado" class="text-sm text-muted">🔒 Nota cerrada. Para corregirla, pedíselo a Secretaría.</span>
              <div v-else-if="i.estado_condicion === 'apto'" class="carga">
                <input v-model="edicion[i.id_inscripcion].nota" type="number" min="1" max="10" step="0.01" inputmode="decimal" placeholder="Nota"
                  :disabled="edicion[i.id_inscripcion].resultado === 'ausente'">
                <select v-model="edicion[i.id_inscripcion].resultado">
                  <option value="">Resultado</option>
                  <option value="aprobado">Aprobado</option><option value="reprobado">Reprobado</option><option value="ausente">Ausente</option>
                </select>
                <button class="btn btn-primary chico" :disabled="!edicion[i.id_inscripcion].resultado" @click="guardar(i)">✓</button>
              </div>
              <span v-else class="text-sm text-muted">{{ i.estado_condicion === 'no_apto' ? 'No apto' : 'Falta verificación de Secretaría' }}</span>
              <div v-if="errores[i.id_inscripcion]" class="err">{{ errores[i.id_inscripcion] }}</div>
            </td>
          </tr>
        </tbody>
      </table>
    </div>
    <template #pie>
      <div class="modal-footer"><button class="btn btn-secondary" @click="mesa = null">Cerrar</button></div>
    </template>
  </ModalBase>
</template>

<style scoped>
.carrera { font-size: 12px; font-weight: 700; text-transform: uppercase; letter-spacing: 0.04em; color: var(--text-3); margin-bottom: 8px; }
.mesa { display: flex; justify-content: space-between; align-items: center; gap: 12px; flex-wrap: wrap; padding: 12px 0; border-top: 1px solid var(--border); }
.mesa:first-of-type { border-top: none; }
.mesa-titulo { font-weight: 700; }
.mesa-der { display: flex; align-items: center; gap: 10px; flex-wrap: wrap; }
.pill-libre { background: #e3f0ff; color: #1a56a0; margin-left: 6px; }
.chico { padding: 6px 12px; font-size: 12px; }
.carga { display: flex; gap: 6px; align-items: center; }
.carga input { width: 80px; padding: 6px 8px; font-size: 13px; }
.carga select { width: auto; padding: 6px 8px; font-size: 13px; }
.err { color: var(--bad, #c0392b); font-size: 12px; margin-top: 4px; }
</style>
