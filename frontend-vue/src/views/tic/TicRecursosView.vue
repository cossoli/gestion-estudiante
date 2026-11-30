<script setup>
import { ref, onMounted } from 'vue'
import ModalConfirmar from '../../components/ModalConfirmar.vue'
import { ticApi, ErrorApi } from '../../api/cliente'
import { fechaAR } from '../../api/formato'

const ESTADOS = { disponible: 'Disponible', en_reparacion: 'En reparación', baja: 'De baja' }
const CLASE = { disponible: 'pill-aprobado', en_reparacion: 'pill-observado', baja: 'pill-rechazado' }

const recursos = ref([])
const reservas = ref([])
const error = ref('')
const nuevo = ref({ nombre: '', cantidad: 1, estado: 'disponible' })
const errores = ref({})
const aCancelar = ref(null)

async function cargar() {
  error.value = ''
  try {
    ;[recursos.value, reservas.value] = await Promise.all([ticApi.recursos(), ticApi.reservas()])
  } catch (e) {
    error.value = e.message
  }
}
onMounted(cargar)

async function crear() {
  errores.value = {}
  try {
    recursos.value.push(await ticApi.crearRecurso(nuevo.value))
    recursos.value.sort((a, b) => a.nombre.localeCompare(b.nombre))
    nuevo.value = { nombre: '', cantidad: 1, estado: 'disponible' }
  } catch (e) {
    if (e instanceof ErrorApi && e.status === 422) errores.value = e.campos
    else error.value = e.message
  }
}

async function cambiarEstado(r, estado) {
  const anterior = r.estado
  r.estado = estado
  try {
    await ticApi.estadoRecurso(r.id_recurso, estado)
  } catch (e) {
    r.estado = anterior
    error.value = e.message
  }
}

async function cancelar() {
  const r = aCancelar.value
  aCancelar.value = null
  try {
    await ticApi.cancelarReserva(r.id_reserva)
    reservas.value = reservas.value.filter((x) => x !== r)
  } catch (e) {
    error.value = e.message
  }
}

const hora = (h) => (h || '').slice(0, 5)
</script>

<template>
  <div v-if="error" class="alert alert-error" style="margin-bottom: 12px">{{ error }}</div>

  <div class="card">
    <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 8px; margin-bottom: 12px">
      <h3 class="card-title" style="margin: 0">Catálogo de recursos</h3>
      <button class="btn btn-secondary" @click="cargar">⟳ Actualizar</button>
    </div>
    <form class="filter-bar" @submit.prevent="crear">
      <input v-model="nuevo.nombre" placeholder="Nombre del recurso (ej.: Proyector Epson)">
      <input v-model.number="nuevo.cantidad" type="number" min="1" style="max-width: 100px" title="Cantidad">
      <select v-model="nuevo.estado" style="max-width: 170px">
        <option v-for="(t, v) in ESTADOS" :key="v" :value="v">{{ t }}</option>
      </select>
      <button class="btn btn-primary" type="submit">+ Agregar</button>
    </form>
    <p v-if="errores.nombre || errores.cantidad" class="text-sm" style="color: var(--bad, #c0392b)">{{ errores.nombre || errores.cantidad }}</p>
    <div class="table-wrap">
      <table>
        <thead><tr><th>Nombre</th><th>Cantidad</th><th>Estado</th><th>Cambiar a</th></tr></thead>
        <tbody>
          <tr v-for="r in recursos" :key="r.id_recurso">
            <td class="td-name">{{ r.nombre }}</td>
            <td>{{ r.cantidad }}</td>
            <td><span class="pill" :class="CLASE[r.estado]">{{ ESTADOS[r.estado] }}</span></td>
            <td>
              <select :value="r.estado" style="max-width: 170px" @change="cambiarEstado(r, $event.target.value)">
                <option v-for="(t, v) in ESTADOS" :key="v" :value="v">{{ t }}</option>
              </select>
            </td>
          </tr>
        </tbody>
      </table>
      <div v-if="!recursos.length" class="empty-state"><p>No hay recursos cargados.</p></div>
    </div>
  </div>

  <div class="card" style="margin-top: 20px">
    <h3 class="card-title" style="margin-top: 0">Reservas de docentes</h3>
    <div class="table-wrap">
      <table>
        <thead><tr><th>Fecha</th><th>Horario</th><th>Recurso</th><th>Materia</th><th>Aula</th><th>Docente</th><th></th></tr></thead>
        <tbody>
          <tr v-for="r in reservas" :key="r.id_reserva">
            <td>{{ fechaAR(r.fecha) }}</td>
            <td>{{ hora(r.hora_inicio) }} a {{ hora(r.hora_fin) }}</td>
            <td>{{ r.recurso }}</td>
            <td class="text-sm">{{ r.materia }}</td>
            <td>{{ r.aula || '—' }}</td>
            <td>{{ r.docente || '—' }}</td>
            <td><button class="btn btn-bad chico" @click="aCancelar = r">Cancelar</button></td>
          </tr>
        </tbody>
      </table>
      <div v-if="!reservas.length" class="empty-state"><p>No hay reservas activas.</p></div>
    </div>
  </div>

  <ModalConfirmar v-if="aCancelar" titulo="Cancelar reserva" clase-ok="btn-bad" texto-ok="Sí, cancelar"
    :mensaje="`¿Cancelar la reserva de ${aCancelar.recurso} del ${fechaAR(aCancelar.fecha)} (${aCancelar.docente || 'docente'})?`"
    @cerrar="aCancelar = null" @confirmar="cancelar" />
</template>
