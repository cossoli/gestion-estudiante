<script setup>
// Alta de un docente (sin sesión): datos personales + materias que dicta en cada profesorado
import { ref, computed, onMounted } from 'vue'
import { useRouter } from 'vue-router'
import { authApi, publicoApi, ErrorApi } from '../../api/cliente'

const router = useRouter()
const datos = ref({ apellido: '', nombre: '', dni: '', email: '' })
const carreras = ref([]) // [{ id_carrera, nombre_carrera, materias: [...], abierta }]
const elegidas = ref(new Set())
const cargando = ref(true)
const errorCarga = ref('')
const errores = ref({})
const enviando = ref(false)

onMounted(async () => {
  try {
    const todas = (await publicoApi.carreras()).filter((c) => c.activa)
    carreras.value = await Promise.all(todas.map(async (c) => ({
      ...c, materias: await publicoApi.materias(c.id_carrera), abierta: false,
    })))
  } catch (e) {
    errorCarga.value = e.message
  } finally {
    cargando.value = false
  }
})

function porAnio(materias) {
  const grupos = {}
  materias.forEach((m) => (grupos[m.anio_plan] ??= []).push(m))
  return grupos
}

const elegidasDe = (c) => c.materias.filter((m) => elegidas.value.has(m.id_materia)).length

function alternar(id) {
  const s = new Set(elegidas.value)
  s.has(id) ? s.delete(id) : s.add(id)
  elegidas.value = s
}

function todas(c, marcar) {
  const s = new Set(elegidas.value)
  c.materias.forEach((m) => (marcar ? s.add(m.id_materia) : s.delete(m.id_materia)))
  elegidas.value = s
}

const total = computed(() => elegidas.value.size)

async function registrar() {
  const d = { ...datos.value, dni: datos.value.dni.replace(/\./g, '').trim() }
  const e = {}
  if (!d.apellido.trim()) e.apellido = 'Completá el apellido.'
  if (!d.nombre.trim()) e.nombre = 'Completá el nombre.'
  if (!/^\d{7,8}$/.test(d.dni)) e.dni = 'El DNI debe tener 7 u 8 dígitos numéricos.'
  if (d.email && !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(d.email)) e.email = 'El correo no tiene un formato válido.'
  if (!total.value) e.materias = 'Seleccioná al menos una materia.'
  errores.value = e
  if (Object.keys(e).length) return

  enviando.value = true
  try {
    await authApi.registrarDocente({ ...d, email: d.email || null, materias: [...elegidas.value] })
    router.push({ name: 'ingresar-docente', query: { dni: d.dni, registrado: 1 } })
  } catch (err) {
    errores.value = err instanceof ErrorApi && err.status === 422 ? { ...err.campos, general: err.message } : { general: err.message }
  } finally {
    enviando.value = false
  }
}
</script>

<template>
  <div class="card" style="max-width: 600px; margin: 0 auto">
    <h2 class="card-title">Registrarme como docente</h2>
    <p class="card-subtitle">Completá tus datos y seleccioná las materias que dictás en cada profesorado.</p>

    <form class="grid" style="gap: 14px" @submit.prevent="registrar">
      <div class="grid grid-2" style="gap: 14px">
        <div class="field">
          <label class="field-label" for="apellido">Apellido *</label>
          <input id="apellido" v-model="datos.apellido" type="text" placeholder="Ej: García" autocomplete="family-name">
          <span v-if="errores.apellido" class="campo-error">{{ errores.apellido }}</span>
        </div>
        <div class="field">
          <label class="field-label" for="nombre">Nombre/s *</label>
          <input id="nombre" v-model="datos.nombre" type="text" placeholder="Ej: Juan Carlos" autocomplete="given-name">
          <span v-if="errores.nombre" class="campo-error">{{ errores.nombre }}</span>
        </div>
      </div>
      <div class="field">
        <label class="field-label" for="dni">DNI *</label>
        <input id="dni" v-model="datos.dni" type="text" placeholder="Sin puntos, ej: 35123456" inputmode="numeric" maxlength="10">
        <span class="text-sm text-muted">Será tu usuario y contraseña inicial.</span>
        <span v-if="errores.dni" class="campo-error">{{ errores.dni }}</span>
      </div>
      <div class="field">
        <label class="field-label" for="email">Correo electrónico</label>
        <input id="email" v-model="datos.email" type="email" placeholder="tu@correo.com" autocomplete="email">
        <span v-if="errores.email" class="campo-error">{{ errores.email }}</span>
      </div>

      <div class="field">
        <label class="field-label">Seleccioná las materias que dictás *</label>
        <span class="text-sm text-muted" style="display: block; margin-bottom: 10px">
          Hacé clic en el nombre del profesorado para expandirlo y tildar tus materias.
        </span>
        <p v-if="cargando" class="text-sm text-muted">Cargando...</p>
        <div v-if="errorCarga" class="alert alert-error"><span>✕</span><span>{{ errorCarga }}</span></div>

        <div v-for="c in carreras" :key="c.id_carrera" class="carrera-bloque">
          <div class="carrera-bloque-header" @click="c.abierta = !c.abierta">
            <span style="font-size: 16px">📚</span>
            <span>{{ c.nombre_carrera }}</span>
            <span v-if="elegidasDe(c)" class="contador">{{ elegidasDe(c) }} de {{ c.materias.length }} seleccionadas</span>
            <span class="flecha">{{ c.abierta ? '▼ Contraer' : '▶ Expandir' }}</span>
          </div>
          <div v-if="c.abierta" class="carrera-materias">
            <div class="fila-todas">
              <span class="text-sm text-muted">Tildá las materias que dictás:</span>
              <div class="actions" style="gap: 6px">
                <button type="button" class="btn btn-secondary chico" @click="todas(c, true)">Todas</button>
                <button type="button" class="btn btn-secondary chico" @click="todas(c, false)">Ninguna</button>
              </div>
            </div>
            <template v-for="(mats, anio) in porAnio(c.materias)" :key="anio">
              <div class="materia-anio">{{ anio }}° año</div>
              <label v-for="m in mats" :key="m.id_materia" class="materia-check" :class="{ checked: elegidas.has(m.id_materia) }">
                <input type="checkbox" :checked="elegidas.has(m.id_materia)" @change="alternar(m.id_materia)">
                <span style="flex: 1">
                  <strong>{{ m.nombre_materia }}</strong>
                  <span class="detalle">{{ m.formato === 'anual' ? 'Anual' : m.cuatrimestre + '° cuatrim.' }}</span>
                </span>
                <span class="check-icon">{{ elegidas.has(m.id_materia) ? '✓' : '' }}</span>
              </label>
            </template>
          </div>
        </div>
        <span v-if="errores.materias" class="campo-error">{{ errores.materias }}</span>
      </div>

      <div v-if="errores.general" class="alert alert-error"><span>✕</span><span>{{ errores.general }}</span></div>
      <button type="submit" class="btn btn-primary btn-full" :disabled="enviando">
        {{ enviando ? 'Creando cuenta...' : 'Crear mi cuenta' }}
      </button>

      <div class="divider"></div>
      <p class="text-sm text-muted text-center">
        ¿Ya tenés cuenta?
        <RouterLink :to="{ name: 'ingresar-docente' }" class="enlace">Ingresar</RouterLink>
      </p>
    </form>
  </div>
</template>

<style scoped>
.enlace { color: var(--primary); font-weight: 600; }
.campo-error { color: var(--bad); font-size: 12px; }
.chico { padding: 4px 10px; font-size: 12px; }
.carrera-bloque { border: 1.5px solid var(--border); border-radius: var(--radius); overflow: hidden; margin-bottom: 12px; }
.carrera-bloque-header { background: var(--surface2); padding: 12px 16px; display: flex; align-items: center; gap: 10px; cursor: pointer; user-select: none; }
.carrera-bloque-header span { font-weight: 600; font-size: 14px; }
.carrera-bloque-header .contador { font-size: 12px; color: var(--ok); margin-left: 8px; }
.carrera-bloque-header .flecha { margin-left: auto; font-size: 12px; color: var(--text-3); font-weight: 400; }
.carrera-materias { padding: 12px 16px; border-top: 1px solid var(--border); }
.fila-todas { display: flex; justify-content: space-between; align-items: center; margin-bottom: 10px; }
.materia-check { display: flex; align-items: center; gap: 10px; padding: 8px 12px; font-size: 13px; cursor: pointer;
  border: 1.5px solid var(--border); border-radius: var(--radius-sm); transition: border-color .15s, background .15s; margin-bottom: 6px; }
.materia-check:hover { border-color: var(--primary); background: var(--primary-light); }
.materia-check.checked { border-color: var(--ok); background: var(--ok-bg); }
.materia-check input { appearance: auto; -webkit-appearance: checkbox; cursor: pointer; accent-color: var(--ok); width: 16px; height: 16px; min-width: 16px; padding: 0; margin: 0; }
.materia-check .detalle { color: var(--text-3); font-size: 12px; margin-left: 6px; }
.check-icon { font-size: 16px; color: var(--ok); width: 16px; }
.materia-anio { font-size: 11px; font-weight: 700; text-transform: uppercase; letter-spacing: .05em; color: var(--text-3);
  padding: 12px 0 6px; margin-top: 4px; border-top: 1px solid var(--border); }
.materia-anio:first-of-type { border-top: none; margin-top: 0; padding-top: 4px; }
</style>
