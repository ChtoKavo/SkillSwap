<script setup>
import { ref, onMounted, computed } from 'vue'
import { useRouter } from 'vue-router'
import { useAuthStore } from '../stores/auth'
import { useNotificationStore } from '../stores/notification'

const router = useRouter()
const authStore = useAuthStore()
const notificationStore = useNotificationStore()

const themeMode = ref(localStorage.getItem('theme') || 'dark')
const isMobileDevice = ref(false)
const themeLabel = computed(() =>
  themeMode.value === 'dark' ? 'Светлая тема' : 'Тёмная тема'
)

const checkIfMobile = () => {
  isMobileDevice.value = window.innerWidth < 1024
}

const user = computed(() => authStore.user)
const roles = computed(() => authStore.roles)
const isModerator = computed(() => roles.value.includes('moderator'))

const activateTheme = (mode) => {
  document.documentElement.dataset.theme = mode
  localStorage.setItem('theme', mode)
}

const toggleTheme = () => {
  themeMode.value = themeMode.value === 'dark' ? 'light' : 'dark'
  activateTheme(themeMode.value)
}

const buildAvatarUrl = (path) => {
  if (!path) return null
  if (path.startsWith('http://') || path.startsWith('https://')) return path
  if (path.startsWith('/storage/')) return path
  return `/storage/${path}`
}

const avatarUrl = computed(() => buildAvatarUrl(user.value?.avatar_url || user.value?.avatar || ''))
const displayName = computed(() => user.value?.name || user.value?.email?.split('@')[0] || 'Пользователь')

const applicationStatusLabels = {
  pending: 'На рассмотрении',
  approved: 'Одобрено',
  rejected: 'Отклонено',
}

const complaintTypeLabels = {
  inappropriate_behavior: 'Неподобающее поведение',
  fraud: 'Мошенничество',
  harassment: 'Оскорбления или преследование',
  spam: 'Спам',
  other: 'Другое',
}

const complaintStatusLabels = {
  pending: 'На рассмотрении',
  resolved: 'Решена',
  rejected: 'Отклонена',
}

const formatApplicationStatus = (status) => applicationStatusLabels[status] || status
const formatComplaintType = (type) => complaintTypeLabels[type] || type
const formatComplaintStatus = (status) => complaintStatusLabels[status] || status
const formatOrderStatus = (status) => ({
  pending: 'На модерации',
  open: 'Открыт',
  applied: 'Есть отклики',
  in_progress: 'В работе',
  completed: 'Завершён',
  cancelled: 'Отклонён',
}[status] || status)

const moderatorMentorApplications = ref([])
const moderatorFreelancerApplications = ref([])
const moderatorOrders = ref([])
const complaints = ref([])
const mentorApplicationModalVisible = ref(false)
const selectedMentorApplication = ref(null)
const warnModalVisible = ref(false)
const warnFormData = ref({
  complaint: null,
  reason: '',
})

// Фильтры для заявок ментора
const applicationStatusFilter = ref('all')
const applicationPageSize = ref(5)
const applicationCurrentPage = ref(1)

// Фильтры для заявок фрилансера
const freelancerStatusFilter = ref('all')
const freelancerPageSize = ref(5)
const freelancerCurrentPage = ref(1)

// Вычисляемые отфильтрованные данные заявок ментора
const filteredMentorApplications = computed(() => {
  if (applicationStatusFilter.value === 'all') {
    return moderatorMentorApplications.value
  }
  return moderatorMentorApplications.value.filter(app => app.status === applicationStatusFilter.value)
})

// Пагинированные заявки ментора
const paginatedMentorApplications = computed(() => {
  const start = (applicationCurrentPage.value - 1) * applicationPageSize.value
  const end = start + applicationPageSize.value
  return filteredMentorApplications.value.slice(start, end)
})

const applicationTotalPages = computed(() => {
  return Math.ceil(filteredMentorApplications.value.length / applicationPageSize.value)
})

// Вычисляемые отфильтрованные данные заявок фрилансера
const filteredFreelancerApplications = computed(() => {
  if (freelancerStatusFilter.value === 'all') {
    return moderatorFreelancerApplications.value
  }
  return moderatorFreelancerApplications.value.filter(app => app.status === freelancerStatusFilter.value)
})

// Пагинированные заявки фрилансера
const paginatedFreelancerApplications = computed(() => {
  const start = (freelancerCurrentPage.value - 1) * freelancerPageSize.value
  const end = start + freelancerPageSize.value
  return filteredFreelancerApplications.value.slice(start, end)
})

const freelancerTotalPages = computed(() => {
  return Math.ceil(filteredFreelancerApplications.value.length / freelancerPageSize.value)
})

const fetchModeratorMentorApplications = async () => {
  try {
    const response = await fetch('/api/moderator/mentor-applications', {
      headers: { Authorization: `Bearer ${authStore.token}` },
    })
    if (!response.ok) throw new Error('Не удалось загрузить заявки менторов')
    moderatorMentorApplications.value = await response.json()
    applicationCurrentPage.value = 1
  } catch (error) {
    notificationStore.error(error.message)
  }
}

const fetchModeratorFreelancerApplications = async () => {
  try {
    const response = await fetch('/api/moderator/freelancer-applications', {
      headers: { Authorization: `Bearer ${authStore.token}` },
    })
    if (!response.ok) throw new Error('Не удалось загрузить заявки фрилансеров')
    moderatorFreelancerApplications.value = await response.json()
    freelancerCurrentPage.value = 1
  } catch (error) {
    notificationStore.error(error.message)
  }
}

const fetchModeratorComplaints = async () => {
  try {
    const response = await fetch('/api/moderator/complaints', {
      headers: { Authorization: `Bearer ${authStore.token}` },
    })
    if (!response.ok) throw new Error('Не удалось загрузить жалобы')
    complaints.value = await response.json()
  } catch (error) {
    notificationStore.error(error.message)
  }
}

const fetchModeratorOrders = async () => {
  try {
    const response = await fetch('/api/moderator/orders?status=pending', {
      headers: { Authorization: `Bearer ${authStore.token}` },
    })
    if (!response.ok) throw new Error('Не удалось загрузить заказы на модерации')
    moderatorOrders.value = await response.json()
  } catch (error) {
    notificationStore.error(error.message)
  }
}

const approveOrder = async (order) => {
  try {
    const response = await fetch(`/api/moderator/orders/${order.id}/approve`, {
      method: 'POST',
      headers: { Authorization: `Bearer ${authStore.token}` },
    })
    const data = await response.json().catch(() => ({}))
    if (!response.ok) throw new Error(data.message || 'Не удалось одобрить заказ')
    await fetchModeratorOrders()
    notificationStore.success(data.message || 'Заказ одобрен')
  } catch (error) {
    notificationStore.error(error.message)
  }
}

const rejectOrder = async (order) => {
  try {
    const response = await fetch(`/api/moderator/orders/${order.id}/reject`, {
      method: 'POST',
      headers: {
        'Content-Type': 'application/json',
        Authorization: `Bearer ${authStore.token}`,
      },
      body: JSON.stringify({ reason: 'Заказ не прошёл модерацию' }),
    })
    const data = await response.json().catch(() => ({}))
    if (!response.ok) throw new Error(data.message || 'Не удалось отклонить заказ')
    await fetchModeratorOrders()
    notificationStore.success(data.message || 'Заказ отклонён')
  } catch (error) {
    notificationStore.error(error.message)
  }
}

const approveMentorApplication = async (application) => {
  try {
    const response = await fetch(`/api/moderator/mentor-applications/${application.id}/approve`, {
      method: 'POST',
      headers: {
        Authorization: `Bearer ${authStore.token}`,
      },
    })
    if (!response.ok) throw new Error('Не удалось одобрить заявку ментора')
    await fetchModeratorMentorApplications()
    notificationStore.success('Заявка ментора одобрена')
  } catch (error) {
    notificationStore.error(error.message)
  }
}

const rejectMentorApplication = async (application) => {
  try {
    const response = await fetch(`/api/moderator/mentor-applications/${application.id}/reject`, {
      method: 'POST',
      headers: {
        Authorization: `Bearer ${authStore.token}`,
      },
    })
    if (!response.ok) throw new Error('Не удалось отклонить заявку ментора')
    await fetchModeratorMentorApplications()
    notificationStore.success('Заявка ментора отклонена')
  } catch (error) {
    notificationStore.error(error.message)
  }
}

const openMentorApplicationModal = (application) => {
  selectedMentorApplication.value = application
  mentorApplicationModalVisible.value = true
}

const closeMentorApplicationModal = () => {
  mentorApplicationModalVisible.value = false
  selectedMentorApplication.value = null
}

const approveFreelancerApplication = async (application) => {
  try {
    const response = await fetch(`/api/moderator/freelancer-applications/${application.id}/approve`, {
      method: 'POST',
      headers: {
        Authorization: `Bearer ${authStore.token}`,
      },
    })
    if (!response.ok) throw new Error('Не удалось одобрить заявку фрилансера')
    await fetchModeratorFreelancerApplications()
    notificationStore.success('Заявка фрилансера одобрена')
  } catch (error) {
    notificationStore.error(error.message)
  }
}

const rejectFreelancerApplication = async (application) => {
  try {
    const response = await fetch(`/api/moderator/freelancer-applications/${application.id}/reject`, {
      method: 'POST',
      headers: {
        Authorization: `Bearer ${authStore.token}`,
      },
    })
    if (!response.ok) throw new Error('Не удалось отклонить заявку фрилансера')
    await fetchModeratorFreelancerApplications()
    notificationStore.success('Заявка фрилансера отклонена')
  } catch (error) {
    notificationStore.error(error.message)
  }
}

const warnComplaint = (complaint) => {
  warnFormData.value = {
    complaint,
    reason: '',
  }
  warnModalVisible.value = true
}

const submitWarn = async () => {
  if (!warnFormData.value.reason.trim()) {
    notificationStore.error('Причина предупреждения не может быть пустой')
    return
  }

  try {
    const response = await fetch(`/api/moderator/complaints/${warnFormData.value.complaint.id}/warn`, {
      method: 'POST',
      headers: {
        'Content-Type': 'application/json',
        Authorization: `Bearer ${authStore.token}`,
      },
      body: JSON.stringify({ reason: warnFormData.value.reason.trim() }),
    })
    if (!response.ok) throw new Error('Не удалось выдать предупреждение')
    await fetchModeratorComplaints()
    closeWarnModal()
    notificationStore.success('Предупреждение выдано')
  } catch (error) {
    notificationStore.error(error.message)
  }
}

const rejectComplaint = async (complaint) => {
  try {
    const response = await fetch(`/api/moderator/complaints/${complaint.id}/reject`, {
      method: 'POST',
      headers: {
        'Content-Type': 'application/json',
        Authorization: `Bearer ${authStore.token}`,
      },
      body: JSON.stringify({ reason: 'Жалоба отклонена' }),
    })
    const data = await response.json().catch(() => ({}))
    if (!response.ok) throw new Error(data.message || 'Не удалось отклонить жалобу')
    await fetchModeratorComplaints()
    notificationStore.success(data.message || 'Жалоба отклонена')
  } catch (error) {
    notificationStore.error(error.message)
  }
}

const closeWarnModal = () => {
  warnModalVisible.value = false
  warnFormData.value = {
    complaint: null,
    reason: '',
  }
}

const handleLogout = async () => {
  await authStore.logout()
  router.push('/login')
}

onMounted(async () => {
  activateTheme(themeMode.value)
  checkIfMobile()
  window.addEventListener('resize', checkIfMobile)

  if (!isModerator.value) {
    return
  }

  await Promise.all([
    fetchModeratorMentorApplications(),
    fetchModeratorFreelancerApplications(),
    fetchModeratorOrders(),
    fetchModeratorComplaints(),
  ])
})
</script>

<template>
  <div class="dashboard">
    <div v-if="isMobileDevice" class="mobile-warning-container">
      <div class="mobile-warning">
        <div class="warning-icon">⚠️</div>
        <h2>Доступ с компьютера</h2>
        <p>Модераторская панель доступна только с компьютера или планшета в горизонтальной ориентации.</p>
        <p class="warning-hint">Пожалуйста, откройте панель модератора на ПК для полного функционала.</p>
        <button class="btn btn-danger logout-btn" @click="handleLogout">Выход</button>
      </div>
    </div>

    <div v-else class="dashboard-content">
      <div class="dashboard-actions">
        <div class="user-card">
          <div class="user-avatar">
            <img v-if="avatarUrl" :src="avatarUrl" :alt="`Аватар ${displayName.value}`" />
            <span v-else>{{ displayName.value?.charAt(0)?.toUpperCase() || 'U' }}</span>
          </div>
          <div>
            <p class="user-name">{{ displayName }}</p>
          </div>
        </div>
        <div class="action-buttons">
          <button
            type="button"
            class="theme-toggle"
            role="switch"
            :aria-checked="themeMode === 'light'"
            :aria-label="themeLabel"
            @click="toggleTheme"
          >
            <span class="theme-toggle__icon" aria-hidden="true">
              {{ themeMode === 'dark' ? '☾' : '☀' }}
            </span>
            <span class="theme-toggle__track" aria-hidden="true">
              <span class="theme-toggle__thumb"></span>
            </span>
          </button>
          <button class="btn btn-danger logout-button" @click="handleLogout">Выход</button>
        </div>
      </div>

    <div v-if="!isModerator" class="status-note">
      У вас нет доступа к модераторской панели.
    </div>

    <section v-else class="panel moderator-panel">
      <div class="moderator-section">
        <div class="section-heading">
          <div>
            <h2>Заявки на роль ментора</h2>
            <p class="section-description">Проверьте профиль, опыт и направления кандидатов перед выдачей доступа.</p>
          </div>
        </div>

        <div class="filter-controls">
          <label class="filter-label">
            Статус:
            <select v-model="applicationStatusFilter" class="filter-select" @change="applicationCurrentPage = 1">
              <option value="all">Все</option>
              <option value="pending">Ожидание</option>
              <option value="approved">Одобрено</option>
              <option value="rejected">Отклонено</option>
            </select>
          </label>
          <div class="filter-info">
            Показано: {{ paginatedMentorApplications.length }} из {{ filteredMentorApplications.length }}
          </div>
        </div>

        <div class="application-list">
          <div v-if="filteredMentorApplications.length === 0" class="empty-state">
            Нет заявок на роль ментора.
          </div>
          <div v-for="app in paginatedMentorApplications" :key="app.id" class="application-card">
            <div class="application-info">
              <strong>{{ app.user.name }} ({{ app.user.email }})</strong>
              <p>Статус: <span class="badge">{{ formatApplicationStatus(app.status) }}</span></p>
              <p class="application-meta">Дата заявки: {{ new Date(app.created_at).toLocaleString('ru-RU') }}</p>
              <p>Направления: {{ app.categories.join(', ') }}</p>
            </div>
            <div class="application-actions" v-if="app.status === 'pending'">
              <button class="btn btn-secondary" @click="openMentorApplicationModal(app)">Просмотр</button>
              <button class="btn btn-primary" @click="approveMentorApplication(app)">Одобрить</button>
              <button class="btn btn-secondary" @click="rejectMentorApplication(app)">Отклонить</button>
            </div>
            <div class="application-note" v-else>
              <button class="btn btn-secondary" @click="openMentorApplicationModal(app)">Просмотр</button>
              <span class="badge badge-muted">{{ formatApplicationStatus(app.status) }}</span> заявка обработана.
            </div>
          </div>
        </div>

        <div v-if="applicationTotalPages > 1" class="pagination">
          <button
            v-for="page in applicationTotalPages"
            :key="`mentor-${page}`"
            class="pagination-btn"
            :class="{ active: page === applicationCurrentPage }"
            @click="applicationCurrentPage = page"
          >
            {{ page }}
          </button>
        </div>
      </div>

      <div class="moderator-section">
        <div class="section-heading">
          <div>
            <h2>Заявки на роль фрилансера</h2>
            <p class="section-description">Проверьте портфолио и навыки фрилансеров перед одобрением.</p>
          </div>
        </div>

        <div class="filter-controls">
          <label class="filter-label">
            Статус:
            <select v-model="freelancerStatusFilter" class="filter-select" @change="freelancerCurrentPage = 1">
              <option value="all">Все</option>
              <option value="pending">Ожидание</option>
              <option value="approved">Одобрено</option>
              <option value="rejected">Отклонено</option>
            </select>
          </label>
          <div class="filter-info">
            Показано: {{ paginatedFreelancerApplications.length }} из {{ filteredFreelancerApplications.length }}
          </div>
        </div>

        <div class="application-list">
          <div v-if="filteredFreelancerApplications.length === 0" class="empty-state">
            Нет заявок на роль фрилансера.
          </div>
          <div v-for="app in paginatedFreelancerApplications" :key="app.id" class="application-card">
            <div class="application-info">
              <strong>{{ app.user.name }} ({{ app.user.email }})</strong>
              <p>Статус: <span class="badge">{{ formatApplicationStatus(app.status) }}</span></p>
              <p class="application-meta">Дата заявки: {{ new Date(app.created_at).toLocaleString('ru-RU') }}</p>
              <p>Навыки: {{ app.skills.join(', ') }}</p>
              <p>Портфолио: <a :href="app.portfolio_link" target="_blank" rel="noopener">{{ app.portfolio_link }}</a></p>
            </div>
            <div class="application-actions" v-if="app.status === 'pending'">
              <button class="btn btn-primary" @click="approveFreelancerApplication(app)">Одобрить</button>
              <button class="btn btn-secondary" @click="rejectFreelancerApplication(app)">Отклонить</button>
            </div>
            <div class="application-note" v-else>
              <span class="badge badge-muted">{{ formatApplicationStatus(app.status) }}</span> заявка обработана.
            </div>
          </div>
        </div>

        <div v-if="freelancerTotalPages > 1" class="pagination">
          <button
            v-for="page in freelancerTotalPages"
            :key="`freelancer-${page}`"
            class="pagination-btn"
            :class="{ active: page === freelancerCurrentPage }"
            @click="freelancerCurrentPage = page"
          >
            {{ page }}
          </button>
        </div>
      </div>

      <div class="moderator-section">
        <div class="section-heading">
          <div>
            <h2>Заказы на модерации</h2>
            <p class="section-description">Проверьте описание, направление и бюджет перед публикацией в каталоге.</p>
          </div>
        </div>

        <div class="application-list">
          <div v-if="moderatorOrders.length === 0" class="empty-state">
            Нет заказов на модерации.
          </div>
          <div v-for="order in moderatorOrders" :key="order.id" class="application-card">
            <div class="application-info">
              <strong>{{ order.title }}</strong>
              <p>Клиент: {{ order.client?.name || 'Не указан' }}</p>
              <p>Статус: <span class="badge">{{ formatOrderStatus(order.status) }}</span></p>
              <p>Направление: {{ order.direction || 'Не указано' }}</p>
              <p>Бюджет: {{ order.budget }} ₽</p>
              <pre class="modal-text">{{ order.description }}</pre>
            </div>
            <div class="application-actions">
              <button class="btn btn-success" @click="approveOrder(order)">Одобрить</button>
              <button class="btn btn-secondary" @click="rejectOrder(order)">Отклонить</button>
            </div>
          </div>
        </div>
      </div>

      <div class="moderator-section">
        <div class="section-heading">
          <div>
            <h2>Жалобы пользователей</h2>
            <p class="section-description">Просмотрите жалобы и при необходимости вынесите предупреждение.</p>
          </div>
        </div>

        <div class="application-list">
          <div v-if="complaints.length === 0" class="empty-state">
            Нет новых жалоб.
          </div>
          <div v-for="complaint in complaints" :key="complaint.id" class="application-card complaint-card">
            <div class="application-info">
              <strong>Жалоба от {{ complaint.complainant.name }} на {{ complaint.accused.name }}</strong>
              <p>Тип: <span class="badge badge-muted">{{ formatComplaintType(complaint.type) }}</span></p>
              <p>Статус: <span class="badge">{{ formatComplaintStatus(complaint.status) }}</span></p>
              <p><strong>Описание:</strong></p>
              <pre class="modal-text">{{ complaint.description }}</pre>
            </div>
            <div class="application-actions">
              <template v-if="['pending', 'reviewing'].includes(complaint.status)">
                <button class="btn btn-warning" @click="warnComplaint(complaint)">Выдать предупреждение</button>
                <button class="btn btn-secondary" @click="rejectComplaint(complaint)">Отклонить</button>
              </template>
              <span v-else class="badge badge-muted">{{ formatComplaintStatus(complaint.status) }}</span>
            </div>
          </div>
        </div>
      </div>
    </section>

    <div v-if="mentorApplicationModalVisible" class="modal-overlay" @click.self="closeMentorApplicationModal">
      <div class="modal-content modal-content--wide">
        <div class="modal-header">
          <h3>Заявка на роль ментора</h3>
          <button type="button" class="modal-close" @click="closeMentorApplicationModal">×</button>
        </div>
        <div v-if="selectedMentorApplication" class="modal-body">
          <p>
            <strong>Пользователь:</strong>
            {{ selectedMentorApplication.user?.name || 'Не указан' }}
            ({{ selectedMentorApplication.user?.email || 'email не указан' }})
          </p>
          <p><strong>Статус:</strong> {{ formatApplicationStatus(selectedMentorApplication.status) }}</p>
          <p>
            <strong>Направления:</strong>
            {{ selectedMentorApplication.categories?.length ? selectedMentorApplication.categories.join(', ') : 'Не указаны' }}
          </p>

          <div class="modal-field">
            <strong>Описание опыта:</strong>
            <div class="modal-text modal-text--large">
              {{ selectedMentorApplication.experience_description || 'Описание опыта не указано' }}
            </div>
          </div>

          <div v-if="selectedMentorApplication.diploma_photo_url" class="modal-image-wrapper">
            <strong>Диплом или сертификат:</strong>
            <img
              :src="selectedMentorApplication.diploma_photo_url"
              alt="Диплом или сертификат кандидата"
              class="modal-image"
            />
          </div>
          <p v-else-if="selectedMentorApplication.diploma_photo">
            <strong>Диплом:</strong> {{ selectedMentorApplication.diploma_photo }}
          </p>
        </div>
      </div>
    </div>

    <div v-if="warnModalVisible" class="modal-overlay" @click.self="closeWarnModal">
      <div class="modal-content">
        <div class="modal-header">
          <h3>Выдать предупреждение пользователю</h3>
          <button type="button" class="modal-close" @click="closeWarnModal">×</button>
        </div>
        <div class="modal-body">
          <p v-if="warnFormData.complaint" class="modal-info">
            Пользователь: <strong>{{ warnFormData.complaint.accused?.name || 'Не указан' }}</strong>
          </p>
          <p v-if="warnFormData.complaint" class="modal-info">
            Email: <strong>{{ warnFormData.complaint.accused?.email || 'Не указан' }}</strong>
          </p>
          <label class="modal-field">
            <span>Причина предупреждения:</span>
            <textarea
              v-model="warnFormData.reason"
              rows="5"
              maxlength="500"
              placeholder="Опишите причину выдачи предупреждения..."
              class="modal-textarea"
            ></textarea>
            <span class="char-count">{{ warnFormData.reason.length }}/500</span>
          </label>
        </div>
        <div class="modal-actions">
          <button type="button" class="btn btn-secondary" @click="closeWarnModal">Отмена</button>
          <button type="button" class="btn btn-warning" @click="submitWarn">Выдать предупреждение</button>
        </div>
      </div>
    </div>
    </div>
  </div>
</template>

<style scoped>
.dashboard {
  max-width: 1040px;
  margin: 0 auto;
  padding: 2.5rem 1rem;
}

.dashboard-actions {
  display: flex;
  justify-content: space-between;
  align-items: center;
  flex-wrap: wrap;
  gap: 1rem;
  margin-bottom: 1.5rem;
}

.user-card {
  display: flex;
  align-items: center;
  gap: 1rem;
  padding: 0.85rem 1rem;
  border-radius: 18px;
  background: var(--surface);
  border: 1px solid var(--border);
  color: var(--text);
}

.user-avatar {
  width: 44px;
  height: 44px;
  border-radius: 50%;
  background: var(--accent);
  display: grid;
  place-items: center;
  overflow: hidden;
  color: var(--bg);
}

.user-avatar img {
  width: 100%;
  height: 100%;
  object-fit: cover;
}

.user-name {
  margin: 0;
  font-weight: 700;
}

.user-email {
  margin: 0.15rem 0 0;
  color: var(--text-muted);
  font-size: 0.92rem;
}

.action-buttons {
  display: flex;
  align-items: center;
  gap: 0.75rem;
  flex-wrap: wrap;
}

.theme-toggle {
  display: inline-flex;
  align-items: center;
  gap: 0.45rem;
  width: 4.35rem;
  min-width: 4.35rem;
  height: 2.35rem;
  padding: 0.25rem;
  border: 1px solid var(--border);
  border-radius: 999px;
  background: var(--surface-light);
  color: var(--text);
  cursor: pointer;
  transition: transform 0.2s ease, background 0.2s ease, border-color 0.2s ease;
}

.theme-toggle:hover {
  transform: translateY(-1px);
  background: rgba(226, 232, 240, 0.18);
}

.theme-toggle:focus-visible {
  outline: 3px solid color-mix(in srgb, var(--accent) 35%, transparent);
  outline-offset: 3px;
}

.theme-toggle__icon {
  display: grid;
  place-items: center;
  width: 1.35rem;
  height: 1.35rem;
  flex: 0 0 1.35rem;
  color: var(--accent);
  font-size: 0.95rem;
  line-height: 1;
}

.theme-toggle__track {
  position: relative;
  width: 2.05rem;
  height: 1.15rem;
  flex: 0 0 2.05rem;
  border-radius: 999px;
  background: rgba(148, 163, 184, 0.32);
  box-shadow: inset 0 0 0 1px rgba(148, 163, 184, 0.25);
}

.theme-toggle__thumb {
  position: absolute;
  top: 0.18rem;
  left: 0.2rem;
  width: 0.8rem;
  height: 0.8rem;
  border-radius: 50%;
  background: var(--text);
  box-shadow: 0 1px 4px rgba(8, 11, 18, 0.28);
  transition: transform 0.2s ease, background 0.2s ease;
}

[data-theme='light'] .theme-toggle {
  border-color: rgba(31, 41, 55, 0.18);
}

[data-theme='light'] .theme-toggle__track {
  background: rgba(31, 41, 55, 0.18);
}

[data-theme='light'] .theme-toggle__thumb {
  transform: translateX(0.84rem);
  background: var(--accent);
}

.logout-button {
  min-width: 120px;
}

.status-note {
  padding: 1.15rem 1.5rem;
  border-radius: 12px;
  background: rgba(239, 68, 68, 0.12);
  color: var(--text);
  border: 1px solid rgba(239, 68, 68, 0.3);
  margin-bottom: 1.75rem;
}

.panel {
  display: grid;
  gap: 1.25rem;
}

.moderator-panel {
  display: grid;
  justify-items: center;
}

.moderator-section {
  width: min(100%, 960px);
  background: var(--surface);
  border-radius: 16px;
  box-shadow: var(--shadow);
  border: 1px solid var(--border);
  padding: 1.15rem 1.25rem;
  color: var(--text);
}

.section-heading {
  display: flex;
  justify-content: space-between;
  align-items: flex-start;
  margin-bottom: 1rem;
}

.section-heading h2 {
  margin: 0;
  font-size: 1.18rem;
  color: var(--text);
}

.section-description {
  margin: 0.35rem 0 0;
  color: var(--text-muted);
  line-height: 1.45;
  font-size: 0.94rem;
}

.application-list {
  display: grid;
  gap: 0.85rem;
}

.application-card {
  display: flex;
  flex-direction: column;
  gap: 0.85rem;
  padding: 1rem 1.15rem;
  border-radius: 14px;
  background: var(--surface-light);
  border: 1px solid var(--border);
  color: var(--text);
}

.complaint-card {
  background: rgba(245, 158, 11, 0.1);
}

.application-info {
  display: grid;
  gap: 0.42rem;
  min-width: 0;
}

.application-info strong {
  font-size: 0.95rem;
  color: var(--text);
  overflow-wrap: anywhere;
}

.application-info p {
  margin: 0;
  color: var(--text-muted);
  font-size: 0.9rem;
  overflow-wrap: anywhere;
}

.application-meta {
  color: var(--text-muted);
  font-size: 0.84rem;
}

.application-note {
  display: inline-flex;
  align-items: center;
  padding: 0.55rem 0.85rem;
  border-radius: 999px;
  background: var(--surface-light);
  color: var(--text);
  border: 1px solid var(--border);
  font-size: 0.86rem;
}

.application-info a {
  color: var(--accent);
  text-decoration: none;
}

.application-info a:hover {
  text-decoration: underline;
}

.application-actions {
  display: flex;
  flex-wrap: wrap;
  gap: 0.65rem;
  justify-content: flex-start;
}

.moderator-section .btn {
  padding: 0.65rem 1.05rem;
  font-size: 0.9rem;
}

.empty-state {
  padding: 1.3rem 1.5rem;
  text-align: center;
  color: var(--text-muted);
  border: 1px dashed var(--border);
  border-radius: 16px;
  background: var(--surface-light);
}

.badge {
  display: inline-flex;
  align-items: center;
  padding: 0.25rem 0.7rem;
  border-radius: 999px;
  font-size: 0.82rem;
  font-weight: 700;
  color: var(--bg);
  background: var(--accent);
}

.badge-muted {
  background: var(--surface);
  color: var(--text-muted);
  border: 1px solid var(--border);
}

.modal-text {
  margin: 0.35rem 0 0;
  padding: 0.75rem 0.85rem;
  border-radius: 12px;
  background: var(--surface);
  color: var(--text);
  border: 1px solid var(--border);
  font-size: 0.88rem;
  white-space: pre-wrap;
  overflow-wrap: break-word;
  max-height: 150px;
  overflow-y: auto;
}

.btn {
  padding: 0.85rem 1.4rem;
  border-radius: 999px;
  border: none;
  font-weight: 700;
  cursor: pointer;
  transition: transform 0.2s ease, box-shadow 0.2s ease, background-color 0.2s ease;
}

.btn:hover {
  transform: translateY(-1px);
}

.btn-primary {
  background: var(--accent);
  color: var(--bg);
}

.btn-success {
  background: #22c55e;
  color: #ffffff;
}

.btn-secondary {
  background: var(--surface-light);
  color: var(--text);
  border: 1px solid var(--border);
}

.btn-danger {
  background: #ef4444;
  color: #ffffff;
}

.btn-warning {
  background: #f59e0b;
  color: #111827;
}

.btn-primary:hover {
  box-shadow: var(--shadow);
}

.btn-success:hover {
  background: #16a34a;
}

.btn-secondary:hover {
  background: var(--surface);
}

.btn-danger:hover {
  background: #dc2626;
}

.btn-warning:hover {
  background: #d97706;
}

.filter-controls {
  display: flex;
  align-items: center;
  gap: 0.8rem;
  margin-bottom: 1rem;
  flex-wrap: wrap;
  padding: 0.8rem;
  background: var(--surface-light);
  border-radius: 12px;
  border: 1px solid var(--border);
}

.filter-label {
  display: flex;
  align-items: center;
  gap: 0.5rem;
  color: var(--text);
  font-weight: 600;
  font-size: 0.95rem;
}

.filter-select {
  padding: 0.5rem 0.8rem;
  background: var(--surface);
  color: var(--text);
  border: 1px solid var(--border);
  border-radius: 8px;
  font-size: 0.95rem;
  cursor: pointer;
  transition: background 0.2s ease, border-color 0.2s ease;
}

.filter-select:hover,
.filter-select:focus {
  border-color: var(--accent);
  background: var(--surface);
}

.filter-info {
  margin-left: auto;
  color: var(--text-muted);
  font-size: 0.86rem;
  white-space: nowrap;
}

.pagination {
  display: flex;
  align-items: center;
  justify-content: center;
  gap: 0.5rem;
  flex-wrap: wrap;
  margin-top: 1.5rem;
}

.pagination-btn {
  min-width: 2.5rem;
  height: 2.5rem;
  padding: 0 0.75rem;
  background: var(--surface-light);
  color: var(--text);
  border: 1px solid var(--border);
  border-radius: 10px;
  font-weight: 700;
  cursor: pointer;
  transition: transform 0.2s ease, background 0.2s ease, color 0.2s ease, border-color 0.2s ease;
  font-size: 0.95rem;
}

.pagination-btn:hover:not(:disabled) {
  transform: translateY(-1px);
  border-color: var(--accent);
}

.pagination-btn.active {
  background: var(--accent);
  color: var(--bg);
  border-color: transparent;
}

@media (max-width: 768px) {
  .filter-controls {
    flex-direction: column;
    align-items: stretch;
  }

  .filter-label {
    width: 100%;
  }

  .filter-select {
    width: 100%;
  }

  .filter-info {
    margin-left: 0;
    text-align: center;
  }

  .pagination {
    flex-wrap: wrap;
  }

  .pagination-btn {
    flex: 1;
    min-width: 100px;
  }
}

.mobile-warning-container {
  display: flex;
  align-items: center;
  justify-content: center;
  min-height: 100vh;
  background: var(--bg);
  padding: 2rem;
}

.mobile-warning {
  background: var(--surface);
  padding: 3rem 2rem;
  border-radius: 20px;
  text-align: center;
  max-width: 480px;
  border: 2px solid rgba(239, 68, 68, 0.3);
  box-shadow: var(--shadow);
  color: var(--text);
}

.warning-icon {
  font-size: 3.5rem;
  margin-bottom: 1.5rem;
}

.mobile-warning h2 {
  margin: 0 0 1rem;
  font-size: 1.8rem;
  color: var(--text);
}

.mobile-warning p {
  margin: 0.75rem 0;
  color: var(--text-muted);
  line-height: 1.6;
  font-size: 1rem;
}

.warning-hint {
  margin-top: 1.5rem !important;
  padding: 1rem;
  background: rgba(239, 68, 68, 0.1);
  border-radius: 12px;
  color: var(--text);
  font-weight: 500;
}

.logout-btn {
  margin-top: 2rem;
  padding: 0.9rem 2rem;
  width: 100%;
  font-size: 1rem;
}

.logout-btn:hover {
  opacity: 0.9;
}

.dashboard-content {
  width: 100%;
}

.modal-overlay {
  position: fixed;
  inset: 0;
  background: rgba(0, 0, 0, 0.55);
  display: flex;
  align-items: center;
  justify-content: center;
  z-index: 1000;
  padding: 1rem;
}

.modal-content {
  background: var(--surface);
  color: var(--text);
  border: 1px solid var(--border);
  border-radius: 16px;
  max-width: 600px;
  width: 100%;
  padding: 1.5rem;
  box-shadow: var(--shadow);
  overflow: hidden;
}

.modal-content--wide {
  max-width: 720px;
  max-height: min(86vh, 760px);
  display: flex;
  flex-direction: column;
}

.modal-header {
  display: flex;
  justify-content: space-between;
  align-items: center;
  gap: 1rem;
  margin-bottom: 1rem;
}

.modal-header h3 {
  margin: 0;
  font-size: 1.25rem;
}

.modal-close {
  border: none;
  background: transparent;
  font-size: 1.5rem;
  line-height: 1;
  cursor: pointer;
  color: var(--text);
}

.modal-body {
  margin-bottom: 1.5rem;
  overflow-y: auto;
  padding-right: 0.25rem;
}

.modal-content--wide .modal-body {
  margin-bottom: 0;
}

.modal-field {
  display: grid;
  gap: 0.5rem;
  margin: 0.75rem 0;
}

.modal-field span:first-child {
  color: var(--text);
  font-weight: 600;
  font-size: 0.95rem;
}

.modal-textarea {
  padding: 0.85rem;
  border: 1px solid var(--border);
  border-radius: 8px;
  background: var(--surface-light);
  color: var(--text);
  font-family: inherit;
  font-size: 0.95rem;
  resize: vertical;
}

.modal-textarea:focus {
  outline: none;
  border-color: var(--accent);
  box-shadow: 0 0 0 3px rgba(59, 130, 246, 0.1);
}

.modal-text--large {
  max-height: 240px;
}

.modal-image-wrapper {
  display: grid;
  gap: 0.65rem;
  margin-top: 1rem;
}

.modal-image {
  display: block;
  width: 100%;
  max-height: 420px;
  object-fit: contain;
  border-radius: 12px;
  border: 1px solid var(--border);
  background: var(--surface-light);
}

.char-count {
  font-size: 0.85rem;
  color: var(--text-muted);
  text-align: right;
}

.modal-info {
  margin: 0.5rem 0;
  color: var(--text);
  padding: 0.75rem;
  background: var(--surface-light);
  border-radius: 8px;
  border-left: 3px solid var(--accent);
}

.modal-actions {
  display: flex;
  gap: 0.75rem;
  justify-content: flex-end;
}
</style>
