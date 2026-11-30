<script setup>
defineProps({ titulo: String, ancho: { type: String, default: '540px' } })
const emit = defineEmits(['cerrar'])
</script>

<template>
  <!-- Teleport: el modal se dibuja en <body>, fuera de <main>, para quedar encima del encabezado -->
  <Teleport to="body">
  <div class="modal-overlay" @click.self="emit('cerrar')" @keydown.esc="emit('cerrar')">
    <div class="modal" :style="{ maxWidth: ancho }" role="dialog" aria-modal="true">
      <h3 class="modal-title">{{ titulo }}</h3>
      <div class="modal-body" style="max-height: calc(100vh - 260px); overflow-y: auto">
        <slot />
      </div>
      <slot name="pie" />
    </div>
  </div>
  </Teleport>
</template>
