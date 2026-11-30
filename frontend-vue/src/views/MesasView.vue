<script setup>
import { ref, computed, onMounted } from 'vue'
import MesaCard from '../components/MesaCard.vue'
import MesaFormModal from '../components/MesaFormModal.vue'
import InscriptosModal from '../components/InscriptosModal.vue'
import { mesasApi } from '../api/cliente'
import { TURNOS, textoTurno } from '../api/formato'

const mesas = ref([])
const cargando = ref(true)
const error = ref('')
const aviso = ref('')

const filtros = ref({ turno: '', carrera: '', anio: '', estado: '', soloConInscriptos: false, texto: '' })

// Modales: mesa en edición (null = nueva) y mesa cuyos inscriptos se ven
const mostrarForm = ref(false)
const mesaEnEdicion = ref(null)
const mesaInscriptos = ref(null)

async function cargar() {
  cargando.value = true
  error.value = ''
  try {
    mesas.value = await mesasApi.listar()
  } catch (e) {
    error.value = e.message
  } finally {
    cargando.value = false
  }
}
onMounted(cargar)

const carreras = computed(() => [...new Set(mesas.value.map((m) => m.nombre_carrera))].sort())
const anios = computed(() => [...new Set(mesas.value.map((m) => m.anio))].sort((a, b) => b - a))

const mesasFiltradas = computed(() => {
  const f = filtros.value
  const texto = f.texto.trim().toLowerCase()
  return mesas.value.filter((m) =>
    (!f.turno || m.turno === f.turno) &&
    (!f.carrera || m.nombre_carrera === f.carrera) &&
    (!f.anio || m.anio === f.anio) &&
    (f.estado === '' || m.activa === (f.estado === '1')) &&
    (!f.soloConInscriptos || m.total_inscriptos > 0) &&
    (!texto || m.nombre_materia.toLowerCase().includes(texto)))
})

function nuevaMesa() {
  mesaEnEdicion.value = null
  mostrarForm.value = true
}
function editarMesa(mesa) {
  mesaEnEdicion.value = mesa
  mostrarForm.value = true
}
function mesaGuardada(mesa) {
  const i = mesas.value.findIndex((m) => m.id_mesa === mesa.id_mesa)
  if (i >= 0) mesas.value[i] = mesa
  else mesas.value.unshift(mesa)
  mostrarForm.value = false
  avisar(i >= 0 ? 'Mesa actualizada.' : 'Mesa creada.')
}

async function alternar(mesa) {
  try {
    const actualizada = await mesasApi.cambiarActiva(mesa.id_mesa, !mesa.activa)
    Object.assign(mesa, actualizada)
  } catch (e) {
    error.value = e.message
  }
}

async function eliminar(mesa) {
  if (!confirm(`¿Eliminar la mesa de ${mesa.nombre_materia} (${textoTurno(mesa.turno)} ${mesa.anio})?`)) return
  try {
    await mesasApi.eliminar(mesa.id_mesa)
    mesas.value = mesas.value.filter((m) => m.id_mesa !== mesa.id_mesa)
    avisar('Mesa eliminada.')
  } catch (e) {
    error.value = e.message
  }
}

let timer
function avisar(texto) {
  aviso.value = texto
  clearTimeout(timer)
  timer = setTimeout(() => (aviso.value = ''), 3000)
}
</script>

<template>
  <div class="page-hero hero">
    <div>
      <h1>Mesas de examen</h1>
      <p>Creá y gestioná las mesas de examen final.</p>
    </div>
    <button class="btn btn-primary" @click="nuevaMesa">+ Nueva mesa</button>
  </div>

  <div class="card" style="padding: 16px 20px">
    <div class="filter-bar">
      <input v-model="filtros.texto" type="search" placeholder="Buscar materia..." style="max-width: 200px">
      <select v-model="filtros.turno" style="max-width: 190px">
        <option value="">Todos los turnos</option>
        <option v-for="t in TURNOS" :key="t.valor" :value="t.valor">{{ t.texto }}</option>
      </select>
      <select v-model="filtros.anio" style="max-width: 120px">
        <option value="">Todos los años</option>
        <option v-for="a in anios" :key="a" :value="a">{{ a }}</option>
      </select>
      <select v-model="filtros.carrera" style="max-width: 220px">
        <option value="">Todas las carreras</option>
        <option v-for="c in carreras" :key="c" :value="c">{{ c }}</option>
      </select>
      <select v-model="filtros.estado" style="max-width: 140px">
        <option value="">Todas</option>
        <option value="1">Activas</option>
        <option value="0">Cerradas</option>
      </select>
      <label class="check">
        <input v-model="filtros.soloConInscriptos" type="checkbox"> Solo con inscriptos
      </label>
      <button class="btn btn-secondary" @click="cargar">⟳ Actualizar</button>
    </div>
  </div>

  <div v-if="aviso" class="alert alert-ok" style="margin-bottom: 12px">{{ aviso }}</div>
  <div v-if="error" class="alert alert-error" style="margin-bottom: 12px">{{ error }}</div>

  <p v-if="cargando" class="text-muted">Cargando mesas...</p>
  <template v-else>
    <p class="text-sm text-muted" style="margin: 0 0 8px">{{ mesasFiltradas.length }} de {{ mesas.length }} mesas</p>
    <div v-if="mesasFiltradas.length" class="mesa-grid">
      <MesaCard v-for="m in mesasFiltradas" :key="m.id_mesa" :mesa="m"
        @inscriptos="mesaInscriptos = $event" @editar="editarMesa" @alternar="alternar" @eliminar="eliminar" />
    </div>
    <div v-else class="empty-state card">
      <div class="empty-state-icon">📝</div>
      <p>No hay mesas con ese criterio.</p>
    </div>
  </template>

  <MesaFormModal v-if="mostrarForm" :mesa="mesaEnEdicion" @cerrar="mostrarForm = false" @guardada="mesaGuardada" />
  <InscriptosModal v-if="mesaInscriptos" :mesa="mesaInscriptos" @cerrar="mesaInscriptos = null; cargar()" />
</template>

<style scoped>
.hero { display: flex; align-items: flex-start; justify-content: space-between; flex-wrap: wrap; gap: 12px; }
.mesa-grid { display: grid; gap: 12px; }
.check { display: flex; align-items: center; gap: 6px; white-space: nowrap; cursor: pointer; }
.check input { width: 20px; height: 20px; min-width: 0; flex: none; padding: 0; appearance: auto; accent-color: #4caf1a; }
</style>
