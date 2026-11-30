<script setup>
import { ref, inject } from 'vue'
import FormInscripcion from '../../components/FormInscripcion.vue'
import { alumnoApi, ErrorApi } from '../../api/cliente'
import { fechaAR } from '../../api/formato'

const { alumno, recargar } = inject('alumno')
const a = alumno.value
const datos = ref({
  apellido: a.apellido, nombre: a.nombre, dni: a.dni, correo: a.correo ?? '', telefono: a.telefono ?? '',
  fecha_nacimiento: a.fecha_nacimiento ?? '', domicilio: a.domicilio ?? '', localidad: a.localidad ?? '',
  anio_cohorte: a.anio_cohorte, carreras: a.carreras.map((c) => c.id_carrera),
})
const errores = ref({})
const enviando = ref(false)
const aviso = ref('')

async function enviar() {
  errores.value = {}
  aviso.value = ''
  enviando.value = true
  try {
    await alumnoApi.guardarDatos(datos.value)
    await recargar()
    aviso.value = 'Listo: tus datos se enviaron de nuevo a Secretaría para que los revise.'
    window.scrollTo({ top: 0, behavior: 'smooth' })
  } catch (e) {
    errores.value = e instanceof ErrorApi && e.status === 422 ? e.campos : { general: e.message }
  } finally {
    enviando.value = false
  }
}
</script>

<template>
  <div v-if="aviso" class="alert alert-ok" style="margin-bottom: 12px">{{ aviso }}</div>

  <div v-if="alumno.puede_editar" class="card">
    <p class="text-sm text-muted" style="margin-top: 0">Podés corregir tus datos mientras Secretaría no apruebe la inscripción. Al guardar, vuelve a revisión.</p>
    <FormInscripcion v-model="datos" :errores="errores" :enviando="enviando" dni-fijo texto-boton="Guardar y reenviar a Secretaría" @enviar="enviar" />
  </div>

  <div v-else class="card">
    <p class="text-sm text-muted" style="margin-top: 0">Secretaría ya revisó tu inscripción. Si algún dato está mal, comunicate con Secretaría.</p>
    <dl class="datos">
      <dt>Apellido y nombre</dt><dd>{{ alumno.apellido }}, {{ alumno.nombre }}</dd>
      <dt>DNI</dt><dd>{{ alumno.dni }}</dd>
      <dt>Correo</dt><dd>{{ alumno.correo || '—' }}</dd>
      <dt>Teléfono</dt><dd>{{ alumno.telefono || '—' }}</dd>
      <dt>Fecha de nacimiento</dt><dd>{{ fechaAR(alumno.fecha_nacimiento) || '—' }}</dd>
      <dt>Domicilio</dt><dd>{{ alumno.domicilio || '—' }}{{ alumno.localidad ? ', ' + alumno.localidad : '' }}</dd>
      <dt>Profesorado/s</dt><dd><div v-for="c in alumno.carreras" :key="c.id_carrera">{{ c.nombre_carrera }} ({{ c.anio_actual }}° año)</div></dd>
      <dt>Cohorte</dt><dd>{{ alumno.anio_cohorte || '—' }}</dd>
    </dl>
  </div>
</template>

<style scoped>
.datos { display: grid; grid-template-columns: 180px 1fr; margin: 0; }
.datos dt, .datos dd { padding: 8px 0; border-bottom: 1px solid var(--border); margin: 0; font-size: 14px; }
.datos dt { color: var(--text-3); font-size: 13px; }
@media (max-width: 640px) { .datos { grid-template-columns: 1fr; } .datos dt { border-bottom: none; padding-bottom: 0; } }
</style>
