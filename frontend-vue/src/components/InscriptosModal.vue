<script setup>
import { ref, onMounted } from 'vue'
import ModalBase from './ModalBase.vue'
import { mesasApi, ErrorApi } from '../api/cliente'
import { textoTurno, textoCarga } from '../api/formato'

const props = defineProps({ mesa: { type: Object, required: true } })
const emit = defineEmits(['cerrar'])

const inscriptos = ref([])
const cargando = ref(true)
const mensaje = ref('')

// Inscripción a la que se le está cargando el resultado
const editando = ref(null)
const resultado = ref({ resultado: '', nota_obtenida: '', obs_mesa: '' })
const errores = ref({})

const CONDICION = {
  pendiente: { texto: 'Pendiente', clase: 'pill-pendiente' },
  apto: { texto: 'Apto', clase: 'pill-aprobado' },
  no_apto: { texto: 'No apto', clase: 'pill-rechazado' },
}
const RESULTADO = {
  aprobado: { texto: 'Aprobado', clase: 'pill-aprobado' },
  reprobado: { texto: 'Reprobado', clase: 'pill-rechazado' },
  ausente: { texto: 'Ausente', clase: 'pill-pendiente' },
}

async function cargar() {
  cargando.value = true
  try {
    inscriptos.value = await mesasApi.inscriptos(props.mesa.id_mesa)
  } catch (e) {
    mensaje.value = e.message
  } finally {
    cargando.value = false
  }
}
onMounted(cargar)

function reemplazar(actualizada) {
  const i = inscriptos.value.findIndex((x) => x.id_inscripcion === actualizada.id_inscripcion)
  if (i >= 0) inscriptos.value[i] = actualizada
}

async function verificar(insc, estado) {
  mensaje.value = ''
  try {
    reemplazar(await mesasApi.verificarCondicion(insc.id_inscripcion, estado))
  } catch (e) {
    mensaje.value = e.message
    await cargar() // volver a mostrar lo que quedó guardado
  }
}

function abrirResultado(insc) {
  editando.value = insc
  errores.value = {}
  resultado.value = {
    resultado: insc.resultado ?? '',
    nota_obtenida: insc.nota_obtenida ?? '',
    obs_mesa: insc.obs_mesa ?? '',
  }
}

async function guardarResultado() {
  errores.value = {}
  const datos = { ...resultado.value, nota_obtenida: resultado.value.nota_obtenida === '' ? null : resultado.value.nota_obtenida }
  try {
    reemplazar(await mesasApi.cargarResultado(editando.value.id_inscripcion, datos))
    editando.value = null
  } catch (e) {
    if (e instanceof ErrorApi && e.status === 422) errores.value = e.campos
    else mensaje.value = e.message
  }
}
</script>

<template>
  <ModalBase :titulo="`Inscriptos — ${mesa.nombre_materia} (${textoTurno(mesa.turno)} ${mesa.anio})`" ancho="900px"
    @cerrar="emit('cerrar')">
    <div v-if="mensaje" class="alert alert-error" style="margin-bottom: 12px">{{ mensaje }}</div>
    <p v-if="cargando" class="text-muted">Cargando...</p>
    <div v-else-if="!inscriptos.length" class="empty-state">
      <div class="empty-state-icon">👥</div>
      <p>Esta mesa todavía no tiene inscriptos.</p>
    </div>
    <div v-else class="table-wrap">
      <table>
        <thead>
          <tr><th>Alumno</th><th>DNI</th><th>Condición</th><th>Resultado</th><th>Nota</th><th>Acción</th></tr>
        </thead>
        <tbody>
          <template v-for="i in inscriptos" :key="i.id_inscripcion">
            <tr>
              <td>{{ i.apellido }}, {{ i.nombre }}</td>
              <td>{{ i.dni }}</td>
              <td>
                <select class="sel-chica" :value="i.estado_condicion" @change="verificar(i, $event.target.value)">
                  <option v-for="(c, clave) in CONDICION" :key="clave" :value="clave">{{ c.texto }}</option>
                </select>
              </td>
              <td>
                <template v-if="i.resultado">
                  <div class="cartel-pasada">
                    🔒 <b>Nota de examen cargada:</b> {{ RESULTADO[i.resultado]?.texto }}{{ i.nota_obtenida != null ? ' (' + i.nota_obtenida + ')' : '' }}
                    <div v-if="i.cargado_por" class="text-sm">{{ textoCarga(i.cargado_por, i.fecha_carga) }}</div>
                  </div>
                </template>
                <span v-else class="text-muted">—</span>
              </td>
              <td>{{ i.nota_obtenida ?? '—' }}</td>
              <td><button class="btn btn-secondary btn-chico" @click="abrirResultado(i)">{{ i.resultado ? 'Corregir' : 'Cargar resultado' }}</button></td>
            </tr>
            <tr v-if="editando?.id_inscripcion === i.id_inscripcion" class="fila-edicion">
              <td colspan="6">
                <div class="resultado-form">
                  <div class="field">
                    <label class="field-label">Resultado *</label>
                    <select v-model="resultado.resultado">
                      <option value="">Elegí...</option>
                      <option v-for="(r, clave) in RESULTADO" :key="clave" :value="clave">{{ r.texto }}</option>
                    </select>
                    <small v-if="errores.resultado" class="error-campo">{{ errores.resultado }}</small>
                  </div>
                  <div class="field">
                    <label class="field-label">Nota (1-10)</label>
                    <input v-model="resultado.nota_obtenida" type="number" min="1" max="10" step="0.01" inputmode="decimal"
                      :disabled="resultado.resultado === 'ausente'">
                    <small v-if="errores.nota_obtenida" class="error-campo">{{ errores.nota_obtenida }}</small>
                  </div>
                  <div class="field obs">
                    <label class="field-label">Observaciones</label>
                    <input v-model="resultado.obs_mesa" type="text">
                  </div>
                  <div class="botones">
                    <button class="btn btn-secondary btn-chico" @click="editando = null">Cancelar</button>
                    <button class="btn btn-primary btn-chico" @click="guardarResultado">Guardar</button>
                  </div>
                </div>
              </td>
            </tr>
          </template>
        </tbody>
      </table>
    </div>

    <template #pie>
      <div class="modal-footer">
        <button class="btn btn-secondary" @click="emit('cerrar')">Cerrar</button>
      </div>
    </template>
  </ModalBase>
</template>

<style scoped>
.cartel-pasada { background: var(--ok-bg, #e6f4ea); color: var(--ok, #2e7d32); border-radius: 8px; padding: 6px 10px; font-size: 13px; }
.sel-chica { padding: 4px 6px; font-size: 13px; min-width: 110px; }
.btn-chico { font-size: 12px; padding: 5px 10px; }
.fila-edicion td { background: var(--primary-light, #e0f5ce); }
.resultado-form { display: flex; flex-wrap: wrap; gap: 12px; align-items: flex-end; }
.resultado-form .field { min-width: 140px; }
.resultado-form .obs { flex: 1; min-width: 200px; }
.resultado-form .botones { display: flex; gap: 8px; }
.error-campo { color: var(--bad, #c0392b); font-size: 12px; margin-top: 4px; display: block; }
</style>
