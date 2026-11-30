<script setup>
// Barra apilada horizontal: partes = [{ valor, color, texto }]
import { computed } from 'vue'

const props = defineProps({ partes: { type: Array, required: true } })
const total = computed(() => props.partes.reduce((s, p) => s + p.valor, 0))
</script>

<template>
  <div class="barra" :title="partes.map((p) => `${p.texto}: ${p.valor}`).join(' · ')">
    <template v-if="total">
      <span v-for="p in partes.filter((x) => x.valor > 0)" :key="p.texto"
        :style="{ width: (p.valor * 100) / total + '%', background: p.color }" />
    </template>
  </div>
</template>

<style scoped>
.barra { display: flex; height: 12px; width: 110px; border-radius: 3px; overflow: hidden; background: #eee; }
.barra span { display: block; height: 100%; }
</style>
