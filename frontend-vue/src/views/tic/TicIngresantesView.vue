<script setup>
import { ref, computed, onMounted } from 'vue'
import ModalBase from '../../components/ModalBase.vue'
import ModalConfirmar from '../../components/ModalConfirmar.vue'
import { ticApi } from '../../api/cliente'

const estudiantes = ref([])
const cargando = ref(true)
const error = ref('')
const busqueda = ref('')
const filtro = ref('aprobado_secretaria')

const aCargar = ref(null)       // estudiante que se va a marcar como cargado
const observaciones = ref('')
const cuenta = ref(null)        // { estudiante, activar }

async function cargar() {
  cargando.value = true
  error.value = ''
  try {
    estudiantes.value = await ticApi.ingresantes()
  } catch (e) {
    error.value = e.message
  } finally {
    cargando.value = false
  }
}
onMounted(cargar)

const pendientes = computed(() => estudiantes.value.filter((e) => e.estado_general === 'aprobado_secretaria').length)

const filtrados = computed(() => {
  const b = busqueda.value.trim().toLowerCase()
  return estudiantes.value.filter((e) =>
    (!filtro.value || e.estado_general === filtro.value) &&
    (!b || `${e.apellido} ${e.nombre} ${e.dni} ${e.carreras.join(' ')}`.toLowerCase().includes(b)))
})

const fechaHora = (ts) => (ts ? new Date(ts.replace(' ', 'T')).toLocaleString('es-AR', { dateStyle: 'short', timeStyle: 'short' }) : '—')

function abrirCarga(e) {
  aCargar.value = e
  observaciones.value = ''
}

async function confirmarCarga() {
  const e = aCargar.value
  try {
    await ticApi.marcarCargado(e.id_estudiante, observaciones.value)
    aCargar.value = null
    await cargar()
  } catch (err) {
    error.value = err.message
    aCargar.value = null
  }
}

async function confirmarCuenta() {
  const { estudiante, activar } = cuenta.value
  cuenta.value = null
  try {
    const r = await ticApi.cambiarCuenta(estudiante.id_estudiante, activar)
    estudiante.cuenta_activa = r.cuenta_activa
  } catch (e) {
    error.value = e.message
  }
}
</script>

<template>
  <div class="grid grid-2" style="gap: 16px; margin-bottom: 20px">
    <div class="card contador pendientes"><b>{{ pendientes }}</b><span>Pendientes de cargar en plataforma</span></div>
    <div class="card contador aprobados"><b>{{ estudiantes.length - pendientes }}</b><span>Ya cargados</span></div>
  </div>

  <div v-if="error" class="alert alert-error" style="margin-bottom: 12px">{{ error }}</div>

  <div class="card">
    <div class="filter-bar">
      <input v-model="busqueda" type="search" placeholder="Buscar por nombre, DNI o carrera...">
      <select v-model="filtro" style="max-width: 220px">
        <option value="aprobado_secretaria">Pendientes de carga</option>
        <option value="cargado_plataforma">Ya cargados</option>
        <option value="">Todos</option>
      </select>
      <button class="btn btn-secondary" @click="cargar">⟳ Actualizar</button>
    </div>

    <p v-if="cargando" class="text-muted">Cargando...</p>
    <div v-else class="table-wrap">
      <table>
        <thead>
          <tr><th>Estudiante</th><th>DNI</th><th>Profesorado/s</th><th>Materias</th><th>Estado</th><th>Fecha de carga</th><th>Acción</th><th>Cuenta</th></tr>
        </thead>
        <tbody>
          <tr v-for="e in filtrados" :key="e.id_estudiante">
            <td>
              <div class="td-name">{{ e.apellido }}, {{ e.nombre }}</div>
              <div class="td-sub">{{ e.correo || 'Sin correo' }}</div>
            </td>
            <td>{{ e.dni }}</td>
            <td><div v-for="c in e.carreras" :key="c" class="text-sm">{{ c }}</div></td>
            <td>
              <details v-if="e.materias.length" class="text-sm">
                <summary>{{ e.materias.length }} materia{{ e.materias.length > 1 ? 's' : '' }}</summary>
                <div v-for="m in e.materias" :key="m">{{ m }}</div>
              </details>
              <span v-else class="text-sm text-muted">—</span>
            </td>
            <td>
              <span v-if="e.estado_general === 'cargado_plataforma'" class="pill pill-cargado">En plataforma</span>
              <span v-else class="pill pill-pendiente">Pendiente</span>
            </td>
            <td class="text-sm">
              {{ fechaHora(e.fecha_carga) }}
              <div v-if="e.observaciones_tic" class="td-sub">{{ e.observaciones_tic }}</div>
            </td>
            <td>
              <button v-if="e.estado_general === 'aprobado_secretaria'" class="btn btn-ok chico" @click="abrirCarga(e)">✓ Marcar cargado</button>
              <span v-else class="text-sm text-muted">—</span>
            </td>
            <td>
              <span v-if="e.cuenta_activa === null" class="text-sm text-muted">Sin cuenta</span>
              <button v-else-if="e.cuenta_activa" class="btn btn-secondary chico" @click="cuenta = { estudiante: e, activar: false }">Deshabilitar</button>
              <button v-else class="btn btn-warn chico" @click="cuenta = { estudiante: e, activar: true }">Habilitar</button>
            </td>
          </tr>
        </tbody>
      </table>
      <div v-if="!filtrados.length" class="empty-state"><div class="empty-state-icon">💻</div><p>No hay estudiantes con ese criterio.</p></div>
    </div>
  </div>

  <ModalBase v-if="aCargar" :titulo="`Cargado en plataforma — ${aCargar.apellido}, ${aCargar.nombre}`" @cerrar="aCargar = null">
    <div class="field">
      <label class="field-label">Observaciones (opcional)</label>
      <textarea v-model="observaciones" rows="3" style="width: 100%; resize: vertical" placeholder="Ej.: usuario creado en el campus" />
    </div>
    <template #pie>
      <div class="modal-footer">
        <button class="btn btn-secondary" @click="aCargar = null">Cancelar</button>
        <button class="btn btn-ok" @click="confirmarCarga">✓ Confirmar</button>
      </div>
    </template>
  </ModalBase>

  <ModalConfirmar v-if="cuenta" :titulo="cuenta.activar ? 'Habilitar cuenta' : 'Deshabilitar cuenta'"
    :clase-ok="cuenta.activar ? 'btn-ok' : 'btn-bad'" :texto-ok="cuenta.activar ? 'Sí, habilitar' : 'Sí, deshabilitar'"
    :mensaje="cuenta.activar
      ? `${cuenta.estudiante.apellido}, ${cuenta.estudiante.nombre} va a poder volver a ingresar al sistema.`
      : `${cuenta.estudiante.apellido}, ${cuenta.estudiante.nombre} no va a poder ingresar al sistema hasta que se habilite de nuevo.`"
    @cerrar="cuenta = null" @confirmar="confirmarCuenta" />
</template>
