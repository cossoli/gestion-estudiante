<script setup>
// Barra de pestañas que son rutas (RouterLink): [{ a: 'nombre-de-ruta', texto, aviso? }]
defineProps({ pestanas: { type: Array, required: true } })
</script>

<template>
  <nav class="pestanas no-imprimir">
    <RouterLink v-for="p in pestanas" :key="p.a" :to="{ name: p.a }" class="pestana">
      {{ p.texto }}<span v-if="p.aviso" class="aviso">{{ p.aviso }}</span>
    </RouterLink>
  </nav>
</template>

<style scoped>
.pestanas { display: flex; gap: 4px; flex-wrap: wrap; border-bottom: 2px solid var(--border); margin-bottom: 20px; }
.pestana {
  padding: 10px 16px; font-weight: 600; font-size: 14px; color: var(--text-3); text-decoration: none;
  border-bottom: 3px solid transparent; margin-bottom: -2px;
}
.pestana:hover { color: var(--primary); }
.pestana.router-link-active { color: var(--primary); border-bottom-color: var(--primary); }
.aviso { background: var(--bad); color: #fff; border-radius: 999px; font-size: 11px; padding: 1px 7px; margin-left: 6px; }
</style>
