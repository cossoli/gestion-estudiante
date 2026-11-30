<script setup>
// Encabezado institucional que solo se ve al imprimir
defineProps({ titulo: { type: String, required: true } })
// Logo servido por el nginx del sitio (no se empaqueta con Vite)
const LOGO = "/assets/logo.png"
</script>

<template>
  <div class="solo-impresion encabezado-acta">
    <img :src="LOGO" alt="">
    <div>
      <div class="instituto">Instituto de Formación Docente Continua — Río Colorado</div>
      <div class="titulo">{{ titulo }}</div>
    </div>
  </div>
</template>

<style scoped>
.encabezado-acta { align-items: center; gap: 16px; margin-bottom: 12px; }
.encabezado-acta img { height: 60px; }
.instituto { font-size: 18px; font-weight: 700; }
.titulo { font-size: 15px; font-weight: 700; margin-top: 2px; letter-spacing: 0.5px; }
</style>
