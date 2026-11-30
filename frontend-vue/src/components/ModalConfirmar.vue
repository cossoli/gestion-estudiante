<script setup>
import ModalBase from './ModalBase.vue'

defineProps({ titulo: String, mensaje: String, textoOk: { type: String, default: 'Confirmar' }, claseOk: { type: String, default: 'btn-primary' } })
const emit = defineEmits(['cerrar', 'confirmar'])
</script>

<template>
  <ModalBase :titulo="titulo" ancho="460px" @cerrar="emit('cerrar')">
    <p class="text-sm text-muted">{{ mensaje }}</p>
    <template #pie>
      <div class="modal-footer">
        <button class="btn btn-secondary" @click="emit('cerrar')">Cancelar</button>
        <button class="btn" :class="claseOk" @click="emit('confirmar')">{{ textoOk }}</button>
      </div>
    </template>
  </ModalBase>
</template>
