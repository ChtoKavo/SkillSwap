import { formatCurrency as _formatCurrency } from '../utils/formatCurrency'

export default {
  install(app) {
    app.config.globalProperties.$formatCurrency = (v) => _formatCurrency(v)
    app.provide('formatCurrency', (v) => _formatCurrency(v))
  }
}
