<script setup>
import { computed } from 'vue'
import { useRoute } from 'vue-router'
import { haySesion } from './api/cliente'
import { PANELES } from './api/paneles'

const route = useRoute()
const panel = computed(() => PANELES[route.meta.rol] ?? PANELES.secretaria)
// Se recalcula al cambiar de pantalla (el router ya fijó el rol en el cliente)
const conSesion = computed(() => route.matched.length > 0 && (route.meta.publico || haySesion()))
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
        <a v-else class="btn btn-secondary" :href="panel.salir || panel.inicio">{{ panel.volver }}</a>
      </nav>
    </div>
  </header>

  <main>
    <div v-if="!conSesion" class="card card-sm">
      <div class="alert alert-warn">
        <span>⚠</span>
        <span>Sesión no iniciada.
          <a :href="panel.inicio" style="color: var(--warn); font-weight: 700">Ingresá desde el panel de {{ panel.nombre }}.</a>
        </span>
      </div>
    </div>
    <RouterView v-else />
  </main>
</template>
