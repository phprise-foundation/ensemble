import { createApp } from 'vue'
import App from './App.vue'
import { router } from './router.js'
import './styles/main.scss'
import './styles/skeletons.scss'

createApp(App).use(router).mount('#app')
