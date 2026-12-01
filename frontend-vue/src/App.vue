<script setup>
import { computed } from 'vue'
import { useRoute } from 'vue-router'
import { PANELES, rutaSalir } from './api/paneles'

const route = useRoute()
const panel = computed(() => PANELES[route.meta.rol] ?? PANELES.secretaria)
// El router ya manda a iniciar sesión si falta el token; acá solo se espera a que resuelva la ruta
const lista = computed(() => route.matched.length > 0)
</script>

<template>
  <header>
    <div class="header-inner">
      <div class="header-brand">
        <div class="header-logo">I</div>
        <div>
          <div class="header-title">IFDC Río Colorado</div>
          <div class="header-subtitle">{{ panel.nombre }} — {{ $route.meta.titulo || '' }}</div>
        </div>
      </div>
      <nav class="header-nav">
        <a v-if="$route.meta.publico" class="btn btn-secondary" href="/inicio/">← Menú principal</a>
        <template v-else-if="$route.meta.inicioPanel">
          <RouterLink class="btn btn-secondary" :to="rutaSalir($route.meta.rol)">Salir</RouterLink>
          <a class="btn btn-secondary" href="/inicio/">Menú</a>
        </template>
        <RouterLink v-else class="btn btn-secondary" :to="panel.volverA">{{ panel.volver }}</RouterLink>
      </nav>
    </div>
  </header>

  <main>
    <!-- key: cambiar de panel (p. ej. /ingresar/tic → /ingresar/docente) vuelve a montar la pantalla -->
    <RouterView v-if="lista" :key="$route.matched[0].path" />
  </main>
</template>
