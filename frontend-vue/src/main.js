import { createApp } from 'vue'
import './assets/impresion.css'
import App from './App.vue'
import router from './router'
import './pwa' // escucha el aviso de instalación desde el arranque

createApp(App).use(router).mount('#app')
