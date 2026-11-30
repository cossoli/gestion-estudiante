<script setup>
import { ref, computed } from 'vue'
import SelectorMateria from '../components/SelectorMateria.vue'
import EncabezadoActa from '../components/EncabezadoActa.vue'
import { actasApi } from '../api/cliente'
import { fechaAR, RESULTADO_CURSADA } from '../api/formato'

const idCarrera = ref('')
const idMateria = ref('')
const anio = ref(new Date().getFullYear())
const acta = ref(null)
const cargando = ref(false)
const error = ref('')

async function buscar() {
  error.value = ''
  acta.value = null
  if (!idMateria.value) { error.value = 'Elegí una materia.'; return }
  cargando.value = true
  try {
    acta.value = await actasApi.cursado(idMateria.value, anio.value)
  } catch (e) {
    error.value = e.message
  } finally {
    cargando.value = false
  }
}

const regimen = computed(() => {
  const m = acta.value?.materia
  if (!m) return ''
  return m.formato === 'anual' ? 'Anual' : m.cuatrimestre ? m.cuatrimestre + '° cuatrimestre' : 'Cuatrimestral'
})

const resumen = computed(() => {
  if (!acta.value) return []
  const r = acta.value.resumen
  return [
    ['Inscriptos', acta.value.alumnos.length], ['Aprobados (regular)', r.aprobado], ['Promoción', r.promocion],
    ['Desaprobados', r.desaprobado], ['Abandono', r.abandono], ['Ausentes', r.ausente], ['Sin resultado', r.sin_resultado],
  ]
})

const imprimir = () => window.print()

function exportarCsv() {
  const filas = [['N°', 'Apellido', 'Nombre', 'DNI', 'Resultado', 'Fecha', 'Observaciones']]
  acta.value.alumnos.forEach((a, i) => filas.push([
    i + 1, a.apellido, a.nombre, a.dni, RESULTADO_CURSADA[a.resultado] || '', fechaAR(a.fecha_resultado), a.obs_cursada || '',
  ]))
  const csv = filas.map((f) => f.map((v) => `"${String(v ?? '').replace(/"/g, '""')}"`).join(';')).join('\r\n')
  const enlace = document.createElement('a')
  enlace.href = URL.createObjectURL(new Blob(['﻿' + csv], { type: 'text/csv;charset=utf-8' }))
  enlace.download = `acta_cursado_${acta.value.materia.nombre_materia.replace(/\s+/g, '_')}_${acta.value.anio}.csv`
  enlace.click()
  URL.revokeObjectURL(enlace.href)
}
</script>

<template>
  <div class="card no-imprimir">
    <h2 style="margin-top: 0">Actas de cursado</h2>
    <p class="text-muted">Elegí profesorado, materia y año para generar el acta.</p>
    <div class="grid grid-2" style="gap: 14px">
      <SelectorMateria v-model:carrera="idCarrera" v-model:materia="idMateria" @materia-elegida="acta = null" />
    </div>
    <div style="display: flex; gap: 12px; align-items: flex-end; margin-top: 14px">
      <div class="field" style="max-width: 160px">
        <label class="field-label">Año lectivo</label>
        <input v-model.number="anio" type="number" min="2000" max="2100">
      </div>
      <button class="btn btn-primary" :disabled="cargando" @click="buscar">Generar acta</button>
    </div>
  </div>

  <div v-if="error" class="alert alert-error no-imprimir" style="margin-bottom: 12px">{{ error }}</div>
  <p v-if="cargando" class="text-muted">Cargando...</p>

  <div v-if="acta" class="card">
    <EncabezadoActa titulo="ACTA DE CURSADO" />
    <div class="datos-acta">
      <div><b>Profesorado:</b> {{ acta.materia.nombre_carrera }}</div>
      <div><b>Año lectivo:</b> {{ acta.anio }}</div>
      <div><b>Unidad curricular:</b> {{ acta.materia.nombre_materia }}
        {{ acta.materia.codigo_materia ? '(' + acta.materia.codigo_materia + ')' : '' }}</div>
      <div><b>Régimen:</b> {{ regimen }}</div>
      <div><b>Docente:</b> {{ acta.materia.docentes.join(' / ') || '—' }}</div>
      <div><b>Fecha de emisión:</b> {{ new Date().toLocaleDateString('es-AR') }}</div>
    </div>

    <div class="no-imprimir" style="display: flex; gap: 8px; justify-content: flex-end; margin-bottom: 12px">
      <button class="btn btn-secondary" :disabled="!acta.alumnos.length" @click="exportarCsv">⭳ Exportar CSV</button>
      <button class="btn btn-primary" @click="imprimir">🖶 Imprimir / PDF</button>
    </div>

    <div v-if="!acta.alumnos.length" class="empty-state"><p>No hay alumnos habilitados en esa materia y año.</p></div>
    <table v-else class="tabla-acta">
      <thead>
        <tr><th class="num">N°</th><th>Apellido y nombre</th><th>DNI</th><th>Resultado</th><th>Fecha</th><th>Observaciones</th></tr>
      </thead>
      <tbody>
        <tr v-for="(a, i) in acta.alumnos" :key="a.dni">
          <td class="num">{{ i + 1 }}</td>
          <td>{{ a.apellido }}, {{ a.nombre }}</td>
          <td>{{ a.dni }}</td>
          <td>{{ RESULTADO_CURSADA[a.resultado] || '—' }}</td>
          <td>{{ fechaAR(a.fecha_resultado) || '—' }}</td>
          <td class="obs">{{ a.obs_cursada }}</td>
        </tr>
      </tbody>
    </table>

    <div class="resumen">
      <span v-for="[texto, n] in resumen" :key="texto">{{ texto }}: <b>{{ n }}</b></span>
    </div>

    <div class="firmas">
      <div>Firma Secretaría</div><div>Firma Docente</div><div>Firma Dirección</div>
    </div>
  </div>
</template>

<style scoped>
.obs { font-size: 12px; color: #555; }
.resumen { display: flex; flex-wrap: wrap; gap: 8px; margin-top: 16px; font-size: 13px; }
.resumen span { border: 1px solid #ccc; border-radius: 6px; padding: 4px 10px; }
</style>
