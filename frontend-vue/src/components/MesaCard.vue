<script setup>
import { computed } from 'vue'
import { textoTurno, fechaAR } from '../api/formato'

const props = defineProps({ mesa: { type: Object, required: true } })

// Aula, docente y tribunal, solo los que están cargados
const detalles = computed(() => [
  props.mesa.aula && '📍 ' + props.mesa.aula,
  props.mesa.docente_nombre && '👤 ' + props.mesa.docente_nombre,
  props.mesa.tribunal && 'Tribunal: ' + props.mesa.tribunal,
].filter(Boolean))
const emit = defineEmits(['inscriptos', 'editar', 'alternar', 'eliminar'])
</script>

<template>
  <div class="mesa-card" :class="mesa.activa ? 'activa' : 'inactiva'">
    <div class="mesa-header">
      <div>
        <div class="mesa-titulo">
          {{ mesa.nombre_materia }}
          <span v-if="mesa.condicion === 'libre'" class="pill pill-libre">Libre</span>
        </div>
        <div class="mesa-meta">
          {{ mesa.nombre_carrera }} · {{ textoTurno(mesa.turno) }} {{ mesa.anio }}
          <template v-if="mesa.fecha_mesa"> · {{ fechaAR(mesa.fecha_mesa) }}</template>
          <template v-if="mesa.hora_mesa"> · {{ mesa.hora_mesa }} h</template>
        </div>
        <div v-if="detalles.length" class="mesa-meta">{{ detalles.join(' · ') }}</div>
      </div>
      <div class="mesa-estado">
        <span class="pill" :class="mesa.activa ? 'pill-aprobado' : 'pill-pendiente'">
          {{ mesa.activa ? 'Activa' : 'Cerrada' }}
        </span>
        <span class="text-sm text-muted">
          {{ mesa.total_inscriptos }} inscripto{{ mesa.total_inscriptos === 1 ? '' : 's' }}
        </span>
      </div>
    </div>
    <div class="actions mesa-acciones">
      <button class="btn btn-secondary" @click="emit('inscriptos', mesa)">👥 Ver inscriptos</button>
      <button class="btn btn-secondary" @click="emit('editar', mesa)">✏ Editar</button>
      <button class="btn" :class="mesa.activa ? 'btn-warn' : 'btn-ok'" @click="emit('alternar', mesa)">
        {{ mesa.activa ? 'Cerrar inscripción' : 'Reabrir inscripción' }}
      </button>
      <button class="btn btn-danger" :disabled="mesa.total_inscriptos > 0"
        :title="mesa.total_inscriptos > 0 ? 'No se puede eliminar: tiene inscriptos' : 'Eliminar mesa'"
        @click="emit('eliminar', mesa)">🗑</button>
    </div>
  </div>
</template>

<style scoped>
.mesa-card {
  background: var(--surface);
  border: 1.5px solid var(--border);
  border-radius: var(--radius);
  padding: 18px 20px;
  transition: border-color 0.15s;
}
.mesa-card:hover { border-color: var(--lima); }
.mesa-card.activa { border-left: 4px solid var(--ok); }
.mesa-card.inactiva { border-left: 4px solid var(--border-strong); opacity: 0.75; }
.mesa-header { display: flex; align-items: flex-start; justify-content: space-between; gap: 12px; margin-bottom: 10px; }
.mesa-titulo { font-weight: 700; font-size: 16px; }
.mesa-meta { font-size: 13px; color: var(--text-3); margin-top: 3px; }
.mesa-estado { display: flex; flex-direction: column; align-items: flex-end; gap: 6px; }
.mesa-acciones { gap: 8px; }
.mesa-acciones .btn { font-size: 13px; padding: 6px 12px; }
.mesa-acciones .btn:disabled { opacity: 0.4; cursor: not-allowed; }
.pill-libre { background: #e3f0ff; color: #1a56a0; margin-left: 6px; }
</style>
