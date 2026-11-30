<script setup>
import { ref, inject, onMounted } from 'vue'
import { useRouter } from 'vue-router'
import ModalConfirmar from '../../components/ModalConfirmar.vue'
import { alumnoApi } from '../../api/cliente'
import { fechaAR, textoTurno } from '../../api/formato'

const router = useRouter()
const { mesasSinAnotar } = inject('alumno')
const mesas = ref([])
const cargando = ref(true)
const error = ref('')
const aAnotar = ref(null)

async function cargar() {
  cargando.value = true
  try {
    mesas.value = await alumnoApi.mesas()
    mesasSinAnotar.value = mesas.value.filter((m) => m.activa && !m.inscripto).length
  } catch (e) {
    error.value = e.message
  } finally {
    cargando.value = false
  }
}
onMounted(cargar)

const comprobante = (m) => window.open(router.resolve({ name: 'alumno-constancia', params: { id: m.id_mesa } }).href, '_blank')

async function anotarme() {
  const m = aAnotar.value
  aAnotar.value = null
  const ventana = window.open('', '_blank') // se abre ya, para que el navegador no la bloquee
  try {
    await alumnoApi.inscribirMesa(m.id_mesa)
    ventana.location = router.resolve({ name: 'alumno-constancia', params: { id: m.id_mesa } }).href
    await cargar()
  } catch (e) {
    ventana?.close()
    error.value = e.message
  }
}
</script>

<template>
  <div v-if="error" class="alert alert-error" style="margin-bottom: 12px">{{ error }}</div>
  <div class="card">
    <h3 class="card-title" style="margin-top: 0">Mesas abiertas y mis inscripciones</h3>
    <p class="text-sm text-muted">
      Solo podés rendir las materias con la cursada aprobada, salvo en las mesas de examen libre. Secretaría verifica tu condición.
      Después de anotarte se abre el comprobante: guardalo o imprimilo.
    </p>
    <p v-if="cargando" class="text-muted">Cargando...</p>
    <div v-else-if="!mesas.length" class="empty-state"><div class="empty-state-icon">📝</div><p>No hay mesas abiertas para tus materias.</p></div>
    <div v-else class="grid" style="gap: 10px">
      <div v-for="m in mesas" :key="m.id_mesa" class="mesa">
        <div>
          <div class="mesa-materia">
            {{ m.nombre_materia }}
            <span v-if="m.condicion === 'libre'" class="pill pill-cargado" style="margin-left: 6px">Examen libre</span>
          </div>
          <div class="text-sm text-muted">
            {{ m.nombre_carrera }} · {{ textoTurno(m.turno) }} {{ m.anio }}
            <template v-if="m.fecha_mesa"> · {{ fechaAR(m.fecha_mesa) }}</template>
            <template v-if="m.hora_mesa"> · {{ m.hora_mesa }} h</template>
            <template v-if="m.aula"> · 📍 {{ m.aula }}</template>
          </div>
          <div v-if="m.docente" class="text-sm text-muted">👤 {{ m.docente }}</div>
        </div>
        <div v-if="m.inscripto" class="acciones">
          <span class="pill pill-aprobado">✓ Inscripto/a</span>
          <span v-if="!m.activa" class="text-sm text-muted">Inscripción cerrada</span>
          <button class="btn btn-secondary chico" @click="comprobante(m)">📄 Comprobante</button>
        </div>
        <button v-else class="btn btn-primary chico" @click="aAnotar = m">Anotarme</button>
      </div>
    </div>
  </div>

  <ModalConfirmar v-if="aAnotar" titulo="Inscribirme al examen" texto-ok="Sí, anotarme"
    :mensaje="`¿Confirmás tu inscripción al final de ${aAnotar.nombre_materia}? Secretaría va a verificar tu condición.`"
    @cerrar="aAnotar = null" @confirmar="anotarme" />
</template>

<style scoped>
.mesa {
  display: flex; justify-content: space-between; align-items: flex-start; gap: 12px; flex-wrap: wrap;
  padding: 14px 18px; border: 1.5px solid var(--border); border-radius: var(--radius); background: var(--surface);
}
.mesa-materia { font-weight: 700; font-size: 14px; }
.acciones { display: flex; flex-direction: column; align-items: flex-end; gap: 6px; }
.chico { padding: 6px 14px; font-size: 13px; }
</style>
