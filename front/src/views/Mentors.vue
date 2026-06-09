<script setup>
import { ref, onMounted, computed } from 'vue'
import { useRouter } from 'vue-router'
import { useAuthStore } from '../stores/auth'
import { useNotificationStore } from '../stores/notification'

const router = useRouter()
const authStore = useAuthStore()
const notificationStore = useNotificationStore()

const mentors = ref([])
const searchQuery = ref('')
const activeMentorId = ref(null)
const goalDescription = ref('')
const requestPrice = ref(0)
const requestLoading = ref(false)
const loading = ref(false)
const currentPage = ref(1)
const perPage = ref(12)
const pagination = ref({
  total: 0,
  per_page: 12,
  current_page: 1,
  last_page: 1,
  from: 1,
  to: 0,
})

const filteredMentors = computed(() => {
  const query = searchQuery.value.toLowerCase().trim()

  if (!query) {
    return mentors.value
  }

  return mentors.value.filter((mentor) => {
    const nameMatch = (mentor.name || '').toLowerCase().includes(query)
    const aboutMatch = (mentor.about || '').toLowerCase().includes(query)
    const directionText = getMentorDirections(mentor).join(' ').toLowerCase()
    const directionMatch = directionText.includes(query)

    return nameMatch || aboutMatch || directionMatch
  })
})

const getMentorDirections = (mentor) => {
  const application = mentor.mentorApplications?.[0]
  return Array.isArray(application?.categories)
    ? application.categories.filter((direction) => String(direction).trim())
    : []
}

const loadMentors = async (page = 1) => {
  loading.value = true
  currentPage.value = page

  try {
    const params = new URLSearchParams({
      page: page,
      per_page: perPage.value,
    })

    const response = await fetch(`/api/mentors?${params.toString()}`, {
      headers: {
        Authorization: `Bearer ${authStore.token}`,
      },
    })

    if (!response.ok) {
      throw new Error('Не удалось загрузить список менторов')
    }

    const result = await response.json()
    mentors.value = result.data || []
    pagination.value = result.pagination || {}
  } catch (error) {
    notificationStore.error('Не удалось загрузить список менторов')
  } finally {
    loading.value = false
  }
}

const goToPage = (page) => {
  if (page < 1 || page > pagination.value.last_page) return
  loadMentors(page)
}

const changePage = (page) => {
  goToPage(page)
}

const previousPage = () => {
  if (currentPage.value > 1) {
    goToPage(currentPage.value - 1)
  }
}

const nextPage = () => {
  if (currentPage.value < pagination.value.last_page) {
    goToPage(currentPage.value + 1)
  }
}

const getPageNumbers = () => {
  const pages = []
  const maxPagesToShow = 5
  let startPage = Math.max(1, pagination.value.current_page - Math.floor(maxPagesToShow / 2))
  let endPage = Math.min(pagination.value.last_page, startPage + maxPagesToShow - 1)

  if (endPage - startPage + 1 < maxPagesToShow) {
    startPage = Math.max(1, endPage - maxPagesToShow + 1)
  }

  for (let i = startPage; i <= endPage; i++) {
    pages.push(i)
  }

  return pages
}
const openRequestForm = (mentorId) => {
  activeMentorId.value = mentorId
  goalDescription.value = ''
  requestPrice.value = 0
}

const closeRequestForm = () => {
  activeMentorId.value = null
  goalDescription.value = ''
}

const submitMentorRequest = async (mentorId) => {
  const goal = goalDescription.value.trim()
  const price = Number(requestPrice.value) || 0

  if (goal.length < 20) {
    notificationStore.error('Опишите цель обучения минимум в 20 символов')
    return
  }

  if (goal.length > 5000) {
    notificationStore.error('Цель обучения должна быть не длиннее 5000 символов')
    return
  }

  if (price < 0 || price > 10000000) {
    notificationStore.error('Стоимость должна быть от 0 до 10 000 000 ₽')
    return
  }

  requestLoading.value = true

  try {
    const response = await fetch('/api/mentor/request', {
      method: 'POST',
      headers: {
        'Content-Type': 'application/json',
        Authorization: `Bearer ${authStore.token}`,
      },
      body: JSON.stringify({
        mentor_id: mentorId,
        goal_description: goal,
        price,
      }),
    })

    const data = await response.json()
    if (!response.ok) {
      notificationStore.error(data.message || 'Не удалось отправить запрос')
      return
    }

    notificationStore.success(data.message || 'Запрос отправлен')
    closeRequestForm()
  } catch (error) {
    notificationStore.error('Ошибка отправки запроса')
  } finally {
    requestLoading.value = false
  }
}

onMounted(loadMentors)
</script>

<template>
  <div class="mentor-search-page">
    <h1>Поиск ментора</h1>
    <p class="page-description">
      Показываем только пользователей с ролью ментора. Используйте поиск по имени, описанию или направлению.
    </p>

    <div class="filters-row">
      <div class="search-row">
        <label class="search-label">
          Поиск
          <input
            type="text"
            v-model="searchQuery"
            class="search-input"
            placeholder="Имя ментора или о нем"
          />
        </label>
      </div>
    </div>

    <div v-if="loading" class="loading">Загрузка менторов...</div>

    <div v-else class="mentor-list">
      <div v-if="filteredMentors.length === 0" class="no-results">
        Менторы не найдены.
      </div>

      <div v-for="mentor in filteredMentors" :key="mentor.id" class="mentor-card">
        <div class="mentor-card-header">
          <div class="mentor-avatar">
            <img v-if="mentor.avatar_url" :src="mentor.avatar_url" alt="Аватар" />
            <span v-else>{{ mentor.name?.charAt(0)?.toUpperCase() || 'M' }}</span>
          </div>
          <div>
            <h2>{{ mentor.name }}</h2>
            <p class="mentor-role">Ментор</p>
          </div>
        </div>

        <p class="mentor-about">{{ mentor.about || 'Нет описания' }}</p>

        <div v-if="getMentorDirections(mentor).length" class="mentor-directions">
          <div class="mentor-tags-section">
            <span class="mentor-tags-label">Направления:</span>
            <div class="mentor-tags">
              <span
                v-for="direction in getMentorDirections(mentor)"
                :key="direction"
                class="mentor-tag"
              >
                {{ direction }}
              </span>
            </div>
          </div>
        </div>

        <div class="mentor-actions">
          <router-link :to="`/user/${mentor.id}`" class="btn-profile">Профиль</router-link>
          <button class="btn-request" @click="openRequestForm(mentor.id)">Запросить обучение</button>
        </div>

        <div v-if="activeMentorId === mentor.id" class="request-form">
          <label>
            Цель обучения
            <textarea
              v-model="goalDescription"
              class="request-input"
              rows="4"
              minlength="20"
              maxlength="5000"
              placeholder="Например: хочу прокачать навыки React и построить с тобой учебный план 50 словами или больше"
            ></textarea>
          </label>
          <label style="margin-top:0.75rem; display:block;">
            Предполагаемая стоимость (₽)
            <input type="number" v-model.number="requestPrice" class="search-input" min="0" max="10000000" step="0.01" />
          </label>
          <div class="request-actions">
            <button class="btn btn-secondary" type="button" @click="closeRequestForm">Отмена</button>
            <button
              class="btn btn-primary"
              type="button"
              :disabled="requestLoading"
              @click="submitMentorRequest(mentor.id)"
            >
              {{ requestLoading ? 'Отправка…' : 'Отправить заявку' }}
            </button>
          </div>
        </div>
      </div>

      <!-- Pagination -->
      <div v-if="!loading && pagination.last_page > 1" class="pagination-container">
        <button 
          @click="changePage(1)" 
          :disabled="currentPage === 1"
          class="pagination-btn pagination-first"
        >
          ← Первая
        </button>
        <button 
          @click="previousPage" 
          :disabled="currentPage === 1"
          class="pagination-btn pagination-prev"
        >
          ← Пред
        </button>
        
        <div class="pagination-pages">
          <button 
            v-for="page in getPageNumbers()" 
            :key="page"
            @click="goToPage(page)"
            :class="{ active: currentPage === page }"
            class="pagination-btn pagination-page"
          >
            {{ page }}
          </button>
        </div>

        <button 
          @click="nextPage" 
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
.mentor-search-page {
  max-width: 980px;
}

.mentor-search-page h1 {
  margin-bottom: 0.5rem;
  color: var(--text);
}

.page-description {
  margin-bottom: 1.5rem;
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
  padding: 0.75rem 1rem;
  border: 1px solid var(--border);
  border-radius: 10px;
  background: var(--surface-light);
  color: var(--text);
}

.mentor-list {
  display: grid;
  gap: 1rem;
}

.mentor-card {
  background: var(--surface);
  padding: 1.5rem;
  border-radius: 14px;
  box-shadow: 0 8px 20px rgba(15, 23, 42, 0.08);
  border: 1px solid rgba(148, 163, 184, 0.12);
}

.mentor-actions {
  display: flex;
  flex-wrap: wrap;
  gap: 0.75rem;
  margin-top: 1rem;
}

.mentor-card-header {
  display: flex;
  align-items: center;
  gap: 1rem;
  margin-bottom: 1rem;
}

.mentor-avatar {
  width: 56px;
  height: 56px;
  border-radius: 50%;
  background: var(--surface-light);
  display: grid;
  place-items: center;
  color: var(--accent);
  font-weight: 700;
  font-size: 1.1rem;
  overflow: hidden;
}

.mentor-avatar img {
  width: 100%;
  height: 100%;
  object-fit: cover;
}

.mentor-role {
  margin: 0.25rem 0 0;
  color: var(--text-muted);
  font-size: 0.95rem;
}

.mentor-about {
  color: var(--text-muted);
  margin-bottom: 1rem;
}

.mentor-directions {
  margin-bottom: 1rem;
}

.mentor-tags-section {
  display: flex;
  flex-direction: column;
  gap: 0.6rem;
}

.mentor-tags-label {
  font-weight: 600;
  color: var(--text-muted);
  font-size: 0.9rem;
  text-transform: uppercase;
  letter-spacing: 0.5px;
}

.mentor-tags {
  display: flex;
  flex-wrap: wrap;
  gap: 0.5rem;
}

.mentor-tag {
  background: linear-gradient(135deg, var(--accent) 0%, var(--accent-dark, var(--accent)) 100%);
  color: white;
  padding: 0.5rem 0.9rem;
  border-radius: 999px;
  font-size: 0.85rem;
  font-weight: 500;
  box-shadow: 0 2px 8px rgba(217, 223, 231, 0.2);
  transition: transform 0.2s ease, box-shadow 0.2s ease;
}

.mentor-tag:hover {
  transform: translateY(-2px);
  box-shadow: 0 4px 12px rgba(217, 223, 231, 0.35);
}

.btn-request {
  margin-top: 1rem;
  padding: 0.85rem 1.2rem;
  border: none;
  border-radius: 12px;
  background: var(--accent);
  color: var(--bg);
  cursor: pointer;
  font-weight: 600;
  transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
  box-shadow: 0 4px 12px rgba(217, 223, 231, 0.2);
  position: relative;
  overflow: hidden;
}

.btn-request:hover {
  transform: translateY(-2px);
  box-shadow: 0 6px 20px rgba(217, 223, 231, 0.35);
}

.btn-request:active {
  transform: translateY(0);
}

.btn-request:focus {
  outline: 2px solid var(--accent);
  outline-offset: 2px;
}

.btn-request:disabled {
  opacity: 0.6;
  cursor: not-allowed;
  transform: none;
}

.btn-profile {
  margin-top: 1rem;
  padding: 0.85rem 1.2rem;
  border: 1.5px solid var(--accent);
  border-radius: 12px;
  background: transparent;
  color: var(--accent);
  cursor: pointer;
  text-decoration: none;
  display: inline-block;
  font-weight: 600;
  transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
  position: relative;
}

.btn-profile:hover {
  background: var(--accent);
  color: var(--bg);
  transform: translateY(-2px);
  box-shadow: 0 6px 20px rgba(217, 223, 231, 0.25);
}

.btn-profile:active {
  transform: translateY(0);
}

.btn-profile:focus {
  outline: 2px solid var(--accent);
  outline-offset: 2px;
}

.request-form {
  margin-top: 1rem;
  border-top: 1px solid var(--border);
  padding-top: 1rem;
}

.request-input {
  width: 100%;
  min-height: 120px;
  padding: 0.9rem 1rem;
  border: 1px solid var(--border);
  border-radius: 12px;
  resize: vertical;
  font-family: inherit;
  margin-top: 0.5rem;
  background: var(--surface-light);
  color: var(--text);
}

.request-actions {
  display: flex;
  gap: 0.75rem;
  margin-top: 0.75rem;
  flex-wrap: wrap;
}

.request-actions .btn {
  padding: 0.8rem 1.1rem;
  border: none;
  border-radius: 12px;
  font-weight: 600;
  cursor: pointer;
  transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
  position: relative;
  overflow: hidden;
  flex: 1;
  min-width: 120px;
}

.request-actions .btn:hover:not(:disabled) {
  transform: translateY(-2px);
}

.request-actions .btn:active:not(:disabled) {
  transform: translateY(0);
}

.request-actions .btn:focus {
  outline: 2px solid currentColor;
  outline-offset: 2px;
}

.request-actions .btn:disabled {
  opacity: 0.6;
  cursor: not-allowed;
  transform: none;
}

.request-actions .btn-primary {
  background: var(--accent);
  color: var(--bg);
  box-shadow: 0 4px 12px rgba(217, 223, 231, 0.25);
}

.request-actions .btn-primary:hover:not(:disabled) {
  box-shadow: 0 6px 20px rgba(217, 223, 231, 0.4);
}

.request-actions .btn-secondary {
  background: var(--surface-light);
  color: var(--text);
  border: 1px solid var(--border);
}

.request-actions .btn-secondary:hover:not(:disabled) {
  background: var(--surface);
  border-color: var(--accent);
}

.loading,
.no-results {
  text-align: center;
  padding: 2rem;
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
    font-size: 0.85rem;
  }
}
</style>
