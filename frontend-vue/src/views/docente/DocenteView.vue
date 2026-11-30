<script setup>
import { ref, computed, onMounted } from 'vue'
import { RouterLink } from 'vue-router'
import ModalBase from '../../components/ModalBase.vue'
import ModalConfirmar from '../../components/ModalConfirmar.vue'
import SelectorMateria from '../../components/SelectorMateria.vue'
import { docenteApi, ErrorApi } from '../../api/cliente'
import { fechaAR } from '../../api/formato'

const yo = ref(null)
const error = ref('')
const aviso = ref('')

onMounted(async () => {
  try {
    yo.value = await docenteApi.yo()
    await Promise.all([cargarRecursos(), cargarReservas()])
  } catch (e) {
    error.value = e.message
  }
})

const materiasPorCarrera = computed(() => {
  const g = {}
  for (const m of yo.value?.materias ?? []) (g[m.nombre_carrera] ??= []).push(m)
  return g
})
const regimen = (m) => (m.formato === 'anual' ? 'Anual' : (m.cuatrimestre ?? '?') + '° cuatr.')

function avisar(texto) {
  aviso.value = texto
  setTimeout(() => (aviso.value = ''), 3000)
}

// ── Materias ──
const agregando = ref(false)
const nuevaCarrera = ref('')
const nuevaMateria = ref('')
const quitando = ref(null)

async function agregarMateria() {
  try {
    yo.value = await docenteApi.agregarMateria(nuevaMateria.value)
    agregando.value = false
    nuevaCarrera.value = ''
    avisar('Materia agregada.')
  } catch (e) {
    error.value = e.message
  }
}
async function quitarMateria() {
  const m = quitando.value
  quitando.value = null
  try {
    yo.value = await docenteApi.quitarMateria(m.id_materia)
    avisar('Materia quitada.')
  } catch (e) {
    error.value = e.message
  }
}

// ── Reservas ──
const recursos = ref([])
const reservas = ref([])
const hoy = new Date()
const iso = (d) => `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`
const fechaMax = iso(new Date(hoy.getFullYear(), hoy.getMonth(), hoy.getDate() + 3))
const nueva = ref({ recursos: [], fecha: iso(hoy), hora_inicio: '', id_materia: '', aula: '' })
const errorReserva = ref('')

async function cargarRecursos() { recursos.value = await docenteApi.recursos() }
async function cargarReservas() { reservas.value = await docenteApi.reservas() }

async function reservar() {
  errorReserva.value = ''
  const n = nueva.value
  if (!n.recursos.length) { errorReserva.value = 'Elegí al menos un recurso.'; return }
  const hechas = []
  for (const idRecurso of n.recursos) {
    try {
      await docenteApi.reservar({ id_recurso: idRecurso, fecha: n.fecha, hora_inicio: n.hora_inicio, aula: n.aula, id_materia: n.id_materia || null })
      hechas.push(idRecurso)
    } catch (e) {
      const nombre = recursos.value.find((r) => r.id_recurso === idRecurso)?.nombre
      const detalle = e instanceof ErrorApi && e.status === 422 ? Object.values(e.campos).join(' ') : e.message
      errorReserva.value += `${nombre}: ${detalle} `
    }
  }
  if (hechas.length) {
    avisar(hechas.length === 1 ? 'Reserva hecha (2 horas).' : `${hechas.length} reservas hechas (2 horas).`)
    n.recursos = n.recursos.filter((id) => !hechas.includes(id))
    await cargarReservas()
  }
}

const cancelando = ref(null)
async function cancelarReserva() {
  const r = cancelando.value
  cancelando.value = null
  try {
    await docenteApi.cancelarReserva(r.id_reserva)
    await cargarReservas()
    avisar('Reserva cancelada.')
  } catch (e) {
    error.value = e.message
  }
}

// ── Contraseña ──
const cambiandoPass = ref(false)
const pass = ref({ actual: '', nueva: '', repetir: '' })
const errorPass = ref('')
async function cambiarPassword() {
  errorPass.value = ''
  if (pass.value.nueva !== pass.value.repetir) { errorPass.value = 'Las contraseñas nuevas no coinciden.'; return }
  try {
    await docenteApi.cambiarPassword(pass.value.actual, pass.value.nueva)
    cambiandoPass.value = false
    pass.value = { actual: '', nueva: '', repetir: '' }
    avisar('Contraseña actualizada.')
  } catch (e) {
    errorPass.value = e.message
  }
}
</script>

<template>
  <p v-if="!yo && !error" class="text-muted">Cargando...</p>
  <div v-if="error" class="alert alert-error" style="margin-bottom: 12px">{{ error }}</div>
  <div v-if="aviso" class="alert alert-ok" style="margin-bottom: 12px">{{ aviso }}</div>

  <template v-if="yo">
    <div class="page-hero hero">
      <div>
        <h1>Hola, Prof. {{ yo.nombre }} {{ yo.apellido }}</h1>
        <p>{{ yo.materias.length }} materia{{ yo.materias.length === 1 ? '' : 's' }} asignada{{ yo.materias.length === 1 ? '' : 's' }}</p>
      </div>
      <button class="btn btn-secondary" @click="cambiandoPass = true">🔑 Cambiar contraseña</button>
    </div>

    <div class="menu-grid accesos">
      <RouterLink to="/docente/cursadas" class="menu-card">
        <div class="menu-card-icon">📚</div><h3>Cursadas</h3>
        <p>Alumnos habilitados en tus materias y carga del resultado de la cursada.</p>
      </RouterLink>
      <RouterLink to="/docente/finales" class="menu-card">
        <div class="menu-card-icon">📝</div><h3>Exámenes finales</h3>
        <p>Tus mesas de examen, alumnos inscriptos y carga de notas.</p>
      </RouterLink>
    </div>

    <div class="card">
      <div class="titulo-con-boton">
        <h3 class="card-title" style="margin: 0">Mis materias</h3>
        <button class="btn btn-secondary chico" @click="agregando = true">+ Agregar materia</button>
      </div>
      <p v-if="!yo.materias.length" class="text-muted">No tenés materias asignadas.</p>
      <div v-for="(mats, carrera) in materiasPorCarrera" :key="carrera" class="grupo">
        <div class="grupo-titulo">{{ carrera }}</div>
        <div v-for="m in mats" :key="m.id_materia" class="materia">
          <span><b>{{ m.nombre_materia }}</b> <span class="text-muted text-sm">· {{ m.anio_plan }}° año · {{ regimen(m) }}</span></span>
          <button class="btn btn-secondary chico" title="Quitar materia" @click="quitando = m">Quitar</button>
        </div>
      </div>
    </div>

    <div class="card">
      <h3 class="card-title">Reservar un recurso</h3>
      <p class="card-subtitle">Hasta 3 días de anticipación, de lunes a viernes. Cada reserva dura 2 horas.</p>
      <form class="reserva" @submit.prevent="reservar">
        <div class="recursos">
          <label v-for="r in recursos" :key="r.id_recurso" class="check">
            <input v-model="nueva.recursos" type="checkbox" :value="r.id_recurso"> {{ r.nombre }}
          </label>
          <span v-if="!recursos.length" class="text-muted text-sm">No hay recursos disponibles.</span>
        </div>
        <input v-model="nueva.fecha" type="date" :min="iso(hoy)" :max="fechaMax" required>
        <input v-model="nueva.hora_inicio" type="time" required>
        <select v-model="nueva.id_materia">
          <option value="">Sin materia</option>
          <option v-for="m in yo.materias" :key="m.id_materia" :value="m.id_materia">{{ m.nombre_materia }}</option>
        </select>
        <input v-model="nueva.aula" type="text" placeholder="Aula (opcional)">
        <button class="btn btn-primary" type="submit">Reservar</button>
      </form>
      <div v-if="errorReserva" class="alert alert-error" style="margin: 10px 0">{{ errorReserva }}</div>

      <div class="table-wrap" style="margin-top: 12px">
        <table>
          <thead><tr><th>Fecha</th><th>Horario</th><th>Recurso</th><th>Materia</th><th>Aula</th><th></th></tr></thead>
          <tbody>
            <tr v-for="r in reservas" :key="r.id_reserva">
              <td>{{ fechaAR(r.fecha) }}</td><td>{{ r.hora_inicio }} a {{ r.hora_fin }}</td><td>{{ r.recurso }}</td>
              <td>{{ r.materia || '—' }}</td><td>{{ r.aula || '—' }}</td>
              <td><button class="btn btn-secondary chico" @click="cancelando = r">Cancelar</button></td>
            </tr>
          </tbody>
        </table>
        <div v-if="!reservas.length" class="empty-state"><p>No tenés reservas activas.</p></div>
      </div>
    </div>
  </template>

  <ModalBase v-if="agregando" titulo="Agregar materia" @cerrar="agregando = false">
    <div class="grid" style="gap: 12px">
      <SelectorMateria v-model:carrera="nuevaCarrera" v-model:materia="nuevaMateria" />
    </div>
    <template #pie>
      <div class="modal-footer">
        <button class="btn btn-secondary" @click="agregando = false">Cancelar</button>
        <button class="btn btn-primary" :disabled="!nuevaMateria" @click="agregarMateria">Agregar</button>
      </div>
    </template>
  </ModalBase>

  <ModalConfirmar v-if="quitando" titulo="Quitar materia" texto-ok="Sí, quitar" clase-ok="btn-danger"
    :mensaje="`¿Quitar ${quitando.nombre_materia} de tus materias? Vas a dejar de ver sus cursadas.`"
    @cerrar="quitando = null" @confirmar="quitarMateria" />

  <ModalConfirmar v-if="cancelando" titulo="Cancelar reserva" texto-ok="Sí, cancelar" clase-ok="btn-danger"
    :mensaje="`¿Cancelar la reserva de ${cancelando.recurso} del ${fechaAR(cancelando.fecha)} a las ${cancelando.hora_inicio}?`"
    @cerrar="cancelando = null" @confirmar="cancelarReserva" />

  <ModalBase v-if="cambiandoPass" titulo="Cambiar contraseña" ancho="440px" @cerrar="cambiandoPass = false">
    <form class="grid" style="gap: 12px" @submit.prevent="cambiarPassword">
      <div class="field"><label class="field-label">Contraseña actual</label><input v-model="pass.actual" type="password" autocomplete="current-password"></div>
      <div class="field"><label class="field-label">Contraseña nueva (mínimo 6 caracteres)</label><input v-model="pass.nueva" type="password" autocomplete="new-password"></div>
      <div class="field"><label class="field-label">Repetir la nueva</label><input v-model="pass.repetir" type="password" autocomplete="new-password"></div>
      <div v-if="errorPass" class="alert alert-error">{{ errorPass }}</div>
      <button type="submit" hidden />
    </form>
    <template #pie>
      <div class="modal-footer">
        <button class="btn btn-secondary" @click="cambiandoPass = false">Cancelar</button>
        <button class="btn btn-primary" @click="cambiarPassword">Guardar</button>
      </div>
    </template>
  </ModalBase>
</template>

<style scoped>
.hero { display: flex; justify-content: space-between; align-items: flex-start; flex-wrap: wrap; gap: 12px; }
.accesos { margin-bottom: 20px; }
.accesos .menu-card { padding: 20px 24px; text-decoration: none; }
.titulo-con-boton { display: flex; justify-content: space-between; align-items: center; margin-bottom: 12px; }
.chico { padding: 5px 12px; font-size: 12px; }
.grupo { margin-top: 10px; }
.grupo-titulo { font-size: 12px; font-weight: 700; text-transform: uppercase; letter-spacing: 0.04em; color: var(--text-3); margin-bottom: 4px; }
.materia { display: flex; justify-content: space-between; align-items: center; gap: 10px; padding: 8px 0; border-bottom: 1px solid var(--border); }
.reserva { display: flex; flex-wrap: wrap; gap: 8px; align-items: center; }
.reserva input, .reserva select { width: auto; min-width: 140px; }
.recursos { display: flex; flex-wrap: wrap; gap: 12px; border: 1px solid var(--border); border-radius: 8px; padding: 8px 12px; min-width: 220px; }
.check { display: flex; align-items: center; gap: 6px; cursor: pointer; font-size: 14px; }
.check input { width: 18px; height: 18px; min-width: 0 !important; padding: 0; appearance: auto; accent-color: #4caf1a; }
</style>
