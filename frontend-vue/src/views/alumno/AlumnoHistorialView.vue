<script setup>
import { ref, onMounted } from 'vue'
import { alumnoApi } from '../../api/cliente'
import { fechaAR, textoTurno, RESULTADO_FINAL, RESULTADO_CURSADA_PILL } from '../../api/formato'

const historial = ref(null)
const error = ref('')
onMounted(async () => {
  try { historial.value = await alumnoApi.historial() } catch (e) { error.value = e.message }
})
</script>

<template>
  <div v-if="error" class="alert alert-error">{{ error }}</div>
  <p v-else-if="!historial" class="text-muted">Cargando...</p>
  <template v-else>
    <div class="card">
      <h3 class="card-title" style="margin-top: 0">Cursadas</h3>
      <div v-if="!historial.cursadas.length" class="empty-state"><p>Todavía no tenés cursadas con resultado.</p></div>
      <div v-else class="table-wrap">
        <table>
          <thead><tr><th>Materia</th><th>Profesorado</th><th>Año</th><th>Resultado</th></tr></thead>
          <tbody>
            <tr v-for="(c, i) in historial.cursadas" :key="i">
              <td class="td-name">{{ c.nombre_materia }}</td>
              <td class="text-sm text-muted">{{ c.nombre_carrera }}</td>
              <td>{{ c.anio_cursada }}</td>
              <td><span class="pill" :class="RESULTADO_CURSADA_PILL[c.resultado]?.clase">{{ RESULTADO_CURSADA_PILL[c.resultado]?.texto ?? c.resultado }}</span></td>
            </tr>
          </tbody>
        </table>
      </div>
    </div>

    <div class="card" style="margin-top: 20px">
      <h3 class="card-title" style="margin-top: 0">Exámenes finales</h3>
      <div v-if="!historial.finales.length" class="empty-state"><p>Todavía no rendiste exámenes finales.</p></div>
      <div v-else class="table-wrap">
        <table>
          <thead><tr><th>Materia</th><th>Profesorado</th><th>Turno</th><th>Fecha</th><th>Nota</th><th>Resultado</th></tr></thead>
          <tbody>
            <tr v-for="(f, i) in historial.finales" :key="i">
              <td class="td-name">{{ f.nombre_materia }}</td>
              <td class="text-sm text-muted">{{ f.nombre_carrera }}</td>
              <td class="text-sm">{{ textoTurno(f.turno) }} {{ f.anio }}</td>
              <td class="text-sm">{{ fechaAR(f.fecha_mesa) || '—' }}</td>
              <td><strong style="font-size: 16px">{{ f.nota_obtenida ?? '—' }}</strong></td>
              <td><span class="pill" :class="RESULTADO_FINAL[f.resultado]?.clase">{{ RESULTADO_FINAL[f.resultado]?.texto ?? f.resultado }}</span></td>
            </tr>
          </tbody>
        </table>
      </div>
    </div>
  </template>
</template>
