<script setup>
import { ref, onMounted } from 'vue'
import ModalBase from '../../components/ModalBase.vue'
import ModalConfirmar from '../../components/ModalConfirmar.vue'
import { ticApi, catalogoApi, ErrorApi } from '../../api/cliente'
import { ESTADO_INSCRIPCION } from '../../api/formato'

const carreras = ref([])
const estudiantes = ref([])
const buscado = ref(false)
const cargando = ref(false)
const error = ref('')
const q = ref('')
const idCarrera = ref('')
const aviso = ref('')

const form = ref(null)          // datos del modal de alta / edición
const errores = ref({})
const guardando = ref(false)
const cuenta = ref(null)

const VACIO = { apellido: '', nombre: '', dni: '', correo: '', telefono: '', fecha_nacimiento: '', domicilio: '', localidad: '',
                id_carrera: '', anio_actual: 1, anio_cohorte: new Date().getFullYear() }

onMounted(async () => {
  try { carreras.value = await catalogoApi.carreras() } catch (e) { error.value = e.message }
})

async function buscar() {
  cargando.value = true
  error.value = ''
  try {
    estudiantes.value = await ticApi.buscarEstudiantes({ q: q.value.trim(), id_carrera: idCarrera.value })
    buscado.value = true
  } catch (e) {
    error.value = e.message
  } finally {
    cargando.value = false
  }
}

function abrir(e = null) {
  errores.value = {}
  form.value = e ? { ...VACIO, ...Object.fromEntries(Object.entries(e).map(([k, v]) => [k, v ?? ''])) } : { ...VACIO }
}

async function guardar() {
  guardando.value = true
  errores.value = {}
  const datos = { ...form.value }
  try {
    const r = datos.id_estudiante
      ? await ticApi.editarEstudiante(datos.id_estudiante, datos)
      : await ticApi.crearEstudiante(datos)
    aviso.value = datos.id_estudiante
      ? `Se actualizaron los datos de ${r.apellido}, ${r.nombre}.`
      : `${r.apellido}, ${r.nombre} quedó dado de alta. Su contraseña inicial es su DNI.`
    form.value = null
    const i = estudiantes.value.findIndex((x) => x.id_estudiante === r.id_estudiante)
    if (i >= 0) estudiantes.value[i] = r
    else estudiantes.value.unshift(r)
  } catch (e) {
    if (e instanceof ErrorApi && e.status === 422) errores.value = e.campos
    else errores.value = { general: e.message }
  } finally {
    guardando.value = false
  }
}

async function confirmarCuenta() {
  const { estudiante, activar } = cuenta.value
  cuenta.value = null
  try {
    estudiante.cuenta_activa = (await ticApi.cambiarCuenta(estudiante.id_estudiante, activar)).cuenta_activa
  } catch (e) {
    error.value = e.message
  }
}
</script>

<template>
  <div v-if="error" class="alert alert-error" style="margin-bottom: 12px">{{ error }}</div>
  <div v-if="aviso" class="alert alert-ok" style="margin-bottom: 12px">{{ aviso }}</div>

  <div class="card">
    <form class="filter-bar" @submit.prevent="buscar">
      <input v-model="q" type="search" placeholder="Apellido, nombre o DNI...">
      <select v-model="idCarrera" style="max-width: 260px">
        <option value="">Todas las carreras</option>
        <option v-for="c in carreras" :key="c.id_carrera" :value="c.id_carrera">{{ c.nombre_carrera }}</option>
      </select>
      <button class="btn btn-primary" type="submit">Buscar</button>
      <button class="btn btn-secondary" type="button" @click="abrir()">+ Nuevo estudiante</button>
    </form>

    <p v-if="cargando" class="text-muted">Buscando...</p>
    <template v-else-if="buscado">
      <p class="text-sm text-muted">{{ estudiantes.length }} estudiante{{ estudiantes.length === 1 ? '' : 's' }}{{ estudiantes.length === 300 ? ' (se muestran los primeros 300, afiná la búsqueda)' : '' }}</p>
      <div class="table-wrap">
        <table>
          <thead><tr><th>Estudiante</th><th>DNI</th><th>Carrera</th><th>Año</th><th>Estado</th><th>Cuenta</th><th>Acciones</th></tr></thead>
          <tbody>
            <tr v-for="e in estudiantes" :key="e.id_estudiante">
              <td><div class="td-name">{{ e.apellido }}, {{ e.nombre }}</div><div class="td-sub">{{ e.correo || '' }}</div></td>
              <td>{{ e.dni }}</td>
              <td class="text-sm">{{ e.nombre_carrera }}</td>
              <td>{{ e.anio_actual }}°</td>
              <td><span class="pill" :class="ESTADO_INSCRIPCION[e.estado_general]?.clase">{{ ESTADO_INSCRIPCION[e.estado_general]?.texto ?? e.estado_general }}</span></td>
              <td>
                <span v-if="e.cuenta_activa === null" class="text-sm text-muted">Sin cuenta</span>
                <span v-else class="pill" :class="e.cuenta_activa ? 'pill-aprobado' : 'pill-rechazado'">{{ e.cuenta_activa ? 'Activa' : 'Deshabilitada' }}</span>
              </td>
              <td>
                <div class="actions">
                  <button class="btn btn-secondary chico" @click="abrir(e)">✎ Editar</button>
                  <button v-if="e.cuenta_activa !== null" class="btn chico" :class="e.cuenta_activa ? 'btn-secondary' : 'btn-warn'"
                    @click="cuenta = { estudiante: e, activar: !e.cuenta_activa }">{{ e.cuenta_activa ? 'Deshabilitar' : 'Habilitar' }}</button>
                </div>
              </td>
            </tr>
          </tbody>
        </table>
        <div v-if="!estudiantes.length" class="empty-state"><div class="empty-state-icon">🎓</div><p>No hay estudiantes con ese criterio.</p></div>
      </div>
    </template>
    <p v-else class="text-sm text-muted">Buscá por apellido, nombre o DNI, o elegí una carrera.</p>
  </div>

  <ModalBase v-if="form" :titulo="form.id_estudiante ? 'Editar estudiante' : 'Nuevo estudiante'" ancho="640px" @cerrar="form = null">
    <div v-if="errores.general" class="alert alert-error" style="margin-bottom: 12px">{{ errores.general }}</div>
    <p v-if="!form.id_estudiante" class="text-sm text-muted" style="margin-top: 0">
      Queda cargado en plataforma, con una cuenta cuya contraseña inicial es el DNI.
    </p>
    <div class="grid grid-2" style="gap: 12px">
      <div class="field"><label class="field-label">Apellido *</label><input v-model="form.apellido"><small class="err">{{ errores.apellido }}</small></div>
      <div class="field"><label class="field-label">Nombre *</label><input v-model="form.nombre"><small class="err">{{ errores.nombre }}</small></div>
      <div class="field"><label class="field-label">DNI *</label><input v-model="form.dni" inputmode="numeric" maxlength="10"><small class="err">{{ errores.dni }}</small></div>
      <div class="field"><label class="field-label">Correo</label><input v-model="form.correo" type="email"><small class="err">{{ errores.correo }}</small></div>
      <div class="field"><label class="field-label">Teléfono</label><input v-model="form.telefono"></div>
      <div class="field"><label class="field-label">Fecha de nacimiento</label><input v-model="form.fecha_nacimiento" type="date"><small class="err">{{ errores.fecha_nacimiento }}</small></div>
      <div class="field"><label class="field-label">Domicilio</label><input v-model="form.domicilio"></div>
      <div class="field"><label class="field-label">Localidad</label><input v-model="form.localidad"></div>
      <div class="field">
        <label class="field-label">Carrera *</label>
        <select v-model="form.id_carrera">
          <option value="">Elegí una carrera</option>
          <option v-for="c in carreras" :key="c.id_carrera" :value="c.id_carrera">{{ c.nombre_carrera }}</option>
        </select>
        <small class="err">{{ errores.id_carrera }}</small>
      </div>
      <div class="grid grid-2" style="gap: 12px">
        <div class="field"><label class="field-label">Año</label><select v-model.number="form.anio_actual"><option v-for="a in 4" :key="a" :value="a">{{ a }}°</option></select></div>
        <div class="field"><label class="field-label">Cohorte</label><input v-model.number="form.anio_cohorte" type="number" min="1990" max="2100"><small class="err">{{ errores.anio_cohorte }}</small></div>
      </div>
    </div>
    <template #pie>
      <div class="modal-footer">
        <button class="btn btn-secondary" @click="form = null">Cancelar</button>
        <button class="btn btn-primary" :disabled="guardando" @click="guardar">{{ guardando ? 'Guardando...' : 'Guardar' }}</button>
      </div>
    </template>
  </ModalBase>

  <ModalConfirmar v-if="cuenta" :titulo="cuenta.activar ? 'Habilitar cuenta' : 'Deshabilitar cuenta'"
    :clase-ok="cuenta.activar ? 'btn-ok' : 'btn-bad'" :texto-ok="cuenta.activar ? 'Sí, habilitar' : 'Sí, deshabilitar'"
    :mensaje="`¿${cuenta.activar ? 'Habilitar' : 'Deshabilitar'} la cuenta de ${cuenta.estudiante.apellido}, ${cuenta.estudiante.nombre}?`"
    @cerrar="cuenta = null" @confirmar="confirmarCuenta" />
</template>

<style scoped>
.err { color: var(--bad, #c0392b); min-height: 1em; }
</style>
