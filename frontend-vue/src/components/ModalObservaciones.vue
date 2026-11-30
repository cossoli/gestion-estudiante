<script setup>
// Pide el motivo (observar / rechazar / no apto). Emite { texto, conCorreo }.
import { ref } from 'vue'
import ModalBase from './ModalBase.vue'

defineProps({
  titulo: String,
  placeholder: { type: String, default: 'Escribí el motivo...' },
  tieneCorreo: Boolean,
})
const emit = defineEmits(['cerrar', 'guardar'])
const texto = ref('')
const error = ref('')

function guardar(conCorreo) {
  if (!texto.value.trim()) { error.value = 'Escribí el motivo para el estudiante.'; return }
  emit('guardar', { texto: texto.value.trim(), conCorreo })
}
</script>

<template>
  <ModalBase :titulo="titulo" @cerrar="emit('cerrar')">
    <div class="field">
      <label class="field-label">Mensaje para el estudiante</label>
      <textarea v-model="texto" rows="5" style="resize: vertical; width: 100%" :placeholder="placeholder" />
      <small v-if="error" style="color: var(--bad, #c0392b)">{{ error }}</small>
      <span class="text-sm text-muted">Se guarda como observación y se usa en el correo.</span>
    </div>
    <template #pie>
      <div class="modal-footer" style="justify-content: space-between; flex-wrap: wrap; gap: 8px">
        <button class="btn btn-secondary" @click="emit('cerrar')">Cancelar</button>
        <div class="actions" style="gap: 8px">
          <button class="btn btn-secondary" @click="guardar(false)">Guardar sin correo</button>
          <button v-if="tieneCorreo" class="btn btn-primary" @click="guardar(true)">Guardar y preparar correo ✉</button>
        </div>
      </div>
    </template>
  </ModalBase>
</template>
