<script setup>
import { haySesion } from './api/cliente'

const conSesion = haySesion()
</script>

<template>
  <header>
    <div class="header-inner">
      <div class="header-brand">
        <div class="header-logo">I</div>
        <div>
          <div class="header-title">IFDC Río Colorado</div>
          <div class="header-subtitle">Secretaría — {{ $route.meta.titulo || '' }}</div>
        </div>
      </div>
      <nav class="header-nav">
        <a class="btn btn-secondary" href="/secretaria/">← Panel Secretaría</a>
      </nav>
    </div>
  </header>

  <main>
    <div v-if="!conSesion" class="card card-sm">
      <div class="alert alert-warn">
        <span>⚠</span>
        <span>Sesión no iniciada.
          <a href="/secretaria/" style="color: var(--warn); font-weight: 700">Ingresá desde el panel de Secretaría.</a>
        </span>
      </div>
    </div>
    <RouterView v-else />
  </main>
</template>
