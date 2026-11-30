<script setup>
import { ref, computed, watch } from 'vue'
import SelectorMateria from '../components/SelectorMateria.vue'
import EncabezadoActa from '../components/EncabezadoActa.vue'
import { mesasApi } from '../api/cliente'
import { fechaLarga, TURNO_LARGO, NOTA_EN_LETRAS } from '../api/formato'

const NOTA_APROBACION = 6 // misma regla que la API (InscripcionMesa::NOTA_APROBACION)

const idCarrera = ref('')
const idMateria = ref('')
const mesas = ref([])
const idMesa = ref('')
const mesa = ref(null)
// Filas editables del acta: { id_inscripcion, apellido, nombre, dni, nota, ausente }
const filas = ref([])
const cargando = ref(false)
const guardando = ref(false)
const mensaje = ref(null) // { tipo: 'ok' | 'error', texto }
const hayCambios = ref(false)

watch(idMateria, async (id) => {
  idMesa.value = ''
  mesas.value = id ? await mesasApi.listar({ id_materia: id }).catch(() => []) : []
})

watch(idMesa, async (id) => {
  mesa.value = null
  filas.value = []
  mensaje.value = null
  if (!id) return
  cargando.value = true
  try {
    const [m, inscriptos] = await Promise.all([mesasApi.obtener(id), mesasApi.inscriptos(id)])
    mesa.value = m
    cargarFilas(inscriptos)
  } catch (e) {
    mensaje.value = { tipo: 'error', texto: e.message }
  } finally {
    cargando.value = false
  }
})

function cargarFilas(inscriptos) {
  filas.value = inscriptos.map((i) => ({
    id_inscripcion: i.id_inscripcion,
    apellido: i.apellido,
    nombre: i.nombre,
    dni: i.dni,
    nota: i.nota_obtenida != null ? String(Math.round(i.nota_obtenida)) : '',
    ausente: i.resultado === 'ausente',
  }))
  hayCambios.value = false
}

function cambiarNota(fila) {
  if (fila.nota) fila.ausente = false
  hayCambios.value = true
}
function cambiarAusente(fila) {
  if (fila.ausente) fila.nota = ''
  hayCambios.value = true
}

const resultadoDe = (f) => (f.ausente ? 'ausente' : f.nota ? (Number(f.nota) >= NOTA_APROBACION ? 'aprobado' : 'reprobado') : null)

const resumen = computed(() => {
  const r = { aprobado: 0, reprobado: 0, ausente: 0, sin: 0 }
  filas.value.forEach((f) => r[resultadoDe(f) ?? 'sin']++)
  return r
})

const tribunal = computed(() =>
  [mesa.value?.docente_nombre || 'Sin asignar', mesa.value?.tribunal].filter(Boolean).join(' — '))

const imprimir = () => window.print()

async function guardar() {
  guardando.value = true
  mensaje.value = null
  try {
    const notas = filas.value.map((f) => ({ id_inscripcion: f.id_inscripcion, nota: f.nota || null, ausente: f.ausente }))
    cargarFilas(await mesasApi.guardarNotas(idMesa.value, notas))
    mensaje.value = { tipo: 'ok', texto: 'Notas guardadas.' }
  } catch (e) {
    mensaje.value = { tipo: 'error', texto: e.message }
  } finally {
    guardando.value = false
  }
}
</script>

<template>
  <div class="card no-imprimir">
    <h2 style="margin-top: 0">Actas de exámenes</h2>
    <p class="text-muted">Elegí la mesa, cargá las notas e imprimí o guardá el acta como PDF.
      Se aprueba con {{ NOTA_APROBACION }} o más.</p>
    <div class="grid grid-2" style="gap: 14px">
      <SelectorMateria v-model:carrera="idCarrera" v-model:materia="idMateria" />
    </div>
    <div class="field" style="margin-top: 14px">
      <label class="field-label">Mesa</label>
      <select v-model="idMesa" :disabled="!idMateria || !mesas.length">
        <option value="">{{ !idMateria ? 'Primero elegí la materia' : mesas.length ? 'Elegí la mesa...' : 'Sin mesas cargadas' }}</option>
        <option v-for="m in mesas" :key="m.id_mesa" :value="m.id_mesa">
          {{ TURNO_LARGO[m.turno] }} {{ m.anio }}{{ m.condicion === 'libre' ? ' (libre)' : '' }}{{ m.fecha_mesa ? ' — ' + fechaLarga(m.fecha_mesa) : '' }}
        </option>
      </select>
    </div>
  </div>

  <div v-if="mensaje" class="alert no-imprimir" :class="mensaje.tipo === 'ok' ? 'alert-ok' : 'alert-error'" style="margin-bottom: 12px">
    {{ mensaje.texto }}
  </div>
  <p v-if="cargando" class="text-muted">Cargando acta...</p>

  <div v-if="mesa" class="card">
    <EncabezadoActa :titulo="'ACTA DE EXAMEN' + (mesa.condicion === 'libre' ? ' — LIBRE' : '')" />
    <div class="datos-acta">
      <div><b>Mesa:</b> {{ TURNO_LARGO[mesa.turno] }} {{ mesa.anio }}{{ mesa.condicion === 'libre' ? ' (libre)' : '' }}</div>
      <div><b>Profesorado:</b> {{ mesa.nombre_carrera }}</div>
      <div><b>Espacio curricular:</b> {{ mesa.nombre_materia }}</div>
      <div><b>Fecha:</b> {{ fechaLarga(mesa.fecha_mesa) }}{{ mesa.hora_mesa ? ', ' + mesa.hora_mesa + ' h' : '' }}</div>
      <div style="grid-column: 1 / -1"><b>Tribunal:</b> {{ tribunal }}</div>
    </div>

    <div v-if="!filas.length" class="empty-state"><p>Esta mesa no tiene inscriptos.</p></div>
    <table v-else class="tabla-acta">
      <thead>
        <tr><th class="num">N°</th><th>Estudiante</th><th>DNI</th><th>Calificación (número)</th><th>Calificación (letras)</th><th>Ausente</th></tr>
      </thead>
      <tbody>
        <tr v-for="(f, i) in filas" :key="f.id_inscripcion">
          <td class="num">{{ i + 1 }}</td>
          <td>{{ f.apellido }}, {{ f.nombre }}</td>
          <td>{{ f.dni }}</td>
          <td>
            <select v-model="f.nota" class="nota" @change="cambiarNota(f)">
              <option value="">—</option>
              <option v-for="n in 10" :key="n" :value="String(n)">{{ n }}</option>
            </select>
          </td>
          <td>{{ NOTA_EN_LETRAS[f.nota] }}</td>
          <td style="text-align: center">
            <input v-model="f.ausente" type="checkbox" class="ausente" @change="cambiarAusente(f)">
            <span class="solo-impresion-inline">{{ f.ausente ? 'Ausente' : '' }}</span>
          </td>
        </tr>
      </tbody>
    </table>

    <p style="margin-top: 16px; font-size: 14px">
      De {{ filas.length }} inscriptos resultaron <b>{{ resumen.aprobado }}</b> aprobados,
      <b>{{ resumen.reprobado }}</b> desaprobados y <b>{{ resumen.ausente }}</b> ausentes<template v-if="resumen.sin">
      (<b>{{ resumen.sin }}</b> sin calificar)</template>.
    </p>

    <div class="solo-impresion firmas">
      <div>Presidente del tribunal</div><div>Vocal</div><div>Vocal</div>
    </div>

    <div class="no-imprimir" style="margin-top: 16px; display: flex; gap: 10px; align-items: center">
      <button class="btn btn-primary" :disabled="guardando || !filas.length" @click="guardar">
        {{ guardando ? 'Guardando...' : 'Guardar notas' }}
      </button>
      <button class="btn btn-secondary" @click="imprimir">🖶 Imprimir / PDF</button>
      <span v-if="hayCambios" class="text-sm" style="color: var(--warn)">Hay cambios sin guardar</span>
    </div>
  </div>
</template>

<style scoped>
.nota { width: 80px; padding: 4px 6px; font-size: 13px; }
.ausente { width: 18px; height: 18px; min-width: 0; padding: 0; appearance: auto; accent-color: #4caf1a; }
.solo-impresion-inline { display: none; }
@media print {
  .ausente { display: none; }
  .solo-impresion-inline { display: inline; }
}
</style>
