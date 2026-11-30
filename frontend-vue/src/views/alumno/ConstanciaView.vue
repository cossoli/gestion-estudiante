<script setup>
// Comprobante de inscripción a una mesa: para imprimir o guardar como PDF
import { ref, onMounted } from 'vue'
import { useRoute } from 'vue-router'
import EncabezadoActa from '../../components/EncabezadoActa.vue'
import { alumnoApi } from '../../api/cliente'
import { fechaLarga, TURNO_LARGO } from '../../api/formato'
import '../../assets/impresion.css'

const route = useRoute()
const c = ref(null)
const error = ref('')
onMounted(async () => {
  try { c.value = await alumnoApi.constancia(route.params.id) } catch (e) { error.value = e.message }
})
const imprimir = () => window.print()
const registrada = (ts) => (ts ? new Date(ts.replace(' ', 'T')).toLocaleString('es-AR', { dateStyle: 'long', timeStyle: 'short' }) : '')
</script>

<template>
  <div v-if="error" class="alert alert-error">{{ error }}</div>
  <p v-else-if="!c" class="text-muted">Cargando comprobante...</p>
  <div v-else class="card constancia">
    <EncabezadoActa titulo="CONSTANCIA DE INSCRIPCIÓN A MESA DE EXAMEN" />
    <h2 class="no-imprimir titulo">Constancia de inscripción a mesa de examen</h2>
    <table class="tabla-acta">
      <tbody>
        <tr><th>Estudiante</th><td>{{ c.apellido }}, {{ c.nombre }}</td></tr>
        <tr><th>DNI</th><td>{{ c.dni }}</td></tr>
        <tr><th>Carrera</th><td>{{ c.nombre_carrera }}</td></tr>
        <tr><th>Materia</th><td>{{ c.nombre_materia }}{{ c.condicion === 'libre' ? ' (examen libre)' : '' }}</td></tr>
        <tr><th>Turno</th><td>{{ TURNO_LARGO[c.turno] }} {{ c.anio }}</td></tr>
        <tr><th>Fecha del examen</th><td>{{ fechaLarga(c.fecha_mesa) }}</td></tr>
        <tr><th>Hora</th><td>{{ c.hora_mesa ? c.hora_mesa + ' h' : 'A confirmar' }}</td></tr>
        <tr><th>Aula</th><td>{{ c.aula || 'A confirmar' }}</td></tr>
        <tr><th>Docente</th><td>{{ c.docente || 'A confirmar' }}</td></tr>
      </tbody>
    </table>
    <p class="aviso">
      Esta constancia certifica tu inscripción (registrada el {{ registrada(c.fecha_inscripcion) }}).
      Secretaría va a verificar tu condición para rendir antes de la fecha del examen.
    </p>
    <button class="btn btn-primary" @click="imprimir">🖨 Imprimir / guardar como PDF</button>
  </div>
</template>

<style scoped>
.constancia { max-width: 720px; margin: 0 auto; }
.titulo { font-size: 20px; text-align: center; text-transform: uppercase; letter-spacing: 1px; margin: 4px 0 20px; }
.tabla-acta th { width: 35%; }
.aviso { margin: 20px 0; padding: 12px 16px; background: #fff8e6; border-left: 4px solid #F5A623; font-size: 13px; }
</style>
