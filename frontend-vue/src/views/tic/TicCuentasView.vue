<script setup>
import { ref } from 'vue'
import { ticApi } from '../../api/cliente'

// Reseteo de contraseñas
const reset = ref({ tipo: 'docente', dni: '', nueva: '', clave_tic: '' })
const resetMsg = ref(null)   // { ok, texto }
const reseteando = ref(false)

async function resetear() {
  resetMsg.value = null
  if (!/^\d{7,8}$/.test(reset.value.dni.trim())) { resetMsg.value = { ok: false, texto: 'Escribí el DNI sin puntos.' }; return }
  if (reset.value.nueva.length < 6) { resetMsg.value = { ok: false, texto: 'La contraseña nueva debe tener al menos 6 caracteres.' }; return }
  reseteando.value = true
  try {
    const r = await ticApi.resetPassword({ ...reset.value, dni: reset.value.dni.trim() })
    resetMsg.value = { ok: true, texto: r.mensaje }
    reset.value = { ...reset.value, dni: '', nueva: '', clave_tic: '' }
  } catch (e) {
    resetMsg.value = { ok: false, texto: e.message }
  } finally {
    reseteando.value = false
  }
}

// Backup
const claveBackup = ref('')
const backupMsg = ref(null)
const generando = ref(false)

async function backup() {
  backupMsg.value = null
  generando.value = true
  try {
    const { blob, nombre } = await ticApi.backup(claveBackup.value)
    const url = URL.createObjectURL(blob)
    const a = Object.assign(document.createElement('a'), { href: url, download: nombre })
    a.click()
    URL.revokeObjectURL(url)
    backupMsg.value = { ok: true, texto: `Backup descargado: ${nombre}. Guardalo en un lugar seguro: tiene datos personales.` }
    claveBackup.value = ''
  } catch (e) {
    backupMsg.value = { ok: false, texto: e.message }
  } finally {
    generando.value = false
  }
}
</script>

<template>
  <div class="grid grid-2" style="gap: 20px; align-items: start">
    <form class="card" @submit.prevent="resetear">
      <h3 class="card-title" style="margin-top: 0">Resetear contraseña</h3>
      <p class="text-sm text-muted">Para un docente o un alumno que no puede ingresar.</p>
      <div class="field">
        <label class="field-label">Tipo de usuario</label>
        <select v-model="reset.tipo"><option value="docente">Docente</option><option value="alumno">Alumno</option></select>
      </div>
      <div class="field"><label class="field-label">DNI</label><input v-model="reset.dni" inputmode="numeric" maxlength="8" placeholder="Sin puntos"></div>
      <div class="field"><label class="field-label">Contraseña nueva</label><input v-model="reset.nueva" type="password" autocomplete="new-password" placeholder="Mínimo 6 caracteres"></div>
      <div class="field"><label class="field-label">Clave de TIC</label><input v-model="reset.clave_tic" type="password" autocomplete="current-password"></div>
      <div v-if="resetMsg" class="alert" :class="resetMsg.ok ? 'alert-ok' : 'alert-error'" style="margin: 12px 0">{{ resetMsg.texto }}</div>
      <button class="btn btn-primary" type="submit" :disabled="reseteando">{{ reseteando ? 'Guardando...' : 'Resetear contraseña' }}</button>
    </form>

    <form class="card" @submit.prevent="backup">
      <h3 class="card-title" style="margin-top: 0">Backup de la base de datos</h3>
      <p class="text-sm text-muted">Descarga una copia completa (.sql) de estudiantes, materias, docentes, mesas y cursadas.</p>
      <div class="field"><label class="field-label">Clave de TIC</label><input v-model="claveBackup" type="password" autocomplete="current-password"></div>
      <div v-if="backupMsg" class="alert" :class="backupMsg.ok ? 'alert-ok' : 'alert-error'" style="margin: 12px 0">{{ backupMsg.texto }}</div>
      <button class="btn btn-primary" type="submit" :disabled="generando || !claveBackup">{{ generando ? 'Generando...' : 'Generar y descargar' }}</button>
    </form>
  </div>
</template>
