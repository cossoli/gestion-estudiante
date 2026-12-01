<script setup>
import { ref, computed, watch, onMounted } from 'vue'
import { RouterLink } from 'vue-router'
import BarraDistribucion from '../components/BarraDistribucion.vue'
import { directivosApi } from '../api/cliente'
import { textoTurno } from '../api/formato'
import { descargarCsv } from '../api/csv'

const COLOR = { aprobado: '#4CAF1A', promocion: '#2e7d0f', desaprobado: '#c0392b', ausente: '#F5A623', abandono: '#8e5b00', sin: '#cfcfcf' }
const N = (v) => Number(v) || 0
const pct = (a, b) => (b > 0 ? Math.round((a * 100) / b) + ' %' : '—')
const prom = (v) => (v == null ? '—' : Number(v).toFixed(2).replace('.', ','))

const pestania = ref('finales')
const error = ref('')

// ── Finales ──
const fFiltros = ref({ anio: '', turno: '', condicion: '', id_carrera: 0 })
const fDatos = ref({ anios: [], turnos: [], carrera: null, filas: [] })
const fCargando = ref(false)

async function cargarFinales() {
  fCargando.value = true
  error.value = ''
  try {
    const f = fFiltros.value
    fDatos.value = await directivosApi.finales(Object.fromEntries(Object.entries(f).filter(([, v]) => v)))
  } catch (e) {
    error.value = e.message
  } finally {
    fCargando.value = false
  }
}
watch(fFiltros, cargarFinales, { deep: true })

const fTotales = computed(() => {
  const t = { anotados: 0, presentes: 0, aprobados: 0, desaprobados: 0, ausentes: 0, sin_cargar: 0, sumaNotas: 0 }
  fDatos.value.filas.forEach((f) => {
    for (const k of ['anotados', 'presentes', 'aprobados', 'desaprobados', 'ausentes', 'sin_cargar']) t[k] += N(f[k])
    if (f.promedio != null) t.sumaNotas += f.promedio * N(f.presentes)
  })
  t.promedio = t.presentes ? t.sumaNotas / t.presentes : null
  return t
})
const partesFinal = (f) => [
  { valor: N(f.aprobados), color: COLOR.aprobado, texto: 'Aprobados' },
  { valor: N(f.desaprobados), color: COLOR.desaprobado, texto: 'Desaprobados' },
  { valor: N(f.ausentes), color: COLOR.ausente, texto: 'Ausentes' },
  { valor: N(f.sin_cargar), color: COLOR.sin, texto: 'Sin cargar' },
]
const exportarFinales = () => descargarCsv(
  fFiltros.value.id_carrera ? 'estadisticas_finales_por_materia.csv' : 'estadisticas_finales.csv',
  ['Año', 'Turno', fFiltros.value.id_carrera ? 'Materia' : 'Carrera', 'Anotados', 'Presentes', 'Aprobados', 'Desaprobados', 'Ausentes', 'Sin cargar', 'Promedio'],
  fDatos.value.filas.map((f) => [f.anio, textoTurno(f.turno), f.grupo, f.anotados, f.presentes, f.aprobados, f.desaprobados, f.ausentes, f.sin_cargar, prom(f.promedio)]))

// ── Cursadas ──
const cFiltros = ref({ anio: '', id_carrera: 0 })
const cDatos = ref({ anios: [], carrera: null, filas: [] })
const cCargando = ref(false)

async function cargarCursadas() {
  cCargando.value = true
  error.value = ''
  try {
    const f = cFiltros.value
    cDatos.value = await directivosApi.cursadas(Object.fromEntries(Object.entries(f).filter(([, v]) => v)))
  } catch (e) {
    error.value = e.message
  } finally {
    cCargando.value = false
  }
}
watch(cFiltros, cargarCursadas, { deep: true })

const cerradas = (f) => N(f.aprobados) + N(f.promocionados) + N(f.desaprobados) + N(f.abandonos) + N(f.ausentes)
const cTotales = computed(() => {
  const t = { inscriptos: 0, aprobados: 0, promocionados: 0, desaprobados: 0, abandonos: 0, ausentes: 0, sin_resultado: 0, historial: 0 }
  cDatos.value.filas.forEach((f) => { for (const k in t) t[k] += N(f[k]) })
  return t
})
const partesCursada = (f) => [
  { valor: N(f.aprobados), color: COLOR.aprobado, texto: 'Aprobaron' },
  { valor: N(f.promocionados), color: COLOR.promocion, texto: 'Promocionaron' },
  { valor: N(f.desaprobados), color: COLOR.desaprobado, texto: 'Desaprobaron' },
  { valor: N(f.abandonos), color: COLOR.abandono, texto: 'Abandonaron' },
  { valor: N(f.ausentes), color: COLOR.ausente, texto: 'Ausentes' },
  { valor: N(f.sin_resultado), color: COLOR.sin, texto: 'Sin resultado' },
]
const exportarCursadas = () => descargarCsv(
  cFiltros.value.id_carrera ? 'estadisticas_cursadas_por_materia.csv' : 'estadisticas_cursadas.csv',
  ['Año', cFiltros.value.id_carrera ? 'Materia' : 'Carrera', 'Inscriptos', 'Aprobaron', 'Promocionaron', 'Desaprobaron', 'Abandonaron', 'Ausentes', 'Sin resultado', 'Historial sin inscripción'],
  cDatos.value.filas.map((f) => [f.anio, f.grupo, f.inscriptos, f.aprobados, f.promocionados, f.desaprobados, f.abandonos, f.ausentes, f.sin_resultado, f.historial]))

const imprimir = () => window.print()

onMounted(() => { cargarFinales(); cargarCursadas() })
</script>

<template>
  <div class="cabecera">
    <h1>Estadísticas</h1>
    <RouterLink to="/directivos" class="btn btn-secondary no-imprimir">← Panel Directivos</RouterLink>
  </div>
  <div v-if="error" class="alert alert-error" style="margin-bottom: 12px">{{ error }}</div>

  <div class="pestanias no-imprimir">
    <button :class="{ activa: pestania === 'finales' }" @click="pestania = 'finales'">Mesas finales</button>
    <button :class="{ activa: pestania === 'cursadas' }" @click="pestania = 'cursadas'">Cursadas</button>
  </div>

  <!-- ── Finales ── -->
  <section v-show="pestania === 'finales'" class="seccion">
    <div class="filter-bar no-imprimir">
      <select v-model="fFiltros.anio" style="max-width: 150px">
        <option value="">Todos los años</option>
        <option v-for="a in fDatos.anios" :key="a" :value="a">{{ a }}</option>
      </select>
      <select v-model="fFiltros.turno" style="max-width: 170px">
        <option value="">Todos los turnos</option>
        <option v-for="t in fDatos.turnos" :key="t" :value="t">{{ textoTurno(t) }}</option>
      </select>
      <select v-model="fFiltros.condicion" style="max-width: 190px">
        <option value="">Regulares y libres</option>
        <option value="regular">Regulares</option>
        <option value="libre">Libres</option>
      </select>
      <button class="btn btn-secondary" :disabled="!fDatos.filas.length" @click="exportarFinales">⭳ CSV</button>
      <button class="btn btn-secondary" @click="imprimir">🖶 Imprimir</button>
    </div>
    <div v-if="fFiltros.id_carrera" class="miga">
      <button class="btn btn-secondary no-imprimir" @click="fFiltros.id_carrera = 0">← Todas las carreras</button>
      <b>Detalle por materia — {{ fDatos.carrera }}</b>
    </div>
    <div class="tarjetas">
      <div class="tarjeta"><b>{{ fTotales.anotados }}</b><span>Se anotaron</span></div>
      <div class="tarjeta"><b>{{ fTotales.presentes }}</b><span>Se presentaron</span></div>
      <div class="tarjeta"><b>{{ fTotales.aprobados }}</b><span>Aprobaron</span></div>
      <div class="tarjeta"><b>{{ fTotales.desaprobados }}</b><span>Desaprobaron</span></div>
      <div class="tarjeta alerta"><b>{{ fTotales.ausentes }}</b><span>No se presentaron</span></div>
      <div class="tarjeta"><b>{{ fTotales.sin_cargar }}</b><span>Sin resultado cargado</span></div>
      <div class="tarjeta"><b>{{ pct(fTotales.aprobados, fTotales.presentes) }}</b><span>Aprobación (s/ presentes)</span></div>
    </div>
    <p v-if="fCargando" class="text-muted">Cargando...</p>
    <div v-else class="table-wrap">
      <table class="est">
        <thead><tr><th>Turno</th><th>{{ fFiltros.id_carrera ? 'Materia' : 'Carrera' }}</th><th>Anotados</th><th>Presentes</th><th>Aprobados</th>
          <th>Desaprobados</th><th>Ausentes</th><th>Sin cargar</th><th>% ausentes</th><th>% aprob.</th><th>Promedio</th><th>Distribución</th></tr></thead>
        <tbody>
          <tr v-for="f in fDatos.filas" :key="f.anio + f.turno + f.id_grupo">
            <td class="nw">{{ textoTurno(f.turno) }} {{ f.anio }}</td>
            <td><button v-if="!fFiltros.id_carrera" class="enlace" @click="fFiltros.id_carrera = f.id_grupo">{{ f.grupo }}</button><span v-else>{{ f.grupo }}</span></td>
            <td>{{ f.anotados }}</td><td>{{ f.presentes }}</td><td>{{ f.aprobados }}</td><td>{{ f.desaprobados }}</td>
            <td>{{ f.ausentes }}</td><td>{{ f.sin_cargar }}</td>
            <td :class="{ alto: f.ausentes * 2 > f.presentes + f.ausentes && f.presentes + f.ausentes > 0 }">{{ pct(f.ausentes, f.presentes + f.ausentes) }}</td>
            <td>{{ pct(f.aprobados, f.presentes) }}</td><td>{{ prom(f.promedio) }}</td>
            <td><BarraDistribucion :partes="partesFinal(f)" /></td>
          </tr>
        </tbody>
        <tfoot v-if="fDatos.filas.length">
          <tr><td colspan="2">Total</td><td>{{ fTotales.anotados }}</td><td>{{ fTotales.presentes }}</td><td>{{ fTotales.aprobados }}</td>
            <td>{{ fTotales.desaprobados }}</td><td>{{ fTotales.ausentes }}</td><td>{{ fTotales.sin_cargar }}</td>
            <td>{{ pct(fTotales.ausentes, fTotales.presentes + fTotales.ausentes) }}</td><td>{{ pct(fTotales.aprobados, fTotales.presentes) }}</td>
            <td>{{ prom(fTotales.promedio) }}</td><td><BarraDistribucion :partes="partesFinal(fTotales)" /></td></tr>
        </tfoot>
      </table>
      <div v-if="!fDatos.filas.length" class="empty-state"><p>No hay inscripciones a mesas con ese filtro.</p></div>
    </div>
    <p class="nota">El año es el de la mesa. <b>% ausentes</b>: sobre los resultados cargados. <b>% aprob.</b> y <b>promedio</b>: sobre los que se presentaron.
      Tocá una carrera para ver el detalle por materia.</p>
  </section>

  <!-- ── Cursadas ── -->
  <section v-show="pestania === 'cursadas'" class="seccion">
    <div class="filter-bar no-imprimir">
      <select v-model="cFiltros.anio" style="max-width: 150px">
        <option value="">Todos los años</option>
        <option v-for="a in cDatos.anios" :key="a" :value="a">{{ a }}</option>
      </select>
      <button class="btn btn-secondary" :disabled="!cDatos.filas.length" @click="exportarCursadas">⭳ CSV</button>
      <button class="btn btn-secondary" @click="imprimir">🖶 Imprimir</button>
    </div>
    <div v-if="cFiltros.id_carrera" class="miga">
      <button class="btn btn-secondary no-imprimir" @click="cFiltros.id_carrera = 0">← Todas las carreras</button>
      <b>Detalle por materia — {{ cDatos.carrera }}</b>
    </div>
    <div class="tarjetas">
      <div class="tarjeta"><b>{{ cTotales.inscriptos }}</b><span>Inscriptos</span></div>
      <div class="tarjeta"><b>{{ cTotales.aprobados }}</b><span>Aprobaron (regular)</span></div>
      <div class="tarjeta"><b>{{ cTotales.promocionados }}</b><span>Promocionaron</span></div>
      <div class="tarjeta"><b>{{ cTotales.desaprobados }}</b><span>Desaprobaron</span></div>
      <div class="tarjeta alerta"><b>{{ cTotales.abandonos }}</b><span>Abandonaron</span></div>
      <div class="tarjeta alerta"><b>{{ cTotales.ausentes }}</b><span>Ausentes</span></div>
      <div class="tarjeta"><b>{{ cTotales.sin_resultado }}</b><span>Sin resultado</span></div>
    </div>
    <p v-if="cCargando" class="text-muted">Cargando...</p>
    <div v-else class="table-wrap">
      <table class="est">
        <thead><tr><th>Año</th><th>{{ cFiltros.id_carrera ? 'Materia' : 'Carrera' }}</th><th>Inscriptos</th><th>Aprobaron</th><th>Promoc.</th>
          <th>Desaprob.</th><th>Abandonos</th><th>Ausentes</th><th>Sin resultado</th><th>% no terminan</th><th>% aprueban</th><th>Distribución</th><th>Historial s/ inscr.</th></tr></thead>
        <tbody>
          <tr v-for="f in cDatos.filas" :key="f.anio + '-' + f.id_grupo">
            <td>{{ f.anio }}</td>
            <td><button v-if="!cFiltros.id_carrera" class="enlace" @click="cFiltros.id_carrera = f.id_grupo">{{ f.grupo }}</button><span v-else>{{ f.grupo }}</span></td>
            <td>{{ f.inscriptos }}</td><td>{{ f.aprobados }}</td><td>{{ f.promocionados }}</td><td>{{ f.desaprobados }}</td>
            <td>{{ f.abandonos }}</td><td>{{ f.ausentes }}</td><td>{{ f.sin_resultado }}</td>
            <td :class="{ alto: cerradas(f) > 0 && (f.abandonos + f.ausentes) * 5 >= cerradas(f) }">{{ pct(f.abandonos + f.ausentes, cerradas(f)) }}</td>
            <td>{{ pct(f.aprobados + f.promocionados, cerradas(f)) }}</td>
            <td><BarraDistribucion :partes="partesCursada(f)" /></td>
            <td>{{ f.historial || '' }}</td>
          </tr>
        </tbody>
        <tfoot v-if="cDatos.filas.length">
          <tr><td colspan="2">Total</td><td>{{ cTotales.inscriptos }}</td><td>{{ cTotales.aprobados }}</td><td>{{ cTotales.promocionados }}</td>
            <td>{{ cTotales.desaprobados }}</td><td>{{ cTotales.abandonos }}</td><td>{{ cTotales.ausentes }}</td><td>{{ cTotales.sin_resultado }}</td>
            <td>{{ pct(cTotales.abandonos + cTotales.ausentes, cerradas(cTotales)) }}</td><td>{{ pct(cTotales.aprobados + cTotales.promocionados, cerradas(cTotales)) }}</td>
            <td><BarraDistribucion :partes="partesCursada(cTotales)" /></td><td>{{ cTotales.historial || '' }}</td></tr>
        </tfoot>
      </table>
      <div v-if="!cDatos.filas.length" class="empty-state"><p>No hay datos con ese filtro.</p></div>
    </div>
    <p class="nota"><b>Inscriptos</b>: inscripciones habilitadas por Secretaría. <b>% no terminan</b> y <b>% aprueban</b>: sobre las cursadas con resultado.
      <b>Historial s/ inscr.</b>: cursadas con resultado sin inscripción habilitada ese año (no se suman en las otras columnas).
      Tocá una carrera para ver el detalle por materia.</p>
  </section>
</template>

<style scoped>
.cabecera { display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 12px; margin-bottom: 8px; }
.cabecera h1 { margin: 0; }
.pestanias { display: flex; gap: 8px; margin-top: 12px; }
.pestanias button { padding: 10px 18px; border: none; border-radius: 8px 8px 0 0; background: #dfe9d8; color: #1b2e10; cursor: pointer; font-size: 15px; font-weight: 500; }
.pestanias button.activa { background: #1b2e10; color: #fff; }
.seccion { border-top: 4px solid #1b2e10; padding-top: 12px; }
.miga { display: flex; align-items: center; gap: 12px; margin: 4px 0 8px; }
.tarjetas { display: grid; grid-template-columns: repeat(auto-fit, minmax(140px, 1fr)); gap: 12px; margin: 12px 0; }
.tarjeta { background: #fff; border: 1px solid var(--border); border-left: 5px solid var(--lima); padding: 12px 14px; border-radius: 0 6px 6px 0; display: flex; flex-direction: column; }
.tarjeta b { font-size: 26px; color: #1b2e10; }
.tarjeta span { font-size: 13px; color: #555; }
.tarjeta.alerta { border-left-color: #f5a623; }
table.est { font-size: 13px; }
table.est td, table.est th { text-align: right; }
table.est td:nth-child(-n + 2), table.est th:nth-child(-n + 2) { text-align: left; }
table.est tfoot td { font-weight: 700; background: #eef6e8; }
.nw { white-space: nowrap; }
.alto { color: #c0392b; font-weight: 700; }
.enlace { background: none; border: none; padding: 0; color: #2e7d0f; font: inherit; cursor: pointer; text-decoration: underline; text-align: left; }
.nota { font-size: 13px; color: #666; margin-top: 10px; }
</style>
