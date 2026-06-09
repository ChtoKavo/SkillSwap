export function formatCurrency(v) {
  if (v === null || v === undefined || v === '') return '—'
  const num = Number(v)
  if (Number.isNaN(num)) return String(v)
  return num.toLocaleString('ru-RU') + ' ₽'
}
