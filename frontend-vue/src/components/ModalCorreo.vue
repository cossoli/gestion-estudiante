<script setup>
import ModalBase from './ModalBase.vue'
import { enlaceMailto } from '../api/correo'

defineProps({ para: String, correo: Object }) // correo = { asunto, cuerpo }
const emit = defineEmits(['cerrar'])
</script>

<template>
  <ModalBase titulo="Correo listo para enviar" ancho="560px" @cerrar="emit('cerrar')">
    <p class="text-sm text-muted">Revisá el contenido. Se abre en tu programa de correo para enviarlo.</p>
    <div class="vista-correo">
      <div><strong>Para:</strong> <span style="color: var(--primary)">{{ para }}</span></div>
      <div><strong>Asunto:</strong> {{ correo.asunto }}</div>
      <div style="margin-top: 10px; white-space: pre-wrap">{{ correo.cuerpo }}</div>
    </div>
    <template #pie>
      <div class="modal-footer">
        <button class="btn btn-secondary" @click="emit('cerrar')">Cerrar</button>
        <a class="btn btn-primary" :href="enlaceMailto(para, correo)" target="_blank" @click="emit('cerrar')">Abrir correo ✉</a>
      </div>
    </template>
  </ModalBase>
</template>

<style scoped>
.vista-correo { background: var(--surface2); border: 1px solid var(--border); border-radius: var(--radius-sm); padding: 16px; font-size: 13px; line-height: 1.7; }
</style>
