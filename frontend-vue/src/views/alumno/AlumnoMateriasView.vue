<script setup>
import { ref, computed, inject, onMounted } from 'vue'
import ModalBase from '../../components/ModalBase.vue'
import ModalConfirmar from '../../components/ModalConfirmar.vue'
import { alumnoApi } from '../../api/cliente'
import { RESULTADO_CURSADA_PILL } from '../../api/formato'

const { alumno } = inject('alumno')
const materias = ref([])
const cargando = ref(true)
const error = ref('')
const idCarrera = ref(alumno.value.carreras[0]?.id_carrera)

const ESTADO = {
  habilitado: { texto: 'En curso', clase: 'pill-aprobado', borde: 'apto' },
  pendiente: { texto: 'Pendiente de verificación', clase: 'pill-pendiente', borde: 'pendiente' },
  observado: { texto: 'Observada', clase: 'pill-observado', borde: 'pendiente' },
  rechazado: { texto: 'No habilitada', clase: 'pill-rechazado', borde: 'no-apto' },
}
// Observaciones que pone el sistema y no le dicen nada al alumno
const esObsInterna = (o) => !o || o.startsWith('Alta inicial')

async function cargar() {
  cargando.value = true
  try {
    materias.value = await alumnoApi.materias()
  } catch (e) {
    error.value = e.message
  } finally {
    cargando.value = false
  }
}
onMounted(cargar)

const carrera = computed(() => alumno.value.carreras.find((c) => c.id_carrera === idCarrera.value))
const deLaCarrera = computed(() => materias.value.filter((m) => m.id_carrera === idCarrera.value))

function estadoDe(m) {
  if (m.resultado_cursada) {
    const r = RESULTADO_CURSADA_PILL[m.resultado_cursada]
    return { ...r, borde: ['aprobado', 'promocion'].includes(m.resultado_cursada) ? 'aprobado' : 'no-apto' }
  }
  return ESTADO[m.estado_secretaria] || { texto: m.estado_secretaria, clase: '', borde: '' }
}

// Pedir inscripción a otra materia
const disponibles = ref(null) // null = modal cerrado
const pedido = ref(null)
async function abrirDisponibles() {
  disponibles.value = []
  try {
    disponibles.value = await alumnoApi.disponibles(idCarrera.value)
    if (!disponibles.value.length) disponibles.value = 'vacio'
  } catch (e) {
    disponibles.value = null
    error.value = e.message
  }
}
const porAnio = computed(() => {
  const g = {}
  if (Array.isArray(disponibles.value)) disponibles.value.forEach((m) => (g[m.anio_plan] ??= []).push(m))
  return g
})
async function confirmarPedido() {
  const m = pedido.value
  pedido.value = null
  try {
    await alumnoApi.pedirMateria(m.id_materia)
    disponibles.value = null
    await cargar()
  } catch (e) {
    error.value = e.message
  }
}
const cursadoTexto = (m) => (m.formato === 'cuatrimestral' ? `${m.cuatrimestre}° cuatrimestre` : 'Anual')
</script>

<template>
  <div v-if="error" class="alert alert-error" style="margin-bottom: 12px">{{ error }}</div>
  <div class="card">
    <div v-if="alumno.carreras.length > 1" class="selector-carrera">
      <button v-for="c in alumno.carreras" :key="c.id_carrera" class="btn chico"
        :class="c.id_carrera === idCarrera ? 'btn-primary' : 'btn-secondary'" @click="idCarrera = c.id_carrera">{{ c.nombre_carrera }}</button>
    </div>

    <div class="cabecera">
      <div>
        <h3 class="card-title" style="margin: 0">Mis materias {{ alumno.anio_lectivo }}</h3>
        <span class="text-sm text-muted">{{ carrera?.nombre_carrera }} · {{ carrera?.anio_actual }}° año · Cohorte {{ carrera?.anio_cohorte || '—' }}</span>
      </div>
      <button class="btn btn-primary" :disabled="!alumno.inscripcion_materias_abierta" @click="abrirDisponibles"
        :title="alumno.inscripcion_materias_abierta ? '' : 'La inscripción a materias está cerrada'">+ Anotarme a una materia</button>
    </div>

    <p v-if="cargando" class="text-muted">Cargando...</p>
    <div v-else-if="!deLaCarrera.length" class="empty-state">
      <div class="empty-state-icon">📚</div>
      <p>No tenés materias este año. Usá "+ Anotarme a una materia" para pedir inscripción.</p>
    </div>
    <div v-else class="grid" style="gap: 10px">
      <div v-for="m in deLaCarrera" :key="m.id_inscripcion_materia" class="materia" :class="estadoDe(m).borde">
        <div>
          <div class="materia-nombre">{{ m.nombre_materia }}</div>
          <div class="text-sm text-muted">{{ m.codigo_materia ? m.codigo_materia + ' · ' : '' }}{{ m.anio_plan }}° año · {{ cursadoTexto(m) }}</div>
          <div v-if="!esObsInterna(m.observaciones)" class="text-sm" style="color: var(--warn); margin-top: 4px">⚠ {{ m.observaciones }}</div>
        </div>
        <span class="pill" :class="estadoDe(m).clase">{{ estadoDe(m).texto }}</span>
      </div>
    </div>
  </div>

  <ModalBase v-if="disponibles !== null" :titulo="'Anotarme — ' + carrera?.nombre_carrera" ancho="560px" @cerrar="disponibles = null">
    <p class="text-sm text-muted" style="margin-top: 0">Secretaría va a verificar si estás en condiciones de cursarla.</p>
    <div v-if="disponibles === 'vacio'" class="empty-state"><div class="empty-state-icon">✓</div><p>Ya estás anotado/a en todas las materias.</p></div>
    <p v-else-if="!disponibles.length" class="text-muted">Cargando...</p>
    <template v-for="(lista, anio) in porAnio" :key="anio">
      <div class="anio">{{ anio }}° año</div>
      <div v-for="m in lista" :key="m.id_materia" class="disponible">
        <div>
          <div class="materia-nombre">{{ m.nombre_materia }}</div>
          <div class="text-sm text-muted">{{ cursadoTexto(m) }}</div>
        </div>
        <button class="btn btn-primary chico" @click="pedido = m">Anotarme</button>
      </div>
    </template>
    <template #pie><div class="modal-footer"><button class="btn btn-secondary" @click="disponibles = null">Cerrar</button></div></template>
  </ModalBase>

  <ModalConfirmar v-if="pedido" titulo="Confirmar inscripción" texto-ok="Sí, anotarme"
    :mensaje="`¿Querés anotarte a ${pedido.nombre_materia}? Secretaría va a verificar si estás en condiciones.`"
    @cerrar="pedido = null" @confirmar="confirmarPedido" />
</template>

<style scoped>
.selector-carrera { display: flex; gap: 8px; flex-wrap: wrap; margin-bottom: 16px; }
.cabecera { display: flex; justify-content: space-between; align-items: center; gap: 12px; flex-wrap: wrap; margin-bottom: 16px; }
.materia {
  display: flex; justify-content: space-between; align-items: center; gap: 12px; padding: 14px 18px;
  border: 1.5px solid var(--border); border-radius: var(--radius); background: var(--surface);
}
.materia.apto { border-color: #b6e2cf; }
.materia.pendiente { border-color: #f5dcb0; }
.materia.no-apto { border-color: #f5c2c2; }
.materia.aprobado { border-color: #a8d8f0; }
.materia-nombre { font-weight: 600; font-size: 14px; }
.anio { font-size: 12px; font-weight: 700; text-transform: uppercase; letter-spacing: .05em; color: var(--text-3); padding: 10px 0 4px; }
.disponible {
  display: flex; justify-content: space-between; align-items: center; gap: 12px; padding: 10px 14px; margin-bottom: 8px;
  border: 1.5px dashed var(--border); border-radius: var(--radius);
}
.chico { padding: 6px 12px; font-size: 13px; }
</style>
