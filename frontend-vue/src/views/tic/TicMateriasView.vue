<script setup>
import { ref, computed, onMounted } from 'vue'
import { ticApi } from '../../api/cliente'

const materias = ref([])
const cargando = ref(true)
const error = ref('')
const busqueda = ref('')
const enCurso = ref(null)

async function cargar() {
  cargando.value = true
  error.value = ''
  try {
    materias.value = await ticApi.materiasPendientes()
  } catch (e) {
    error.value = e.message
  } finally {
    cargando.value = false
  }
}
onMounted(cargar)

const filtradas = computed(() => {
  const b = busqueda.value.trim().toLowerCase()
  return materias.value.filter((m) => !b || `${m.apellido} ${m.nombre} ${m.dni} ${m.nombre_materia}`.toLowerCase().includes(b))
})

async function marcar(m) {
  enCurso.value = m.id_inscripcion_materia
  try {
    await ticApi.materiaCargada(m.id_inscripcion_materia)
    materias.value = materias.value.filter((x) => x !== m)
  } catch (e) {
    error.value = e.message
  } finally {
    enCurso.value = null
  }
}
</script>

<template>
  <p class="text-sm text-muted" style="margin-top: 0">
    Materias que Secretaría habilitó a mano y todavía no están dadas de alta en la plataforma.
  </p>
  <div v-if="error" class="alert alert-error" style="margin-bottom: 12px">{{ error }}</div>
  <div class="card">
    <div class="filter-bar">
      <input v-model="busqueda" type="search" placeholder="Buscar por estudiante, DNI o materia...">
      <button class="btn btn-secondary" @click="cargar">⟳ Actualizar</button>
    </div>
    <p v-if="cargando" class="text-muted">Cargando...</p>
    <div v-else class="table-wrap">
      <table>
        <thead><tr><th>Estudiante</th><th>DNI</th><th>Materia</th><th>Profesorado</th><th>Acción</th></tr></thead>
        <tbody>
          <tr v-for="m in filtradas" :key="m.id_inscripcion_materia">
            <td class="td-name">{{ m.apellido }}, {{ m.nombre }}</td>
            <td>{{ m.dni }}</td>
            <td>{{ m.nombre_materia }}</td>
            <td class="text-sm">{{ m.nombre_carrera }}</td>
            <td><button class="btn btn-ok chico" :disabled="enCurso === m.id_inscripcion_materia" @click="marcar(m)">✓ Cargada</button></td>
          </tr>
        </tbody>
      </table>
      <div v-if="!filtradas.length" class="empty-state"><div class="empty-state-icon">📚</div><p>No hay materias pendientes de carga.</p></div>
    </div>
  </div>
</template>
