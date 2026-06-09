<script setup>
import { ref, onMounted } from 'vue'
import { useAuthStore } from '../stores/auth'
import { useNotificationStore } from '../stores/notification'

const authStore = useAuthStore()
const notificationStore = useNotificationStore()

const orders = ref([])
const filteredOrders = ref([])
const searchQuery = ref('')
const directionQuery = ref('')
const selectedStatus = ref('open')
const loading = ref(false)
const applyingOrderId = ref(null)
const currentPage = ref(1)
const perPage = ref(10)
const pagination = ref({})
const modalVisible = ref(false)
const creatingOrder = ref(false)
const newOrder = ref({
  title: '',
  description: '',
  direction: '',
  budget: '',
  deadline: '',
})

const getTomorrowDateInputValue = () => {
  const tomorrow = new Date()
  tomorrow.setDate(tomorrow.getDate() + 1)
  tomorrow.setHours(0, 0, 0, 0)

  const year = tomorrow.getFullYear()
  const month = String(tomorrow.getMonth() + 1).padStart(2, '0')
  const day = String(tomorrow.getDate()).padStart(2, '0')

  return `${year}-${month}-${day}`
}

const canApplyToOrder = (order) => {
  if (!order) return false
  if (order.client?.id === authStore.user?.id) return false
  return order.status === 'open'
}

const applyButtonLabel = (order) => {
  if (!order) return 'Откликнуться на заказ'
  if (order.client?.id === authStore.user?.id) return 'Это ваш заказ'
  if (order.status !== 'open') return 'Отклик недоступен'
  return 'Откликнуться на заказ'
}

const statusOptions = [
  { value: 'open', label: 'Открытые' },
  { value: 'applied', label: 'Отклики' },
  { value: 'in_progress', label: 'В работе' },
  { value: 'completed', label: 'Завершенные' },
]

const directionLabels = {
  design: 'Дизайн',
  development: 'Разработка',
  programming: 'Программирование',
  marketing: 'Маркетинг',
  copywriting: 'Копирайтинг',
  translation: 'Переводы',
  analytics: 'Аналитика',
  education: 'Обучение',
}

const formatDirection = (direction) => {
  if (!direction) return 'Не указано'

  const normalized = String(direction).trim().toLowerCase()
  return directionLabels[normalized] || direction
}

const formatOrderDeadline = (value) => {
  if (!value) return 'Без срока'

  const datePart = String(value).split('T')[0]
  const [year, month, day] = datePart.split('-').map(Number)
  const date = year && month && day
    ? new Date(year, month - 1, day)
    : new Date(value)

  if (Number.isNaN(date.getTime())) return value

  return date.toLocaleDateString('ru-RU', {
    day: 'numeric',
    month: 'long',
    year: 'numeric',
  })
}

onMounted(async () => {
  await loadOrders()
})

const loadOrders = async () => {
  loading.value = true
  try {
    const params = new URLSearchParams()
    if (searchQuery.value) params.append('search', searchQuery.value)
    if (directionQuery.value) params.append('direction', directionQuery.value)
    if (selectedStatus.value) params.append('status', selectedStatus.value)
    params.append('page', currentPage.value)
    params.append('per_page', perPage.value)

    const response = await fetch(`/api/orders?${params}`, {
      headers: {
        Authorization: `Bearer ${authStore.token}`,
      },
    })

    if (!response.ok) {
      throw new Error('Не удалось загрузить заказы')
    }

    const data = await response.json()
    orders.value = data.data || []
    pagination.value = data.pagination || {}
    filteredOrders.value = orders.value
  } catch (error) {
    notificationStore.error('Не удалось загрузить каталог')
  } finally {
    loading.value = false
  }
}

const filterOrders = () => {
  currentPage.value = 1
  loadOrders()
}


const resetNewOrder = () => {
  newOrder.value = {
    title: '',
    description: '',
    direction: '',
    budget: '',
    deadline: '',
  }
}

const closeModal = () => {
  modalVisible.value = false
  resetNewOrder()
}

const validateNewOrder = () => {
  const title = newOrder.value.title.trim()
  const description = newOrder.value.description.trim()
  const direction = newOrder.value.direction.trim()
  const budget = Number(newOrder.value.budget)
  const today = new Date()
  today.setHours(0, 0, 0, 0)

  if (title.length < 3) {
    notificationStore.error('Заголовок должен быть не короче 3 символов')
    return false
  }

  if (title.length > 255) {
    notificationStore.error('Заголовок должен быть не длиннее 255 символов')
    return false
  }

  if (description.length < 20) {
    notificationStore.error('Описание должно быть не короче 20 символов')
    return false
  }

  if (description.length > 5000) {
    notificationStore.error('Описание должно быть не длиннее 5000 символов')
    return false
  }

  if (direction.length > 255) {
    notificationStore.error('Направление должно быть не длиннее 255 символов')
    return false
  }

  if (!Number.isFinite(budget) || budget < 1 || budget > 10000000) {
    notificationStore.error('Бюджет должен быть от 1 до 10 000 000 ₽')
    return false
  }

  if (newOrder.value.deadline) {
    const deadline = new Date(newOrder.value.deadline)
    deadline.setHours(0, 0, 0, 0)
    if (Number.isNaN(deadline.getTime()) || deadline <= today) {
      notificationStore.error('Дедлайн должен быть не раньше завтрашнего дня')
      return false
    }
  }

  newOrder.value = {
    title,
    description,
    direction,
    budget,
    deadline: newOrder.value.deadline,
  }

  return true
}

const createOrder = async () => {
  if (!validateNewOrder()) {
    return
  }

  creatingOrder.value = true

  try {
    const response = await fetch('/api/orders', {
      method: 'POST',
      headers: {
        'Content-Type': 'application/json',
        Authorization: `Bearer ${authStore.token}`,
      },
      body: JSON.stringify(newOrder.value),
    })

    if (!response.ok) {
      const errorData = await response.json().catch(() => null)
      notificationStore.error(errorData?.error || 'Не удалось создать заказ')
      return
    }

    const createdOrder = await response.json()
    orders.value.unshift(createdOrder)
    filterOrders()
    closeModal()
    notificationStore.success('Заказ успешно создан')
  } catch (error) {
    notificationStore.error('Не удалось создать заказ')
  } finally {
    creatingOrder.value = false
  }
}

const applyToOrder = async (order) => {
  if (!order?.id) {
    notificationStore.error('Заказ ещё не доступен для отклика')
    return
  }

  if (!canApplyToOrder(order)) {
    notificationStore.error(order.client?.id === authStore.user?.id ? 'Вы не можете откликнуться на свой заказ' : 'Отклик на этот заказ недоступен')
    return
  }

  applyingOrderId.value = order.id

  try {
    const response = await fetch('/api/order-applications', {
      method: 'POST',
      headers: {
        'Content-Type': 'application/json',
        Authorization: `Bearer ${authStore.token}`,
      },
      body: JSON.stringify({ order_id: order.id }),
    })

    const data = await response.json()

    if (!response.ok) {
      notificationStore.error(data.error || data.message || 'Не удалось откликнуться на заказ')
      return
    }

    notificationStore.success('Отклик отправлен')
    order.status = 'applied'
  } catch (error) {
    notificationStore.error('Ошибка отклика: ' + error.message)
  } finally {
    applyingOrderId.value = null
  }
}

const selectStatus = (status) => {
  selectedStatus.value = status
  currentPage.value = 1
  loadOrders()
}

const changePage = (page) => {
  if (page >= 1 && page <= (pagination.value.last_page || 1)) {
    currentPage.value = page
    loadOrders()
  }
}

const generatePages = () => {
  const pages = []
  const lastPage = pagination.value.last_page || 1
  const current = currentPage.value
  const maxVisible = 5
  
  let start = Math.max(1, current - Math.floor(maxVisible / 2))
  let end = Math.min(lastPage, start + maxVisible - 1)
  
  if (end - start < maxVisible - 1) {
    start = Math.max(1, end - maxVisible + 1)
  }
  
  for (let i = start; i <= end; i++) {
    pages.push(i)
  }
  
  return pages
}
</script>

<template>
  <div class="catalog-page">
    <h1>Каталог заказов</h1>
    <p class="catalog-description">
      Ищите заказы по направлению, названию или заказчику. Используйте фильтр статуса и направления, чтобы найти подходящие задачи.
    </p>

    <div class="catalog-actions-row">
      <button class="btn-create" @click="modalVisible = true">Создать заказ</button>
    </div>

    <div v-if="modalVisible" class="modal-overlay" @click.self="closeModal">
      <div class="modal-window">
        <h2>Новый заказ</h2>
        <label>
          Заголовок
          <input v-model="newOrder.title" type="text" minlength="3" maxlength="255" required />
        </label>
        <label>
          Описание
          <textarea v-model="newOrder.description" minlength="20" maxlength="5000" required></textarea>
        </label>
        <label>
          Направление
          <input v-model="newOrder.direction" type="text" maxlength="255" />
        </label>
        <label>
          Бюджет
          <input v-model="newOrder.budget" type="number" min="1" max="10000000" step="0.01" required />
        </label>
        <label>
          Дедлайн
          <input v-model="newOrder.deadline" type="date" :min="getTomorrowDateInputValue()" />
        </label>
        <div class="modal-actions">
          <button class="btn btn-secondary" type="button" @click="closeModal">Отмена</button>
          <button class="btn btn-primary" type="button" @click="createOrder" :disabled="creatingOrder">
            {{ creatingOrder ? 'Создание...' : 'Создать' }}
          </button>
        </div>
      </div>
    </div>

    <div class="filters-row">
      <div class="search-row">
        <label class="search-label">
          Поиск
          <input
            type="text"
            v-model="searchQuery"
            @input="filterOrders"
            class="search-input"
            placeholder="Название, описание или заказчик"
          />
        </label>
        <label class="search-label">
          Направление
          <input
            type="text"
            v-model="directionQuery"
            @input="filterOrders"
            class="search-input"
            placeholder="Введите направление"
          />
        </label>
      </div>

      <div class="filter-tabs">
        <button
          v-for="status in statusOptions"
          :key="status.value"
          :class="{ active: selectedStatus === status.value }"
          @click="selectStatus(status.value)"
        >
          {{ status.label }}
        </button>
      </div>
    </div>

    <div v-if="loading" class="loading">Загрузка каталога...</div>

    <div v-else class="orders-list">
      <div v-if="filteredOrders.length === 0" class="no-orders">
        Заказы не найдены по выбранным фильтрам.
      </div>

      <div
        v-for="order in orders"
        :key="order.id"
        class="order-card"
      >
        <h3>{{ order.title }}</h3>
        <p class="description">{{ order.description }}</p>
        <div class="order-client-row">
          <p class="order-client">Заказчик: {{ order.client?.name || 'Не указан' }}</p>
          <router-link 
            v-if="order.client?.id" 
            :to="`/user/${order.client.id}`" 
            class="btn-view-profile"
          >
            Профиль
          </router-link>
        </div>
        <p class="order-direction">Направление: {{ formatDirection(order.direction) }}</p>
        <div class="order-meta">
          <span class="budget">{{ $formatCurrency(order.budget) }}</span>
          <span class="deadline">{{ formatOrderDeadline(order.deadline) }}</span>
        </div>
        <button class="btn-apply" @click="applyToOrder(order)" :disabled="applyingOrderId === order.id || !canApplyToOrder(order)">
          {{ applyingOrderId === order.id ? 'Откликаюсь...' : applyButtonLabel(order) }}
        </button>
      </div>

      <!-- Pagination -->
      <div v-if="pagination.last_page && pagination.last_page > 1" class="pagination-container">
        <button 
          @click="changePage(1)" 
          :disabled="currentPage === 1"
          class="pagination-btn pagination-first"
        >
          ← Первая
        </button>
        <button 
          @click="changePage(currentPage - 1)" 
          :disabled="currentPage === 1"
          class="pagination-btn pagination-prev"
        >
          ← Пред
        </button>
        
        <div class="pagination-pages">
          <button 
            v-for="page in generatePages()" 
            :key="page"
            @click="changePage(page)"
            :class="{ active: currentPage === page }"
            class="pagination-btn pagination-page"
          >
            {{ page }}
          </button>
        </div>

        <button 
          @click="changePage(currentPage + 1)" 
          :disabled="currentPage === pagination.last_page"
          class="pagination-btn pagination-next"
        >
          Далее →
        </button>
        <button 
          @click="changePage(pagination.last_page)" 
          :disabled="currentPage === pagination.last_page"
          class="pagination-btn pagination-last"
        >
          Последняя →
        </button>
      </div>
    </div>
  </div>
</template>

<style scoped>
.catalog-page {
  max-width: 980px;
  color: var(--text);
}

.catalog-page h1 {
  margin-bottom: 0.5rem;
  color: var(--text);
}

.catalog-description {
  margin-bottom: 1.75rem;
  color: var(--text-muted);
}

.filters-row {
  display: grid;
  gap: 1rem;
  margin-bottom: 1.5rem;
}

.search-row {
  display: flex;
  flex-wrap: wrap;
  gap: 1rem;
}

.search-label {
  display: flex;
  flex-direction: column;
  gap: 0.4rem;
  flex: 1;
  min-width: 240px;
  color: var(--text-muted);
  font-size: 0.95rem;
}

.search-input {
  padding: 0.85rem 1rem;
  border: 1px solid var(--border);
  border-radius: 16px;
  background: var(--surface);
  color: var(--text);
}

.filter-tabs {
  display: flex;
  gap: 0.5rem;
  flex-wrap: wrap;
}

.filter-tabs button {
  padding: 0.65rem 1rem;
  border: 1px solid var(--border);
  background: var(--surface);
  border-radius: 14px;
  color: var(--text);
  cursor: pointer;
  transition: all 0.2s ease;
}

.filter-tabs button.active {
  background: var(--surface-light);
  color: var(--text);
  border-color: transparent;
}

.btn-create {
  margin-bottom: 1rem;
  padding: 0.9rem 1.4rem;
  border: none;
  border-radius: 14px;
  background: var(--accent);
  color: var(--bg);
  cursor: pointer;
  font-weight: 600;
  font-size: 1rem;
  transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
  box-shadow: 0 4px 12px rgba(217, 223, 231, 0.25);
  position: relative;
  overflow: hidden;
}

.btn-create:hover {
  transform: translateY(-2px);
  box-shadow: 0 6px 20px rgba(217, 223, 231, 0.4);
}

.btn-create:active {
  transform: translateY(0);
}

.btn-create:focus {
  outline: 2px solid var(--accent);
  outline-offset: 2px;
}

.btn-create:disabled {
  opacity: 0.6;
  cursor: not-allowed;
  transform: none;
}

.modal-overlay {
  position: fixed;
  inset: 0;
  background: rgba(15, 23, 42, 0.6);
  display: flex;
  justify-content: center;
  align-items: center;
  padding: 1.5rem;
  z-index: 20;
}

.modal-window {
  width: min(560px, 100%);
  background: var(--surface);
  border-radius: 24px;
  padding: 1.75rem;
  box-shadow: var(--shadow);
}

.modal-window h2 {
  margin-top: 0;
  margin-bottom: 1rem;
}

.modal-window label {
  display: block;
  margin-bottom: 1rem;
  color: var(--text);
}

.modal-window input,
.modal-window textarea {
  width: 100%;
  margin-top: 0.5rem;
  padding: 0.85rem 1rem;
  border-radius: 16px;
  border: 1px solid var(--border);
  background: var(--bg);
  color: var(--text);
}

.modal-window textarea {
  min-height: 120px;
}

.modal-actions {
  display: flex;
  justify-content: flex-end;
  gap: 0.75rem;
  margin-top: 1.5rem;
}

.modal-actions .btn {
  padding: 0.85rem 1.3rem;
  border: none;
  border-radius: 12px;
  font-weight: 600;
  cursor: pointer;
  transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
  position: relative;
  overflow: hidden;
  min-width: 100px;
}

.modal-actions .btn:hover:not(:disabled) {
  transform: translateY(-2px);
}

.modal-actions .btn:active:not(:disabled) {
  transform: translateY(0);
}

.modal-actions .btn:focus {
  outline: 2px solid currentColor;
  outline-offset: 2px;
}

.modal-actions .btn:disabled {
  opacity: 0.6;
  cursor: not-allowed;
  transform: none;
}

.modal-actions .btn-primary {
  background: var(--accent);
  color: var(--bg);
  box-shadow: 0 4px 12px rgba(217, 223, 231, 0.25);
}

.modal-actions .btn-primary:hover:not(:disabled) {
  box-shadow: 0 6px 20px rgba(217, 223, 231, 0.4);
}

.modal-actions .btn-secondary {
  background: var(--surface-light);
  color: var(--text);
  border: 1px solid var(--border);
}

.modal-actions .btn-secondary:hover:not(:disabled) {
  background: var(--surface);
  border-color: var(--accent);
}

.order-card {
  background: var(--surface);
  padding: 1.75rem;
  border-radius: 20px;
  box-shadow: var(--shadow);
  transition: transform 0.2s ease;
  border: 1px solid rgba(148, 163, 184, 0.15);
}

.order-card:hover {
  transform: translateY(-2px);
}

.order-card h3 {
  margin: 0 0 0.75rem;
  color: var(--text);
}

.description,
.order-client,
.order-direction {
  margin: 0.5rem 0;
  color: var(--text-muted);
}

.order-client-row {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 0.75rem;
  margin: 0.5rem 0;
}

.order-client-row .order-client {
  margin: 0;
  flex: 1;
}

.btn-view-profile {
  padding: 0.5rem 0.95rem;
  font-size: 0.85rem;
  font-weight: 600;
  background: var(--accent);
  color: var(--bg);
  border-radius: 10px;
  text-decoration: none;
  white-space: nowrap;
  transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
  box-shadow: 0 2px 8px rgba(217, 223, 231, 0.15);
  display: inline-block;
}

.btn-view-profile:hover {
  transform: translateY(-1px);
  box-shadow: 0 4px 12px rgba(217, 223, 231, 0.3);
}

.btn-view-profile:active {
  transform: translateY(0);
}

.btn-view-profile:focus {
  outline: 2px solid var(--accent);
  outline-offset: 2px;
}

.order-meta {
  display: flex;
  gap: 1rem;
  margin-top: 1rem;
  flex-wrap: wrap;
  color: var(--text-muted);
}

.budget {
  font-weight: 600;
  color: var(--accent);
}

.btn-apply {
  margin-top: 1rem;
  padding: 0.85rem 1.2rem;
  border: none;
  border-radius: 12px;
  background: var(--accent);
  color: var(--bg);
  cursor: pointer;
  font-weight: 600;
  width: 100%;
  transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
  box-shadow: 0 4px 12px rgba(217, 223, 231, 0.2);
  position: relative;
  overflow: hidden;
}

.btn-apply:hover:not(:disabled) {
  transform: translateY(-2px);
  box-shadow: 0 6px 20px rgba(217, 223, 231, 0.35);
}

.btn-apply:active:not(:disabled) {
  transform: translateY(0);
}

.btn-apply:focus {
  outline: 2px solid var(--accent);
  outline-offset: 2px;
}

.btn-apply:disabled {
  opacity: 0.6;
  cursor: not-allowed;
  transform: none;
}

.loading,
.no-orders {
  text-align: center;
  color: var(--text-muted);
}

.pagination-container {
  display: flex;
  align-items: center;
  justify-content: center;
  gap: 0.5rem;
  margin-top: 2rem;
  padding-top: 2rem;
  border-top: 1px solid var(--border);
  flex-wrap: wrap;
}

.pagination-btn {
  padding: 0.65rem 0.9rem;
  border: 1px solid var(--border);
  background: var(--surface);
  color: var(--text);
  border-radius: 8px;
  cursor: pointer;
  font-weight: 500;
  font-size: 0.9rem;
  transition: all 0.2s ease;
}

.pagination-btn:hover:not(:disabled) {
  background: var(--surface-light);
  border-color: var(--accent);
  color: var(--accent);
}

.pagination-btn:disabled {
  opacity: 0.5;
  cursor: not-allowed;
}

.pagination-btn.active {
  background: var(--accent);
  color: var(--bg);
  border-color: var(--accent);
  font-weight: 600;
}

.pagination-first,
.pagination-last {
  display: none;
}

.pagination-pages {
  display: flex;
  gap: 0.25rem;
}

.pagination-page {
  min-width: 2.5rem;
  text-align: center;
}

@media (max-width: 768px) {
  .pagination-container {
    gap: 0.25rem;
  }

  .pagination-btn {
    padding: 0.5rem 0.7rem;
    font-size: 0.8rem;
  }

  .pagination-first,
  .pagination-last {
    display: none;
  }
}
</style>
