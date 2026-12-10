<script setup>
import { ref, computed, onMounted } from 'vue'
import ModalBase from '../components/ModalBase.vue'
import ModalConfirmar from '../components/ModalConfirmar.vue'
import ModalObservaciones from '../components/ModalObservaciones.vue'
import ModalCorreo from '../components/ModalCorreo.vue'
import { secretariaApi, catalogoApi } from '../api/cliente'
import { correoInscripcion } from '../api/correo'
import { ESTADO_INSCRIPCION, fechaAR } from '../api/formato'

const ingresantes = ref([])
const cargando = ref(true)
const error = ref('')
const busqueda = ref('')
const filtroEstado = ref('')   // estado_general, o 'profesorado_nuevo'
const filtroCarrera = ref('')

const ficha = ref(null)          // estudiante abierto en la ficha
const pedido = ref(null)         // { estudiante, accion } esperando confirmación u observación
const correo = ref(null)         // { para, correo }

async function cargar() {
  cargando.value = true
  error.value = ''
  try {
    ingresantes.value = await secretariaApi.ingresantes()
  } catch (e) {
    error.value = e.message
  } finally {
    cargando.value = false
  }
}
onMounted(cargar)

const contadores = computed(() => {
  const c = { pendientes: 0, aprobados: 0, nuevos: 0 }
  ingresantes.value.forEach((r) => {
    if (r.estado_general === 'pendiente_secretaria') c.pendientes++
    if (['aprobado_secretaria', 'cargado_plataforma'].includes(r.estado_general)) c.aprobados++
    if (r.profesorado_nuevo) c.nuevos++
  })
  return c
})

const filtrados = computed(() => {
  const b = busqueda.value.trim().toLowerCase()
  const lista = ingresantes.value.filter((r) =>
    (!filtroEstado.value || (filtroEstado.value === 'profesorado_nuevo' ? r.profesorado_nuevo : r.estado_general === filtroEstado.value)) &&
    (!filtroCarrera.value || r.carreras.some((c) => c.nombre_carrera === filtroCarrera.value)) &&
    (!b || `${r.apellido} ${r.nombre} ${r.dni} ${r.carreras.map((c) => c.nombre_carrera).join(' ')}`.toLowerCase().includes(b)))
  // Los que sumaron un profesorado y Secretaría todavía no vio, arriba de todo
  return [...lista].sort((x, y) => Number(y.profesorado_nuevo) - Number(x.profesorado_nuevo))
})

const nombresCarreras = computed(() =>
  [...new Set(ingresantes.value.flatMap((r) => r.carreras.map((c) => c.nombre_carrera)))].sort())

const nombreDe = (r) => `${r.apellido} ${r.nombre}`
// Los PDF se piden con el token de Secretaría y se abren en otra pestaña
async function verDocumento(r, tipo) {
  const ventana = window.open('', '_blank') // se abre ya, para que el navegador no la bloquee
  try {
    const { blob } = await secretariaApi.documento(r.id_estudiante, tipo)
    ventana.location = URL.createObjectURL(blob)
  } catch (e) {
    ventana?.close()
    error.value = e.message
  }
}

function pedirAccion(estudiante, accion) {
  ficha.value = null
  pedido.value = { estudiante, accion }
}

async function ejecutar(observaciones = '', conCorreo = false) {
  const { estudiante, accion } = pedido.value
  pedido.value = null
  try {
    const actualizado = await secretariaApi.revisar(estudiante.id_estudiante, accion, observaciones)
    const i = ingresantes.value.findIndex((r) => r.id_estudiante === actualizado.id_estudiante)
    if (i >= 0) ingresantes.value[i] = actualizado
    if (conCorreo && actualizado.correo) {
      correo.value = { para: actualizado.correo, correo: correoInscripcion(nombreDe(actualizado), actualizado.estado_general, observaciones) }
    }
  } catch (e) {
    error.value = e.message
  }
}

function reemplazarEnLista(actualizado) {
  const i = ingresantes.value.findIndex((r) => r.id_estudiante === actualizado.id_estudiante)
  if (i >= 0) ingresantes.value[i] = actualizado
  if (ficha.value?.id_estudiante === actualizado.id_estudiante) ficha.value = actualizado
}

// ── Otro profesorado para un alumno ya inscripto ──
const carreras = ref([])
const nuevaCarrera = ref({ id_carrera: '', anio_actual: 1, anio_cohorte: new Date().getFullYear() })
const errorCarrera = ref('')
const otrasCarreras = computed(() =>
  carreras.value.filter((c) => c.inscripcion_abierta !== false && !ficha.value?.carreras.some((fc) => fc.id_carrera === c.id_carrera)))

async function abrirFicha(r) {
  ficha.value = r
  errorCarrera.value = ''
  nuevaCarrera.value = { id_carrera: '', anio_actual: 1, anio_cohorte: new Date().getFullYear() }
  if (!carreras.value.length) {
    try { carreras.value = await catalogoApi.carreras() } catch (e) { errorCarrera.value = e.message }
  }
}

async function agregarCarrera() {
  errorCarrera.value = ''
  const c = carreras.value.find((x) => x.id_carrera === nuevaCarrera.value.id_carrera)
  if (!c || !confirm(`¿Agregar ${c.nombre_carrera} a ${nombreDe(ficha.value)}?`)) return
  try {
    reemplazarEnLista(await secretariaApi.agregarCarrera(ficha.value.id_estudiante, nuevaCarrera.value))
    nuevaCarrera.value = { id_carrera: '', anio_actual: 1, anio_cohorte: new Date().getFullYear() }
  } catch (e) {
    errorCarrera.value = e.message
  }
}

async function marcarVista(c) {
  errorCarrera.value = ''
  try {
    reemplazarEnLista(await secretariaApi.carreraVista(ficha.value.id_estudiante, c.id_carrera))
  } catch (e) {
    errorCarrera.value = e.message
  }
}

async function quitarCarrera(c) {
  errorCarrera.value = ''
  if (!confirm(`¿Quitar ${c.nombre_carrera} a ${nombreDe(ficha.value)}?\n\nTambién se borran las materias de ese profesorado que pidió y todavía están pendientes.`)) return
  try {
    reemplazarEnLista(await secretariaApi.quitarCarrera(ficha.value.id_estudiante, c.id_carrera))
  } catch (e) {
    errorCarrera.value = e.message
  }
}

function prepararCorreo(r) {
  correo.value = { para: r.correo, correo: correoInscripcion(nombreDe(r), r.estado_general, r.observaciones) }
}
</script>

<template>
  <div class="page-hero">
    <h1>Ingresantes</h1>
    <p>Revisá y gestioná las inscripciones de los nuevos estudiantes.</p>
  </div>

  <div class="grid grid-2" style="gap: 16px; margin-bottom: 20px">
    <div class="card contador pendientes"><b>{{ contadores.pendientes }}</b><span>Pendientes de revisión</span></div>
    <div class="card contador aprobados"><b>{{ contadores.aprobados }}</b><span>Aprobados</span></div>
  </div>

  <div v-if="contadores.nuevos" class="alert alert-info aviso-nuevos">
    <span>🆕 <b>{{ contadores.nuevos }}</b> alumno(s) se anotaron en otro profesorado y falta que Secretaría lo vea.</span>
    <button class="btn btn-primary chico" @click="filtroEstado = 'profesorado_nuevo'">Ver</button>
  </div>

  <div v-if="error" class="alert alert-error" style="margin-bottom: 12px">{{ error }}</div>

  <div class="card">
    <div class="filter-bar">
      <input v-model="busqueda" type="search" placeholder="Buscar por nombre, DNI o carrera...">
      <select v-model="filtroEstado" style="max-width: 220px">
        <option value="">Todos los estados</option>
        <option value="profesorado_nuevo">🆕 Profesorado nuevo (por revisar)</option>
        <option value="pendiente_secretaria">Pendientes</option>
        <option value="observado_secretaria">Observados</option>
        <option value="aprobado_secretaria">Aprobados</option>
        <option value="rechazado_secretaria">Rechazados</option>
        <option value="cargado_plataforma">En plataforma</option>
      </select>
      <select v-model="filtroCarrera" style="max-width: 260px">
        <option value="">Todos los profesorados</option>
        <option v-for="n in nombresCarreras" :key="n" :value="n">{{ n }}</option>
      </select>
      <button class="btn btn-secondary" @click="cargar">⟳ Actualizar</button>
    </div>

    <p v-if="cargando" class="text-muted">Cargando...</p>
    <div v-else class="table-wrap">
      <table>
        <thead>
          <tr><th>Estudiante</th><th>DNI</th><th>Carrera</th><th>Año</th><th>Estado</th><th>Documentos</th><th>Observaciones</th><th>Acciones</th></tr>
        </thead>
        <tbody>
          <tr v-for="r in filtrados" :key="r.id_estudiante">
            <td>
              <button class="enlace td-name" @click="abrirFicha(r)">{{ r.apellido }}, {{ r.nombre }}</button>
              <div class="td-sub">{{ r.correo || '' }}<span v-if="!r.correo" style="color: var(--warn)">Sin correo</span></div>
            </td>
            <td>{{ r.dni }}</td>
            <td>
              <div v-for="c in r.carreras" :key="c.nombre_carrera" class="text-sm">
                {{ c.nombre_carrera }}<span v-if="r.carreras.length > 1" class="text-muted"> ({{ c.anio_actual }}°)</span>
                <span v-if="c.nueva" class="pill pill-nuevo">🆕 Nuevo</span>
              </div>
            </td>
            <td>{{ r.carreras.length > 1 ? '—' : r.carreras[0].anio_actual + '°' }}</td>
            <td><span class="pill" :class="ESTADO_INSCRIPCION[r.estado_general]?.clase">{{ ESTADO_INSCRIPCION[r.estado_general]?.texto ?? r.estado_general }}</span></td>
            <td>
              <div class="actions">
                <button v-if="r.pdf_dni" class="btn btn-secondary chico" @click="verDocumento(r, 'dni')">DNI</button>
                <button v-if="r.pdf_titulo" class="btn btn-secondary chico" @click="verDocumento(r, 'titulo')">Título</button>
                <span v-if="!r.pdf_dni && !r.pdf_titulo" class="text-sm text-muted">Sin docs</span>
              </div>
            </td>
            <td><div class="text-sm" style="max-width: 180px">{{ r.observaciones || '—' }}</div></td>
            <td>
              <div v-if="r.pendiente" class="actions columna">
                <button class="btn btn-ok chico" @click="pedirAccion(r, 'aprobar')">✓ Aprobar</button>
                <button class="btn btn-warn chico" @click="pedirAccion(r, 'observar')">⚠ Observar</button>
                <button class="btn btn-bad chico" @click="pedirAccion(r, 'rechazar')">✕ Rechazar</button>
              </div>
              <button v-else-if="r.correo && ['observado_secretaria', 'rechazado_secretaria'].includes(r.estado_general)"
                class="btn btn-secondary chico" @click="prepararCorreo(r)">✉ Correo</button>
              <span v-else class="text-sm text-muted">—</span>
            </td>
          </tr>
        </tbody>
      </table>
      <div v-if="!filtrados.length" class="empty-state"><div class="empty-state-icon">📋</div><p>No hay estudiantes con ese criterio.</p></div>
    </div>
  </div>

  <!-- Ficha del estudiante -->
  <ModalBase v-if="ficha" :titulo="`${ficha.apellido}, ${ficha.nombre}`" ancho="620px" @cerrar="ficha = null">
    <span class="pill" :class="ESTADO_INSCRIPCION[ficha.estado_general]?.clase">{{ ESTADO_INSCRIPCION[ficha.estado_general]?.texto }}</span>
    <h4 class="seccion">Datos personales</h4>
    <dl class="datos">
      <dt>DNI</dt><dd>{{ ficha.dni }}</dd>
      <dt>Correo</dt><dd><a v-if="ficha.correo" :href="'mailto:' + ficha.correo">{{ ficha.correo }}</a><span v-else>—</span></dd>
      <dt>Teléfono</dt><dd>{{ ficha.telefono || '—' }}</dd>
      <dt>Fecha de nacimiento</dt><dd>{{ fechaAR(ficha.fecha_nacimiento) || '—' }}</dd>
      <dt>Domicilio</dt><dd>{{ ficha.domicilio || '—' }}</dd>
      <dt>Localidad</dt><dd>{{ ficha.localidad || '—' }}</dd>
    </dl>
    <h4 class="seccion">Carrera/s</h4>
    <dl class="datos">
      <dt>Profesorado/s</dt>
      <dd>
        <div v-for="c in ficha.carreras" :key="c.id_carrera" class="carrera-fila">
          <span>{{ c.nombre_carrera }} <span class="text-muted">({{ c.anio_actual }}° año)</span>
            <span v-if="c.nueva" class="pill pill-nuevo">🆕 Se anotó solo<template v-if="c.fecha_alta"> el {{ fechaAR(String(c.fecha_alta).slice(0, 10)) }}</template></span>
          </span>
          <button v-if="c.nueva" class="btn btn-ok chico" title="Ya lo vi" @click="marcarVista(c)">✓ Visto</button>
          <button v-if="ficha.carreras.length > 1" class="quitar" title="Quitar este profesorado (anotado por error)" @click="quitarCarrera(c)">✕ Quitar</button>
        </div>
      </dd>
      <dt>Año de cohorte</dt><dd>{{ ficha.anio_cohorte || '—' }}</dd>
    </dl>
    <div v-if="otrasCarreras.length" class="agregar-carrera">
      <span class="text-sm text-muted">Anotar en otro profesorado:</span>
      <select v-model="nuevaCarrera.id_carrera">
        <option value="">Elegí un profesorado...</option>
        <option v-for="c in otrasCarreras" :key="c.id_carrera" :value="c.id_carrera">{{ c.nombre_carrera }}</option>
      </select>
      <label class="text-sm">Año
        <select v-model.number="nuevaCarrera.anio_actual"><option v-for="n in 4" :key="n" :value="n">{{ n }}°</option></select>
      </label>
      <label class="text-sm">Cohorte
        <input v-model.number="nuevaCarrera.anio_cohorte" type="number" min="2000" class="cohorte">
      </label>
      <button class="btn btn-primary chico" :disabled="!nuevaCarrera.id_carrera" @click="agregarCarrera">+ Agregar</button>
    </div>
    <div v-if="errorCarrera" class="alert alert-error" style="margin-top: 8px">{{ errorCarrera }}</div>
    <h4 class="seccion">Documentación</h4>
    <div class="actions">
      <button v-if="ficha.pdf_dni" class="btn btn-secondary chico" @click="verDocumento(ficha, 'dni')">📄 Ver DNI</button>
      <span v-else class="text-sm text-muted">Sin DNI</span>
      <button v-if="ficha.pdf_titulo" class="btn btn-secondary chico" @click="verDocumento(ficha, 'titulo')">📄 Ver título</button>
      <span v-else class="text-sm text-muted">Sin título</span>
    </div>
    <template v-if="ficha.observaciones">
      <h4 class="seccion">Observaciones</h4>
      <div class="obs">{{ ficha.observaciones }}</div>
    </template>
    <template #pie>
      <div class="modal-footer">
        <button class="btn btn-secondary" @click="ficha = null">Cerrar</button>
        <template v-if="ficha.pendiente">
          <button class="btn btn-warn" @click="pedirAccion(ficha, 'observar')">⚠ Observar</button>
          <button class="btn btn-bad" @click="pedirAccion(ficha, 'rechazar')">✕ Rechazar</button>
          <button class="btn btn-ok" @click="pedirAccion(ficha, 'aprobar')">✓ Aprobar</button>
        </template>
      </div>
    </template>
  </ModalBase>

  <ModalConfirmar v-if="pedido?.accion === 'aprobar'" titulo="Aprobar inscripción" clase-ok="btn-ok" texto-ok="Sí, aprobar"
    :mensaje="`¿Confirmás la aprobación de ${nombreDe(pedido.estudiante)}? Pasará a la cola de TIC para la carga en plataforma.`"
    @cerrar="pedido = null" @confirmar="ejecutar()" />

  <ModalObservaciones v-if="pedido && pedido.accion !== 'aprobar'"
    :titulo="`${pedido.accion === 'observar' ? 'Observar' : 'Rechazar'} — ${nombreDe(pedido.estudiante)}`"
    :placeholder="pedido.accion === 'observar' ? 'Describí qué debe corregir...' : 'Indicá el motivo del rechazo...'"
    :tiene-correo="!!pedido.estudiante.correo"
    @cerrar="pedido = null" @guardar="({ texto, conCorreo }) => ejecutar(texto, conCorreo)" />

  <ModalCorreo v-if="correo" :para="correo.para" :correo="correo.correo" @cerrar="correo = null" />
</template>

<style scoped>
.contador { margin: 0; display: flex; flex-direction: column; }
.contador b { font-size: 28px; }
.contador span { font-size: 13px; color: var(--text-3); }
.contador.pendientes { background: var(--warn-bg); border-color: #f5dcb0; }
.contador.pendientes b { color: var(--warn); }
.contador.aprobados { background: var(--ok-bg); border-color: #b6e2cf; }
.contador.aprobados b { color: var(--ok); }
.chico { padding: 5px 10px; font-size: 12px; }
.columna { flex-direction: column; align-items: stretch; gap: 6px; }
.enlace { background: none; border: none; padding: 0; color: var(--primary); cursor: pointer; text-align: left; font: inherit; font-weight: 600; }
.seccion { font-size: 11px; font-weight: 700; text-transform: uppercase; letter-spacing: 0.05em; color: var(--text-3); margin: 18px 0 6px; }
.datos { display: grid; grid-template-columns: 170px 1fr; margin: 0; }
.datos dt, .datos dd { padding: 7px 0; border-bottom: 1px solid var(--border); margin: 0; font-size: 14px; }
.datos dt { color: var(--text-3); font-size: 13px; }
.aviso-nuevos { display: flex; align-items: center; justify-content: space-between; gap: 12px; margin-bottom: 12px; }
.pill-nuevo { background: var(--warn-bg); color: var(--warn); font-size: 11px; margin-left: 4px; }
.carrera-fila { display: flex; align-items: center; justify-content: space-between; gap: 8px; }
.quitar { background: none; border: none; color: var(--bad, #c0392b); cursor: pointer; font-size: 13px; padding: 2px 6px; }
.agregar-carrera { display: flex; flex-wrap: wrap; align-items: center; gap: 8px; margin-top: 10px; padding: 10px; background: var(--surface-2, #f6f8f4); border-radius: var(--radius-sm); }
.agregar-carrera select, .agregar-carrera input { width: auto; padding: 5px 8px; font-size: 13px; }
.agregar-carrera .cohorte { width: 80px; }
.obs { background: var(--warn-bg); border: 1px solid #f5dcb0; border-radius: var(--radius-sm); padding: 12px; font-size: 13px; }
</style>
