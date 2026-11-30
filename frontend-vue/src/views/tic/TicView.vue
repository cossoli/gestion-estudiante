<script setup>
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
    <nav class="pestanas">
      <RouterLink v-for="p in PESTANAS" :key="p.a" :to="{ name: p.a }" class="pestana">{{ p.texto }}</RouterLink>
    </nav>
    <RouterView />
  </div>
</template>

<style scoped>
.pestanas { display: flex; gap: 4px; flex-wrap: wrap; border-bottom: 2px solid var(--border); margin-bottom: 20px; }
.pestana {
  padding: 10px 16px; font-weight: 600; font-size: 14px; color: var(--muted, #666); text-decoration: none;
  border-bottom: 3px solid transparent; margin-bottom: -2px;
}
.pestana:hover { color: var(--primary); }
.pestana.router-link-active { color: var(--primary); border-bottom-color: var(--primary); }
</style>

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
