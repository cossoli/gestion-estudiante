<script setup>
// Datos de la inscripción del ingresante: lo usan la inscripción pública y "Mis datos" del alumno.
import { ref, computed, onMounted } from 'vue'
import { publicoApi } from '../api/cliente'

const datos = defineModel({ type: Object, required: true })
defineProps({
  errores: { type: Object, default: () => ({}) },
  dniFijo: Boolean,      // en "Mis datos" el DNI no se cambia (es el usuario)
  enviando: Boolean,
  textoBoton: { type: String, default: 'Enviar inscripción' },
})
const emit = defineEmits(['enviar'])

const carreras = ref([])
const errorCarreras = ref('')
onMounted(async () => {
  try { carreras.value = await publicoApi.carreras() } catch (e) { errorCarreras.value = e.message }
})

function alternar(id) {
  const lista = datos.value.carreras
  const i = lista.indexOf(id)
  if (i >= 0) lista.splice(i, 1)
  else lista.push(id)
}
// Una carrera con cupo cerrado se muestra si el alumno ya la tenía elegida
// Solo se muestran las carreras con inscripción abierta (Primaria ya no abre cohorte),
// salvo la que el alumno ya tenía elegida, que la conserva.
const abierta = (c) => c.activa && c.inscripcion_abierta !== false
const elegible = (c) => abierta(c) || datos.value.carreras.includes(c.id_carrera)
const carrerasVisibles = computed(() => carreras.value.filter(elegible))
</script>

<template>
  <form class="grid grid-2 form-inscripcion" style="gap: 16px" novalidate @submit.prevent="emit('enviar')">
    <div class="field">
      <label class="field-label">Apellido *</label>
      <input v-model="datos.apellido" autocomplete="family-name" placeholder="Ej.: García">
      <small class="err">{{ errores.apellido }}</small>
    </div>
    <div class="field">
      <label class="field-label">Nombre/s *</label>
      <input v-model="datos.nombre" autocomplete="given-name" placeholder="Ej.: María Florencia">
      <small class="err">{{ errores.nombre }}</small>
    </div>
    <div class="field">
      <label class="field-label">DNI *</label>
      <input v-model="datos.dni" inputmode="numeric" maxlength="8" placeholder="Sin puntos, ej.: 35123456" :readonly="dniFijo">
      <small v-if="errores.dni" class="err">{{ errores.dni }}</small>
      <small v-else class="text-sm text-muted">{{ dniFijo ? 'Es tu usuario: no se puede cambiar.' : 'Solo números. Va a ser tu usuario.' }}</small>
    </div>
    <div class="field">
      <label class="field-label">Correo electrónico *</label>
      <input v-model="datos.correo" type="email" autocomplete="email" placeholder="tu@correo.com">
      <small class="err">{{ errores.correo }}</small>
    </div>
    <div class="field">
      <label class="field-label">Teléfono / celular *</label>
      <input v-model="datos.telefono" inputmode="tel" placeholder="Ej.: 2984123456">
      <small class="err">{{ errores.telefono }}</small>
    </div>
    <div class="field">
      <label class="field-label">Fecha de nacimiento *</label>
      <input v-model="datos.fecha_nacimiento" type="date">
      <small class="err">{{ errores.fecha_nacimiento }}</small>
    </div>
    <div class="field">
      <label class="field-label">Localidad *</label>
      <input v-model="datos.localidad" placeholder="Ej.: Río Colorado">
      <small class="err">{{ errores.localidad }}</small>
    </div>
    <div class="field">
      <label class="field-label">Domicilio *</label>
      <input v-model="datos.domicilio" placeholder="Calle, número, barrio">
      <small class="err">{{ errores.domicilio }}</small>
    </div>

    <div class="field col-full">
      <label class="field-label">Profesorado/s al que te inscribís *</label>
      <div v-if="errorCarreras" class="alert alert-error">{{ errorCarreras }}</div>
      <div class="grid" style="gap: 10px; margin-top: 6px">
        <label v-for="c in carrerasVisibles" :key="c.id_carrera" class="carrera-check"
          :class="{ elegida: datos.carreras.includes(c.id_carrera), cerrada: !elegible(c) }">
          <input type="checkbox" :checked="datos.carreras.includes(c.id_carrera)" :disabled="!elegible(c)" @change="alternar(c.id_carrera)">
          <span>{{ c.nombre_carrera }}</span>
        </label>
      </div>
      <small v-if="errores.carreras" class="err">{{ errores.carreras }}</small>
      <small v-else class="text-sm text-muted">Podés elegir más de uno: quedás como ingresante de 1° año en cada uno.</small>
    </div>

    <div class="field">
      <label class="field-label">Año de ingreso (cohorte) *</label>
      <input v-model.number="datos.anio_cohorte" type="number" min="2000" max="2099" inputmode="numeric">
      <small class="err">{{ errores.anio_cohorte }}</small>
    </div>

    <div class="col-full">
      <div v-if="errores.general" class="alert alert-error" style="margin-bottom: 12px">{{ errores.general }}</div>
      <div v-else-if="Object.keys(errores).length" class="alert alert-warn" style="margin-bottom: 12px">Revisá los campos marcados.</div>
      <button class="btn btn-primary" type="submit" :disabled="enviando">{{ enviando ? 'Enviando...' : textoBoton }}</button>
      <slot name="acciones" />
    </div>
  </form>
</template>

<style scoped>
.err { color: var(--bad, #c0392b); }
.col-full { grid-column: 1 / -1; }
.carrera-check {
  display: flex; align-items: center; gap: 10px; cursor: pointer; padding: 12px 14px;
  border: 1.5px solid var(--border); border-radius: var(--radius-sm); transition: border-color .15s, background .15s;
}
.carrera-check:hover { border-color: var(--primary); }
.carrera-check.elegida { border-color: var(--primary); background: var(--primary-light); }
.carrera-check.cerrada { opacity: 0.55; cursor: not-allowed; }
.carrera-check input { width: auto; appearance: auto; min-width: 0; }
.cupo { margin-left: auto; font-size: 12px; color: var(--bad, #c0392b); font-weight: 600; }
@media (max-width: 640px) { .form-inscripcion { grid-template-columns: 1fr; } }
</style>
