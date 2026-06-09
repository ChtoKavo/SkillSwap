<script setup>
import { ref, onMounted, computed } from 'vue'
import { formatCurrency } from '../../utils/formatCurrency'
import { useAuthStore } from '../../stores/auth'
import { useNotificationStore } from '../../stores/notification'

const authStore = useAuthStore()
const notificationStore = useNotificationStore()

const orders = ref([])
const filteredOrders = ref([])
const filterCategory = ref('open')
const searchQuery = ref('')
const directionQuery = ref('')
const loading = ref(false)

const categories = ['open', 'applied', 'in_progress', 'completed']
const categoryLabels = {
  open: 'Открытые',
  applied: 'Есть отклики',
  in_progress: 'В работе',
  completed: 'Завершённые',
}

onMounted(async () => {
  await loadOrders()
})

const loadOrders = async () => {
  loading.value = true
  try {
    const response = await fetch('/api/freelancer/orders', {
      headers: {
        Authorization: `Bearer ${authStore.token}`,
      },
    })

    if (response.ok) {
      orders.value = await response.json()
      filterOrders()
    }
  } catch (error) {
    notificationStore.error('Не удалось загрузить заказы')
  } finally {
    loading.value = false
  }
}

const filterOrders = () => {
  const query = searchQuery.value.toLowerCase().trim()
  const direction = directionQuery.value.toLowerCase().trim()

  filteredOrders.value = orders.value.filter((order) => {
    const byCategory =
      filterCategory.value === 'open'
        ? order.status === 'open'
        : filterCategory.value === 'applied'
        ? order.status === 'applied'
        : filterCategory.value === 'in_progress'
        ? order.status === 'in_progress'
        : filterCategory.value === 'completed'
        ? order.status === 'completed'
        : true

    const matchesQuery = !query ||
      order.title.toLowerCase().includes(query) ||
      order.description.toLowerCase().includes(query) ||
      (order.client?.name || '').toLowerCase().includes(query)

    const matchesDirection = !direction ||
      (order.direction || '').toLowerCase().includes(direction)

    return byCategory && matchesQuery && matchesDirection
  })
}

const watchFilter = (newVal) => {
  filterCategory.value = newVal
  filterOrders()
}
</script>

<template>
  <div class="orders">
    <h1>Каталог заказов</h1>

    <div class="filters-row">
      <div class="search-row">
        <label class="search-label">
          Поиск по имени или заголовку
          <input type="text" v-model="searchQuery" @input="filterOrders" class="search-input" placeholder="Введите имя клиента или текст заявки" />
        </label>
        <label class="search-label">
          Направление
          <input type="text" v-model="directionQuery" @input="filterOrders" class="search-input" placeholder="Введите направление" />
        </label>
      </div>
      <div class="filter-tabs">
        <button
          v-for="cat in categories"
          :key="cat"
          :class="{ active: filterCategory === cat }"
          @click="watchFilter(cat)"
        >
          {{ categoryLabels[cat] || cat }}
        </button>
      </div>
    </div>

    <div v-if="loading" class="loading">Загрузка...</div>

    <div v-else class="orders-list">
      <div
        v-for="order in filteredOrders"
        :key="order.id"
        class="order-card"
      >
        <h3>{{ order.title }}</h3>
        <p class="description">{{ order.description }}</p>
        <p class="order-client">Клиент: {{ order.client?.name || 'Не указан' }}</p>
        <p class="order-direction">Направление: {{ order.direction || 'Не указано' }}</p>
        <div class="order-meta">
          <span class="budget">{{ $formatCurrency(order.budget) }}</span>
          <span class="deadline">{{ order.deadline }}</span>
        </div>
        <button class="btn-apply">Откликнуться на заказ</button>
      </div>

      <div v-if="filteredOrders.length === 0" class="no-orders">
        Заказов в этой категории нет
      </div>
    </div>
  </div>
</template>

<style scoped>
.orders {
  max-width: 900px;
}

.orders h1 {
  margin-bottom: 2rem;
  color: #333;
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
  min-width: 220px;
  color: #4b5563;
  font-size: 0.95rem;
}

.search-input {
  padding: 0.75rem 1rem;
  border: 1px solid #d1d5db;
  border-radius: 10px;
  background: #ffffff;
  color: #111827;
}

.filter-tabs {
  display: flex;
  gap: 0.5rem;
  margin-bottom: 0;
  flex-wrap: wrap;
}

.filter-tabs button {
  padding: 0.5rem 1rem;
  border: 1px solid #ddd;
  background: white;
  border-radius: 4px;
  cursor: pointer;
  transition: all 0.3s;
  text-transform: capitalize;
}

.filter-tabs button.active {
  background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
  color: white;
  border-color: transparent;
}

.filter-tabs button:hover {
  border-color: #667eea;
}

.loading {
  text-align: center;
  padding: 2rem;
  color: #666;
}

.orders-list {
  display: grid;
  gap: 1rem;
}

.order-card {
  background: white;
  padding: 1.5rem;
  border-radius: 8px;
  box-shadow: 0 2px 4px rgba(0, 0, 0, 0.1);
  transition: box-shadow 0.3s;
}

.order-card:hover {
  box-shadow: 0 4px 8px rgba(0, 0, 0, 0.15);
}

.order-card h3 {
  margin: 0 0 0.5rem;
  color: #333;
}

.description {
  color: #666;
  margin: 0.5rem 0 1rem;
  line-height: 1.5;
}

.order-meta {
  display: flex;
  gap: 1rem;
  margin-bottom: 1rem;
  font-size: 0.9rem;
}

.order-client,
.order-direction {
  margin: 0.35rem 0;
  color: #4b5563;
  font-size: 0.95rem;
}

.budget {
  color: #667eea;
  font-weight: 600;
}

.deadline {
  color: #999;
}

.btn-apply {
  padding: 0.5rem 1rem;
  background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
  color: white;
  border: none;
  border-radius: 4px;
  cursor: pointer;
  transition: transform 0.2s;
}

.btn-apply:hover {
  transform: translateY(-2px);
}

.no-orders {
  text-align: center;
  padding: 2rem;
  color: #999;
}
</style>
