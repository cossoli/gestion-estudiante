<script setup>
// Marco del panel del alumno: saludo, estado de la inscripción y pestañas (rutas hijas).
// Los datos del alumno se cargan acá una vez y las pestañas los reciben con inject('alumno').
import { ref, computed, provide, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import Pestanas from '../../components/Pestanas.vue'
import { alumnoApi } from '../../api/cliente'
import { ESTADO_PARA_ALUMNO } from '../../api/formato'

const route = useRoute()
const router = useRouter()
const alumno = ref(null)
const error = ref('')
const mesasSinAnotar = ref(0)

async function recargar() {
  try {
    alumno.value = await alumnoApi.yo()
  } catch (e) {
    error.value = e.message
  }
}
recargar()
provide('alumno', { alumno, recargar, mesasSinAnotar })

const aprobado = computed(() => ['aprobado_secretaria', 'cargado_plataforma'].includes(alumno.value?.estado_general))
const estado = computed(() => ESTADO_PARA_ALUMNO[alumno.value?.estado_general])

const pestanas = computed(() => aprobado.value
  ? [
      { a: 'alumno-materias', texto: '📚 Mis materias' },
      { a: 'alumno-finales', texto: '📝 Exámenes finales', aviso: mesasSinAnotar.value || null },
      { a: 'alumno-historial', texto: '📋 Historial' },
      { a: 'alumno-datos', texto: '👤 Mis datos' },
    ]
  : [{ a: 'alumno-datos', texto: '👤 Mis datos' }])

// Hasta que Secretaría lo aprueba, solo tiene "Mis datos"
watch([alumno, () => route.name], () => {
  if (alumno.value && !aprobado.value && route.name !== 'alumno-datos') router.replace({ name: 'alumno-datos' })
}, { immediate: true })
</script>

<template>
  <div v-if="error" class="alert alert-error">{{ error }}</div>
  <p v-else-if="!alumno" class="text-muted">Cargando tu panel...</p>
  <template v-else>
    <div class="page-hero no-imprimir">
      <h1>Hola, {{ alumno.nombre.split(' ')[0] }}</h1>
      <p>{{ alumno.carreras.map((c) => c.nombre_carrera).join(' · ') }}</p>
    </div>

    <div class="card no-imprimir" style="margin-bottom: 20px">
      <div class="alert" :class="'alert-' + (estado?.tipo || 'info')">{{ estado?.texto || alumno.estado_general }}</div>
      <div v-if="alumno.observaciones && !aprobado" class="alert alert-warn" style="margin-top: 10px">
        <div><strong>Observaciones de Secretaría:</strong><br>{{ alumno.observaciones }}</div>
      </div>
    </div>

    <Pestanas :pestanas="pestanas" />
    <RouterView />
  </template>
</template>
