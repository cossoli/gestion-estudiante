<script setup>
// Inicio de sesión de cualquier panel (el rol viene de la ruta). Con ?salir=1 cierra la sesión.
import { ref, computed, onMounted } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { authApi, haySesion, guardarToken, borrarToken } from '../../api/cliente'
import { PANELES } from '../../api/paneles'

const route = useRoute()
const router = useRouter()
const rol = route.meta.rol

const TEXTOS = {
  estudiante: { titulo: 'Ingreso estudiante', sub: 'Ingresá con tu DNI y contraseña. Si es tu primera vez, tu contraseña es tu número de DNI.' },
  docente: { titulo: 'Ingreso docente', sub: 'Ingresá con tu DNI y contraseña. Si es tu primera vez, registrate abajo.' },
  secretaria: { titulo: 'Acceso Secretaría', sub: 'Ingresá la contraseña de acceso al panel.' },
  tic: { titulo: 'Acceso Área TIC', sub: 'Ingresá la contraseña de acceso al panel.' },
  directivos: { titulo: 'Acceso Directivos', sub: 'Ingresá la contraseña de acceso al panel.' },
}
const textos = TEXTOS[rol]
const conDni = rol === 'estudiante' || rol === 'docente'

const dni = ref(typeof route.query.dni === 'string' ? route.query.dni : '')
const password = ref('')
const error = ref('')
const aviso = ref(
  route.query.registrado ? 'Cuenta creada. Tu contraseña inicial es tu DNI: ingresá y cambiala desde tu panel.'
    : route.query.vencida ? 'Tu sesión venció. Volvé a ingresar.' : '')
const enviando = ref(false)
const listo = ref(false) // se muestra el formulario recién cuando se resolvió ?salir o la sesión existente

/** A dónde ir después de ingresar: la pantalla que se quería abrir (solo rutas internas) o el inicio del panel */
const destino = computed(() => {
  const v = route.query.volver
  return typeof v === 'string' && v.startsWith('/') && !v.startsWith('//') && !v.startsWith('/ingresar/')
    ? v : PANELES[rol].inicio
})

onMounted(async () => {
  if (route.query.salir !== undefined) {
    if (haySesion()) await authApi.salir().catch(() => {})
    borrarToken(rol)
    router.replace({ name: route.name })
  } else if (haySesion()) {
    return router.replace(destino.value)
  }
  listo.value = true
})

async function ingresar() {
  error.value = ''
  aviso.value = ''
  const d = dni.value.replace(/\./g, '').trim()
  if (conDni && (!d || !password.value)) return (error.value = 'Ingresá tu DNI y contraseña.')
  if (conDni && !/^\d{7,8}$/.test(d)) return (error.value = 'El DNI debe tener 7 u 8 dígitos numéricos.')
  if (!password.value) return (error.value = 'Ingresá la contraseña.')

  enviando.value = true
  try {
    const r = await authApi.ingresar(rol, conDni ? { dni: d, password: password.value } : { password: password.value })
    guardarToken(rol, r.token)
    router.replace(destino.value)
  } catch (e) {
    error.value = e.message
  } finally {
    enviando.value = false
  }
}
</script>

<template>
  <div v-if="listo" class="card card-sm">
    <h2 class="card-title">{{ textos.titulo }}</h2>
    <p class="card-subtitle">{{ textos.sub }}</p>

    <form class="grid" style="gap: 14px" @submit.prevent="ingresar">
      <div v-if="conDni" class="field">
        <label class="field-label" for="dni">DNI</label>
        <input id="dni" v-model="dni" type="text" placeholder="Sin puntos, ej: 35123456"
               inputmode="numeric" maxlength="10" autocomplete="username">
      </div>

      <div class="field">
        <label class="field-label" for="password">Contraseña</label>
        <input id="password" v-model="password" type="password" autocomplete="current-password"
               :placeholder="conDni ? 'Tu contraseña' : 'Contraseña de ' + PANELES[rol].nombre">
        <span v-if="conDni" class="text-sm text-muted">Si es tu primera vez, tu contraseña es tu DNI.</span>
      </div>

      <div v-if="aviso" class="alert alert-ok"><span>✓</span><span>{{ aviso }}</span></div>
      <div v-if="error" class="alert alert-error"><span>✕</span><span>{{ error }}</span></div>

      <button type="submit" class="btn btn-primary btn-full" :disabled="enviando">
        {{ enviando ? 'Ingresando...' : 'Ingresar' }}
      </button>

      <template v-if="rol === 'estudiante'">
        <div class="divider"></div>
        <p class="text-sm text-muted text-center">
          ¿No te registraste todavía?
          <RouterLink :to="{ name: 'inscripcion' }" class="enlace">Completá tu inscripción aquí.</RouterLink>
        </p>
      </template>
      <template v-if="rol === 'docente'">
        <div class="divider"></div>
        <p class="text-sm text-muted text-center">
          ¿No tenés cuenta?
          <RouterLink :to="{ name: 'docente-registro' }" class="enlace">Registrarme</RouterLink>
        </p>
      </template>
    </form>
  </div>
</template>

<style scoped>
.enlace { color: var(--primary); font-weight: 600; }
</style>
