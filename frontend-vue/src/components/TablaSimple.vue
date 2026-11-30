<script setup>
// Tabla de solo lectura: columnas = [{ campo, titulo }], filas = objetos
defineProps({ columnas: Array, filas: Array, vacio: { type: String, default: 'Sin datos.' } })
</script>

<template>
  <div class="table-wrap">
    <table>
      <thead><tr><th v-for="c in columnas" :key="c.campo">{{ c.titulo }}</th></tr></thead>
      <tbody>
        <tr v-for="(f, i) in filas" :key="i">
          <td v-for="c in columnas" :key="c.campo">{{ f[c.campo] ?? '—' }}</td>
        </tr>
      </tbody>
    </table>
    <div v-if="!filas.length" class="empty-state"><p>{{ vacio }}</p></div>
  </div>
</template>
