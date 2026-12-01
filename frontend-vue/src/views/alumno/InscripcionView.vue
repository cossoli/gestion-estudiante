<script setup>
// Inscripción pública de ingresantes (sin iniciar sesión)
import { ref } from 'vue'
import { useRouter } from 'vue-router'
import FormInscripcion from '../../components/FormInscripcion.vue'
import { publicoApi, ErrorApi } from '../../api/cliente'

const router = useRouter()
const datos = ref({ apellido: '', nombre: '', dni: '', correo: '', telefono: '', fecha_nacimiento: '', domicilio: '',
                    localidad: '', anio_cohorte: new Date().getFullYear(), carreras: [] })
const errores = ref({})
const enviando = ref(false)
const listo = ref(null) // dni de la cuenta creada

async function enviar() {
  errores.value = {}
  enviando.value = true
  try {
    const r = await publicoApi.inscribir(datos.value)
    // Queda con la sesión iniciada: el botón lo lleva directo a su panel
    try { localStorage.setItem('ifdc_token_estudiante', r.token) } catch { /* modo privado */ }
    listo.value = r.dni
    window.scrollTo({ top: 0, behavior: 'smooth' })
  } catch (e) {
    errores.value = e instanceof ErrorApi && e.status === 422 ? e.campos : { general: e.message }
  } finally {
    enviando.value = false
  }
}
</script>

<template>
  <div v-if="listo" class="card card-sm">
    <div class="bienvenida">
      <div class="bienvenida-icon">🎉</div>
      <h2 class="card-title">¡Inscripción enviada!</h2>
      <p class="text-sm text-muted">Secretaría va a revisar tus datos. Podés seguir el estado desde tu panel.</p>
    </div>
    <div class="credencial">
      <div class="credencial-titulo">📋 Tus datos para ingresar</div>
      <div class="credencial-fila"><span>Usuario (tu DNI)</span><b>{{ listo }}</b></div>
      <div class="credencial-fila"><span>Contraseña inicial (también tu DNI)</span><b>{{ listo }}</b></div>
    </div>
    <div class="alert alert-warn" style="margin-bottom: 20px"><span>⚠</span><span>Anotá estos datos: los vas a necesitar para ingresar.</span></div>
    <button class="btn btn-primary btn-full" @click="router.push({ name: 'alumno-materias' })">Ir a mi panel →</button>
  </div>

  <template v-else>
    <div class="page-hero">
      <h1>Inscripción de ingresantes</h1>
      <p>Completá tus datos. Después Secretaría revisa la inscripción y TIC te da de alta en la plataforma.</p>
    </div>
    <div class="alert alert-info" style="margin-bottom: 16px">
      <span>ℹ</span><span>¿Ya te inscribiste? <RouterLink :to="{ name: 'ingresar-estudiante' }">Ingresá con tu DNI</RouterLink> para ver el estado o corregir tus datos.</span>
    </div>
    <div class="card">
      <FormInscripcion v-model="datos" :errores="errores" :enviando="enviando" @enviar="enviar" />
    </div>
  </template>
</template>

<style scoped>
.bienvenida { text-align: center; padding: 16px 0 8px; }
.bienvenida-icon { font-size: 56px; margin-bottom: 12px; }
.credencial { background: var(--primary-light); border: 2px solid var(--primary); border-radius: var(--radius); padding: 18px 22px; margin: 20px 0; }
.credencial-titulo { font-size: 13px; font-weight: 700; text-transform: uppercase; letter-spacing: .05em; margin-bottom: 10px; }
.credencial-fila { display: flex; justify-content: space-between; padding: 8px 0; border-bottom: 1px solid var(--border); }
.credencial-fila:last-child { border-bottom: none; }
.credencial-fila b { color: var(--primary); font-size: 17px; }
</style>
