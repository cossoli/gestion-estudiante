<script setup>
import Pestanas from '../../components/Pestanas.vue'
// Marco del panel TIC: pestañas que son rutas hijas (/tic/ingresantes, /tic/estudiantes, ...)
const PESTANAS = [
  { a: 'tic-ingresantes', texto: 'Carga en plataforma' },
  { a: 'tic-estudiantes', texto: 'Estudiantes' },
  { a: 'tic-materias', texto: 'Materias nuevas' },
  { a: 'tic-inscriptos', texto: 'Inscriptos por materia' },
  { a: 'tic-recursos', texto: 'Recursos y reservas' },
  { a: 'tic-cuentas', texto: 'Contraseñas y backup' },
]
</script>

<template>
  <div class="panel-tic">
    <Pestanas :pestanas="PESTANAS" />
    <RouterView />
  </div>
</template>

<style>
/* Comunes a todas las pestañas de TIC */
.panel-tic .contador { margin: 0; display: flex; flex-direction: column; }
.panel-tic .contador b { font-size: 28px; }
.panel-tic .contador span { font-size: 13px; color: var(--text-3); }
.panel-tic .contador.pendientes { background: var(--warn-bg); border-color: #f5dcb0; }
.panel-tic .contador.pendientes b { color: var(--warn); }
.panel-tic .contador.aprobados { background: var(--ok-bg); border-color: #b6e2cf; }
.panel-tic .contador.aprobados b { color: var(--ok); }
.panel-tic .chico, .modal .chico { padding: 5px 10px; font-size: 12px; }
.panel-tic form.card .field { margin-bottom: 12px; }
.panel-tic details summary { cursor: pointer; color: var(--primary); }
</style>
