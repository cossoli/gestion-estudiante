<script setup>
import { ref, reactive, onMounted, watch } from 'vue'
import ModalBase from './ModalBase.vue'
import { mesasApi, catalogoApi, ErrorApi } from '../api/cliente'
import { TURNOS } from '../api/formato'

// mesa: null para crear, o la mesa a editar
const props = defineProps({ mesa: { type: Object, default: null } })
const emit = defineEmits(['cerrar', 'guardada'])

const form = reactive({
  id_carrera: props.mesa?.id_carrera ?? '',
  id_materia: props.mesa?.id_materia ?? '',
  turno: props.mesa?.turno ?? '',
  anio: props.mesa?.anio ?? new Date().getFullYear(),
  fecha_mesa: props.mesa?.fecha_mesa ?? '',
  hora_mesa: props.mesa?.hora_mesa ?? '',
  tribunal: props.mesa?.tribunal ?? '',
  condicion: props.mesa?.condicion ?? 'regular',
  aula: props.mesa?.aula ?? '',
  id_docente: props.mesa?.id_docente ?? '',
  activa: props.mesa?.activa ?? true,
})

const carreras = ref([])
const materias = ref([])
const docentes = ref([])
const errores = ref({})
const mensaje = ref('')
const guardando = ref(false)

onMounted(async () => {
  try {
    ;[carreras.value, docentes.value] = await Promise.all([catalogoApi.carreras(), catalogoApi.docentes()])
    if (form.id_carrera) materias.value = await catalogoApi.materias(form.id_carrera)
  } catch (e) {
    mensaje.value = e.message
  }
})

watch(() => form.id_carrera, async (id, anterior) => {
  if (anterior !== undefined && anterior !== '' && id !== anterior) form.id_materia = ''
  materias.value = id ? await catalogoApi.materias(id).catch(() => []) : []
})

async function guardar() {
  errores.value = {}
  mensaje.value = ''
  guardando.value = true
  const datos = { ...form, id_docente: form.id_docente || null }
  delete datos.id_carrera
  try {
    const mesa = props.mesa
      ? await mesasApi.editar(props.mesa.id_mesa, datos)
      : await mesasApi.crear(datos)
    emit('guardada', mesa)
  } catch (e) {
    if (e instanceof ErrorApi && e.status === 422) errores.value = e.campos
    mensaje.value = e.message
  } finally {
    guardando.value = false
  }
}
</script>

<template>
  <ModalBase :titulo="mesa ? 'Editar mesa de examen' : 'Nueva mesa de examen'" @cerrar="emit('cerrar')">
    <form class="grid" style="gap: 14px" @submit.prevent="guardar">
      <div class="field">
        <label class="field-label">Carrera</label>
        <select v-model="form.id_carrera">
          <option value="">Elegí la carrera...</option>
          <option v-for="c in carreras" :key="c.id_carrera" :value="c.id_carrera">{{ c.nombre_carrera }}</option>
        </select>
      </div>
      <div class="field">
        <label class="field-label">Materia *</label>
        <select v-model="form.id_materia" :disabled="!form.id_carrera">
          <option value="">Elegí la materia...</option>
          <option v-for="m in materias" :key="m.id_materia" :value="m.id_materia">
            {{ m.anio_plan }}° — {{ m.nombre_materia }} {{ m.codigo_materia ? '(' + m.codigo_materia + ')' : '' }}
          </option>
        </select>
        <small v-if="errores.id_materia" class="error-campo">{{ errores.id_materia }}</small>
      </div>
      <div class="grid grid-2" style="gap: 14px">
        <div class="field">
          <label class="field-label">Turno *</label>
          <select v-model="form.turno">
            <option value="">Elegí...</option>
            <option v-for="t in TURNOS" :key="t.valor" :value="t.valor">{{ t.texto }}</option>
          </select>
          <small v-if="errores.turno" class="error-campo">{{ errores.turno }}</small>
        </div>
        <div class="field">
          <label class="field-label">Año *</label>
          <input v-model.number="form.anio" type="number" min="2000" max="2100">
          <small v-if="errores.anio" class="error-campo">{{ errores.anio }}</small>
        </div>
      </div>
      <div class="grid grid-2" style="gap: 14px">
        <div class="field">
          <label class="field-label">Fecha del examen</label>
          <input v-model="form.fecha_mesa" type="date">
          <small v-if="errores.fecha_mesa" class="error-campo">{{ errores.fecha_mesa }}</small>
        </div>
        <div class="field">
          <label class="field-label">Hora del examen</label>
          <input v-model="form.hora_mesa" type="time">
          <small v-if="errores.hora_mesa" class="error-campo">{{ errores.hora_mesa }}</small>
        </div>
      </div>
      <div class="field">
        <label class="field-label">Tribunal (además del docente titular)</label>
        <input v-model="form.tribunal" type="text" placeholder="Ej.: Prof. Pérez, Prof. Gómez">
      </div>
      <div class="field">
        <label class="field-label">Condición del examen</label>
        <select v-model="form.condicion">
          <option value="regular">Regular</option>
          <option value="libre">Libre</option>
        </select>
      </div>
      <div class="grid grid-2" style="gap: 14px">
        <div class="field">
          <label class="field-label">Aula / Sala</label>
          <input v-model="form.aula" type="text">
        </div>
        <div class="field">
          <label class="field-label">Docente titular</label>
          <select v-model="form.id_docente">
            <option value="">Sin asignar</option>
            <option v-for="d in docentes" :key="d.id_docente" :value="d.id_docente">{{ d.nombre_completo }}</option>
          </select>
        </div>
      </div>
      <label class="check">
        <input v-model="form.activa" type="checkbox"> Inscripción abierta (mesa activa)
      </label>
      <button type="submit" hidden />
    </form>

    <template #pie>
      <div v-if="mensaje" class="alert alert-error" style="margin: 0 0 12px">{{ mensaje }}</div>
      <div class="modal-footer">
        <button class="btn btn-secondary" @click="emit('cerrar')">Cancelar</button>
        <button class="btn btn-primary" :disabled="guardando" @click="guardar">
          {{ guardando ? 'Guardando...' : (mesa ? 'Guardar cambios' : 'Crear mesa') }}
        </button>
      </div>
    </template>
  </ModalBase>
</template>

<style scoped>
.error-campo { color: var(--bad, #c0392b); font-size: 12px; margin-top: 4px; display: block; }
.check { display: flex; align-items: center; gap: 8px; font-size: 14px; cursor: pointer; }
.check input { width: 18px; height: 18px; min-width: 0; flex: none; padding: 0; appearance: auto; accent-color: #4caf1a; }
</style>
