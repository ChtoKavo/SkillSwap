import { createApp } from 'vue'
import { createPinia } from 'pinia'
import router from './router'
import App from './App.vue'
import formatCurrencyPlugin from './plugins/formatCurrencyPlugin'

const app = createApp(App)

app.use(createPinia())
app.use(router)
app.use(formatCurrencyPlugin)

app.mount('#app')
