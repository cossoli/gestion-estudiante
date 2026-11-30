<script setup>
// Elegir carrera y materia (v-model:carrera y v-model:materia)
import { ref, onMounted, watch } from 'vue'
import { catalogoApi } from '../api/cliente'

const carrera = defineModel('carrera', { default: '' })
const materia = defineModel('materia', { default: '' })
const emit = defineEmits(['materia-elegida'])

const carreras = ref([])
const materias = ref([])

onMounted(async () => {
  carreras.value = await catalogoApi.carreras().catch(() => [])
})

watch(carrera, async (id) => {
  materia.value = ''
  materias.value = id ? await catalogoApi.materias(id).catch(() => []) : []
})

watch(materia, (id) => {
  const m = materias.value.find((x) => x.id_materia === id)
  emit('materia-elegida', m || null)
})
</script>

<template>
  <div class="field">
    <label class="field-label">Profesorado</label>
    <select v-model="carrera">
      <option value="">Elegí el profesorado...</option>
      <option v-for="c in carreras" :key="c.id_carrera" :value="c.id_carrera">{{ c.nombre_carrera }}</option>
    </select>
  </div>
  <div class="field">
    <label class="field-label">Materia</label>
    <select v-model="materia" :disabled="!carrera">
      <option value="">{{ carrera ? 'Elegí la materia...' : 'Primero elegí el profesorado' }}</option>
      <option v-for="m in materias" :key="m.id_materia" :value="m.id_materia">
        {{ m.anio_plan }}° — {{ m.nombre_materia }} {{ m.codigo_materia ? '(' + m.codigo_materia + ')' : '' }}
      </option>
    </select>
  </div>
</template>
