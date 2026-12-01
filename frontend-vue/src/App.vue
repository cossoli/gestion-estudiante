<script setup>
import { computed } from 'vue'
import { useRoute } from 'vue-router'
import { PANELES, rutaSalir } from './api/paneles'

// Logo servido por el nginx del sitio (no se empaqueta con Vite)
const LOGO = '/assets/logo-320.png'
const route = useRoute()
const panel = computed(() => PANELES[route.meta.rol] ?? PANELES.secretaria)
// El router ya manda a iniciar sesión si falta el token; acá solo se espera a que resuelva la ruta
const lista = computed(() => route.matched.length > 0)

// En el menú principal: si el alumno tiene la sesión iniciada, accesos directos a su panel
const alumnoConSesion = computed(() => {
  void route.fullPath // se vuelve a evaluar al cambiar de pantalla
  try { return !!localStorage.getItem('ifdc_token_estudiante') } catch { return false }
})
</script>

<template>
  <header>
    <div class="header-inner">
      <RouterLink :to="{ name: 'inicio' }" class="header-brand" style="text-decoration: none; color: inherit">
        <div class="header-logo">
          <img :src="LOGO" alt="Logo IFDC" style="width: 100%; height: 100%; object-fit: contain">
        </div>
        <div>
          <div class="header-title">IFDC Río Colorado</div>
          <div class="header-subtitle">
            <template v-if="$route.meta.menuPrincipal">Sistema de Gestión Académica</template>
            <template v-else>{{ panel.nombre }} — {{ $route.meta.titulo || '' }}</template>
          </div>
        </div>
      </RouterLink>
      <nav class="header-nav">
        <template v-if="$route.meta.menuPrincipal">
          <template v-if="alumnoConSesion">
            <RouterLink class="btn btn-secondary" to="/alumno">Mi panel</RouterLink>
            <RouterLink class="btn btn-secondary" :to="rutaSalir('estudiante')">Salir</RouterLink>
          </template>
        </template>
        <RouterLink v-else-if="$route.meta.publico" class="btn btn-secondary" :to="{ name: 'inicio' }">← Menú principal</RouterLink>
        <template v-else-if="$route.meta.inicioPanel">
          <RouterLink class="btn btn-secondary" :to="rutaSalir($route.meta.rol)">Salir</RouterLink>
          <RouterLink class="btn btn-secondary" :to="{ name: 'inicio' }">Menú</RouterLink>
        </template>
        <RouterLink v-else class="btn btn-secondary" :to="panel.volverA">{{ panel.volver }}</RouterLink>
      </nav>
    </div>
  </header>

  <main>
    <!-- key: cambiar de panel (p. ej. /ingresar/tic → /ingresar/docente) vuelve a montar la pantalla -->
    <RouterView v-if="lista" :key="$route.matched[0].path" />
  </main>

  <footer class="pie-sitio">
    <div class="pie-sitio-inner">
      <span><strong>IFDC Río Colorado</strong> · Sistema de Gestión Académica</span>
      <span>Ministerio de Educación y DD.HH. de Río Negro</span>
    </div>
  </footer>
</template>
