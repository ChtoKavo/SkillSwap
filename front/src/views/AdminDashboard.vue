<script setup>
import { ref, computed, onMounted } from 'vue'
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
const activeTab = ref('overview')
const users = ref([])
const mentorApplications = ref([])
const freelancerApplications = ref([])
const orders = ref([])
const reviews = ref([])
const complaints = ref([])
const stats = ref({
  totalUsers: 0,
  admins: 0,
  bannedUsers: 0,
  pendingMentorApplications: 0,
  pendingFreelancerApplications: 0,
  orders: {
    total: 0,
    byStatus: {},
  },
  applications: {
    mentor: { total: 0, byStatus: {} },
    freelancer: { total: 0, byStatus: {} },
    orders: { total: 0, byStatus: {} },
  },
  commission: {
    total: 0,
    pending: 0,
  },
})
const loading = ref(false)
const selectedRoles = ref({})
const roleOptions = ['user', 'mentor', 'freelancer', 'moderator', 'admin']
const modalVisible = ref(false)
const modalApplication = ref(null)
const modalType = ref('')
const banModalVisible = ref(false)
const banFormData = ref({
  user: null,
  reason: '',
})
const warnModalVisible = ref(false)
const warnFormData = ref({
  complaint: null,
  reason: '',
})
const reviewRejectModalVisible = ref(false)
const reviewRejectFormData = ref({
  review: null,
  reason: '',
})
const complaintStatusFilter = ref('all')

// Pagination and filters
const usersFilters = ref({
  search: '',
  role: '',
  status: '',
  page: 1,
  perPage: 15,
})
const usersPagination = ref({})

const mentorFilters = ref({
  search: '',
  status: '',
  page: 1,
  perPage: 15,
})
const mentorPagination = ref({})

const freelancerFilters = ref({
  search: '',
  status: '',
  page: 1,
  perPage: 15,
})
const freelancerPagination = ref({})

const ordersFilters = ref({
  search: '',
  status: '',
  showDeleted: false,
  page: 1,
  perPage: 15,
})
const ordersPagination = ref({})

const reviewsFilters = ref({
  search: '',
  moderationStatus: 'pending',
  page: 1,
  perPage: 15,
})
const reviewsPagination = ref({})

const authHeaders = () => ({
  'Content-Type': 'application/json',
  Authorization: `Bearer ${authStore.token}`,
})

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

const statusLabels = {
  open: 'Открытые',
  pending: 'Ожидают',
  approved: 'Одобрены',
  applied: 'Есть отклики',
  rejected: 'Отклонены',
  assigned: 'Назначены',
  in_progress: 'В работе',
  completed: 'Завершены',
  reviewing: 'На рассмотрении',
  resolved: 'Завершены',
  cancelled: 'Отменённые',
}

const complaintTypeLabels = {
  inappropriate_behavior: 'Неподобающее поведение',
  fraud: 'Мошенничество',
  harassment: 'Оскорбления или преследование',
  spam: 'Спам',
  other: 'Другое',
}

const moderationStatusLabels = {
  pending: 'На рассмотрении',
  approved: 'Одобрено',
  rejected: 'Отклонено',
}

const formatStatusLabel = (status) => statusLabels[status] || status
const formatApplicationStatusLabel = (status) => moderationStatusLabels[status] || formatStatusLabel(status)
const formatOrderStatusLabel = (status) => ({
  pending: 'На модерации',
  open: 'Открыт',
  applied: 'Есть отклики',
  in_progress: 'В работе',
  completed: 'Завершён',
  cancelled: 'Отклонён',
}[status] || formatStatusLabel(status))
const formatDateLabel = (value) => {
  if (!value) return 'Не указан'

  const date = new Date(value)
  if (Number.isNaN(date.getTime())) return value

  return date.toLocaleDateString('ru-RU', {
    day: '2-digit',
    month: 'long',
    year: 'numeric',
  })
}

// Build query string for API requests
const buildQueryString = (filters) => {
  const params = new URLSearchParams()
  Object.entries(filters).forEach(([key, value]) => {
    if (key !== 'page' && key !== 'perPage' && value !== '' && value !== false && value !== null && value !== undefined) {
      const queryKey = {
        showDeleted: 'show_deleted',
        moderationStatus: 'moderation_status',
      }[key] || key
      params.append(queryKey, value)
    }
  })
  params.append('page', filters.page)
  params.append('per_page', filters.perPage)
  return params.toString()
}

const toChartRows = (source = {}) => {
  const entries = Object.entries(source)
  const max = Math.max(...entries.map(([, value]) => Number(value)), 1)

  return entries.map(([status, value]) => ({
    label: formatStatusLabel(status),
    value: Number(value),
    percent: Math.max((Number(value) / max) * 100, 4),
  }))
}

const orderChartRows = computed(() => toChartRows(stats.value.orders?.byStatus))
const applicationChartRows = computed(() => [
  { label: 'Менторы', value: stats.value.applications?.mentor?.total || 0 },
  { label: 'Фрилансеры', value: stats.value.applications?.freelancer?.total || 0 },
  { label: 'Отклики на заказы', value: stats.value.applications?.orders?.total || 0 },
].map((row, _, rows) => {
  const max = Math.max(...rows.map(item => item.value), 1)
  return { ...row, percent: Math.max((row.value / max) * 100, 4) }
}))
const commissionTotal = computed(() => Number(stats.value.commission?.total || 0))
const commissionPending = computed(() => Number(stats.value.commission?.pending || 0))
const filteredComplaints = computed(() => {
  if (complaintStatusFilter.value === 'all') {
    return complaints.value
  }

  if (complaintStatusFilter.value === 'completed') {
    return complaints.value.filter((complaint) => ['resolved', 'rejected'].includes(complaint.status))
  }

  return complaints.value.filter((complaint) => complaint.status === complaintStatusFilter.value)
})

const loadAdminData = async () => {
  loading.value = true
  await Promise.all([
    fetchDashboardStats(),
    fetchUsers(),
    fetchMentorApplications(),
    fetchFreelancerApplications(),
    fetchComplaints(),
  ])
  loading.value = false
}

const fetchDashboardStats = async () => {
  try {
    const response = await fetch('/api/admin/dashboard-stats', { headers: authHeaders() })
    if (!response.ok) throw new Error('Не удалось загрузить статистику')
    stats.value = await response.json()
  } catch (error) {
    notificationStore.error(error.message)
  }
}

const fetchUsers = async () => {
  try {
    const queryString = buildQueryString(usersFilters.value)
    const response = await fetch(`/api/admin/users?${queryString}`, { headers: authHeaders() })
    if (!response.ok) throw new Error('Не удалось загрузить пользователей')
    const data = await response.json()
    users.value = data.data
    usersPagination.value = data.pagination
    selectedRoles.value = {}
    data.data.forEach((userItem) => {
      selectedRoles.value[userItem.id] = userItem.roles.map(r => r.name || r)
    })
  } catch (error) {
    notificationStore.error(error.message)
  }
}

const fetchMentorApplications = async () => {
  try {
    const queryString = buildQueryString(mentorFilters.value)
    const response = await fetch(`/api/admin/mentor-applications?${queryString}`, { headers: authHeaders() })
    if (!response.ok) throw new Error('Не удалось загрузить заявки менторов')
    const data = await response.json()
    mentorApplications.value = data.data
    mentorPagination.value = data.pagination
  } catch (error) {
    notificationStore.error(error.message)
  }
}

const fetchFreelancerApplications = async () => {
  try {
    const queryString = buildQueryString(freelancerFilters.value)
    const response = await fetch(`/api/admin/freelancer-applications?${queryString}`, { headers: authHeaders() })
    if (!response.ok) throw new Error('Не удалось загрузить заявки фрилансеров')
    const data = await response.json()
    freelancerApplications.value = data.data
    freelancerPagination.value = data.pagination
  } catch (error) {
    notificationStore.error(error.message)
  }
}

const fetchComplaints = async () => {
  try {
    const response = await fetch('/api/admin/complaints', { headers: authHeaders() })
    if (!response.ok) throw new Error('Не удалось загрузить жалобы')
    complaints.value = await response.json()
  } catch (error) {
    notificationStore.error(error.message)
  }
}

const fetchOrders = async () => {
  try {
    const queryString = buildQueryString(ordersFilters.value)
    const response = await fetch(`/api/admin/orders?${queryString}`, { headers: authHeaders() })
    if (!response.ok) throw new Error('Не удалось загрузить заказы')
    const data = await response.json()
    orders.value = data.data
    ordersPagination.value = data.pagination
  } catch (error) {
    notificationStore.error(error.message)
  }
}

const fetchReviews = async () => {
  try {
    const queryString = buildQueryString(reviewsFilters.value)
    const response = await fetch(`/api/admin/reviews?${queryString}`, { headers: authHeaders() })
    if (!response.ok) throw new Error('Не удалось загрузить отзывы')
    const data = await response.json()
    reviews.value = data.data
    reviewsPagination.value = data.pagination
  } catch (error) {
    notificationStore.error(error.message)
  }
}

const saveRoles = async (user) => {
  try {
    const response = await fetch(`/api/admin/users/${user.id}/roles`, {
      method: 'PUT',
      headers: authHeaders(),
      body: JSON.stringify({ roles: selectedRoles.value[user.id] || [] }),
    })
    if (!response.ok) throw new Error('Не удалось сохранить роли')
    await fetchUsers()
    notificationStore.success('Роли сохранены')
  } catch (error) {
    notificationStore.error(error.message)
  }
}

const isCurrentUser = (userItem) => Number(userItem?.id) === Number(user.value?.id)

const banUser = async (user) => {
  if (isCurrentUser(user)) {
    notificationStore.error('Вы не можете заблокировать свой аккаунт')
    return
  }

  banFormData.value = {
    user,
    reason: '',
  }
  banModalVisible.value = true
}

const closeBanModal = () => {
  banModalVisible.value = false
  banFormData.value = {
    user: null,
    reason: '',
  }
}

const submitBan = async () => {
  const targetUser = banFormData.value.user
  const reason = banFormData.value.reason.trim()

  if (!targetUser) return

  if (isCurrentUser(targetUser)) {
    notificationStore.error('Вы не можете заблокировать свой аккаунт')
    closeBanModal()
    return
  }

  if (!reason) {
    notificationStore.error('Укажите причину блокировки')
    return
  }

  try {
    const response = await fetch(`/api/admin/users/${targetUser.id}/ban`, {
      method: 'POST',
      headers: authHeaders(),
      body: JSON.stringify({ reason }),
    })
    if (!response.ok) {
      const data = await response.json().catch(() => ({}))
      throw new Error(data.message || 'Не удалось заблокировать пользователя')
    }
    await fetchUsers()
    closeBanModal()
    notificationStore.success('Пользователь заблокирован')
  } catch (error) {
    notificationStore.error(error.message)
  }
}

const unbanUser = async (user) => {
  try {
    const response = await fetch(`/api/admin/users/${user.id}/unban`, {
      method: 'POST',
      headers: authHeaders(),
    })
    if (!response.ok) throw new Error('Не удалось разблокировать пользователя')
    await fetchUsers()
    notificationStore.success('Пользователь разблокирован')
  } catch (error) {
    notificationStore.error(error.message)
  }
}

const approveMentor = async (application) => {
  try {
    const response = await fetch(`/api/admin/mentor-applications/${application.id}/approve`, {
      method: 'POST',
      headers: authHeaders(),
    })
    if (!response.ok) throw new Error('Не удалось одобрить заявку')
    await fetchMentorApplications()
    await fetchUsers()
    notificationStore.success('Заявка ментора одобрена')
  } catch (error) {
    notificationStore.error(error.message)
  }
}

const rejectMentor = async (application) => {
  try {
    const response = await fetch(`/api/admin/mentor-applications/${application.id}/reject`, {
      method: 'POST',
      headers: authHeaders(),
    })
    if (!response.ok) throw new Error('Не удалось отклонить заявку')
    await fetchMentorApplications()
    notificationStore.success('Заявка ментора отклонена')
  } catch (error) {
    notificationStore.error(error.message)
  }
}

const approveFreelancer = async (application) => {
  try {
    const response = await fetch(`/api/admin/freelancer-applications/${application.id}/approve`, {
      method: 'POST',
      headers: authHeaders(),
    })
    if (!response.ok) throw new Error('Не удалось одобрить заявку')
    await fetchFreelancerApplications()
    await fetchUsers()
    notificationStore.success('Заявка фрилансера одобрена')
  } catch (error) {
    notificationStore.error(error.message)
  }
}

const rejectFreelancer = async (application) => {
  try {
    const response = await fetch(`/api/admin/freelancer-applications/${application.id}/reject`, {
      method: 'POST',
      headers: authHeaders(),
    })
    if (!response.ok) throw new Error('Не удалось отклонить заявку')
    await fetchFreelancerApplications()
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
    const response = await fetch(`/api/admin/complaints/${warnFormData.value.complaint.id}/warn`, {
      method: 'POST',
      headers: authHeaders(),
      body: JSON.stringify({ reason: warnFormData.value.reason.trim() }),
    })
    const data = await response.json().catch(() => ({}))
    if (!response.ok) throw new Error(data.message || 'Не удалось выдать предупреждение')
    notificationStore.success(data.message || 'Предупреждение выдано')
    closeWarnModal()
    await fetchComplaints()
  } catch (error) {
    notificationStore.error(error.message)
  }
}

const rejectComplaint = async (complaint) => {
  try {
    const response = await fetch(`/api/admin/complaints/${complaint.id}/reject`, {
      method: 'POST',
      headers: authHeaders(),
      body: JSON.stringify({ reason: 'Жалоба отклонена' }),
    })
    const data = await response.json().catch(() => ({}))
    if (!response.ok) throw new Error(data.message || 'Не удалось отклонить жалобу')
    notificationStore.success(data.message || 'Жалоба отклонена')
    await fetchComplaints()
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

const deleteOrder = async (order) => {
  try {
    const response = await fetch(`/api/admin/orders/${order.id}/delete`, {
      method: 'POST',
      headers: authHeaders(),
    })
    const data = await response.json().catch(() => ({}))
    if (!response.ok) throw new Error(data.message || 'Не удалось удалить заказ')
    await Promise.all([fetchOrders(), fetchDashboardStats()])
    notificationStore.success(data.message || 'Заказ удалён')
  } catch (error) {
    notificationStore.error(error.message)
  }
}

const restoreOrder = async (order) => {
  try {
    const response = await fetch(`/api/admin/orders/${order.id}/restore`, {
      method: 'POST',
      headers: authHeaders(),
    })
    const data = await response.json().catch(() => ({}))
    if (!response.ok) throw new Error(data.message || 'Не удалось восстановить заказ')
    await Promise.all([fetchOrders(), fetchDashboardStats()])
    notificationStore.success(data.message || 'Заказ восстановлен')
  } catch (error) {
    notificationStore.error(error.message)
  }
}

const approveOrder = async (order) => {
  try {
    const response = await fetch(`/api/admin/orders/${order.id}/approve`, {
      method: 'POST',
      headers: authHeaders(),
    })
    const data = await response.json().catch(() => ({}))
    if (!response.ok) throw new Error(data.message || 'Не удалось одобрить заказ')
    await Promise.all([fetchOrders(), fetchDashboardStats()])
    notificationStore.success(data.message || 'Заказ одобрен')
  } catch (error) {
    notificationStore.error(error.message)
  }
}

const rejectOrder = async (order) => {
  try {
    const response = await fetch(`/api/admin/orders/${order.id}/reject`, {
      method: 'POST',
      headers: authHeaders(),
      body: JSON.stringify({ reason: 'Заказ не прошёл модерацию' }),
    })
    const data = await response.json().catch(() => ({}))
    if (!response.ok) throw new Error(data.message || 'Не удалось отклонить заказ')
    await Promise.all([fetchOrders(), fetchDashboardStats()])
    notificationStore.success(data.message || 'Заказ отклонён')
  } catch (error) {
    notificationStore.error(error.message)
  }
}

const approveReview = async (review) => {
  try {
    const response = await fetch(`/api/admin/reviews/${review.id}/approve`, {
      method: 'POST',
      headers: authHeaders(),
    })
    if (!response.ok) throw new Error('Не удалось одобрить отзыв')
    await fetchReviews()
    notificationStore.success('Отзыв одобрен')
  } catch (error) {
    notificationStore.error(error.message)
  }
}

const rejectReview = (review) => {
  reviewRejectFormData.value = {
    review,
    reason: '',
  }
  reviewRejectModalVisible.value = true
}

const closeReviewRejectModal = () => {
  reviewRejectModalVisible.value = false
  reviewRejectFormData.value = {
    review: null,
    reason: '',
  }
}

const submitReviewReject = async () => {
  const review = reviewRejectFormData.value.review
  if (!review) return

  try {
    const response = await fetch(`/api/admin/reviews/${review.id}/reject`, {
      method: 'POST',
      headers: authHeaders(),
      body: JSON.stringify({ reason: reviewRejectFormData.value.reason.trim() || null }),
    })
    if (!response.ok) throw new Error('Не удалось отклонить отзыв')
    await fetchReviews()
    closeReviewRejectModal()
    notificationStore.success('Отзыв отклонён')
  } catch (error) {
    notificationStore.error(error.message)
  }
}

const changePage = (section, newPage) => {
  if (section === 'users') {
    usersFilters.value.page = newPage
    fetchUsers()
  } else if (section === 'mentor') {
    mentorFilters.value.page = newPage
    fetchMentorApplications()
  } else if (section === 'freelancer') {
    freelancerFilters.value.page = newPage
    fetchFreelancerApplications()
  } else if (section === 'orders') {
    ordersFilters.value.page = newPage
    fetchOrders()
  } else if (section === 'reviews') {
    reviewsFilters.value.page = newPage
    fetchReviews()
  }
}

const resetFiltersAndFetch = (section) => {
  if (section === 'users') {
    usersFilters.value.page = 1
    fetchUsers()
  } else if (section === 'mentor') {
    mentorFilters.value.page = 1
    fetchMentorApplications()
  } else if (section === 'freelancer') {
    freelancerFilters.value.page = 1
    fetchFreelancerApplications()
  } else if (section === 'orders') {
    ordersFilters.value.page = 1
    fetchOrders()
  } else if (section === 'reviews') {
    reviewsFilters.value.page = 1
    fetchReviews()
  }
}

const openApplicationModal = (application, type) => {
  modalApplication.value = application
  modalType.value = type
  modalVisible.value = true
}

const closeModal = () => {
  modalVisible.value = false
  modalApplication.value = null
  modalType.value = ''
}

const handleLogout = async () => {
  await authStore.logout()
  router.push('/login')
}

onMounted(async () => {
  activateTheme(themeMode.value)
  checkIfMobile()
  window.addEventListener('resize', checkIfMobile)
  await loadAdminData()
})
</script>

<template>
  <div class="admin-dashboard">
    <div v-if="isMobileDevice" class="mobile-warning-container">
      <div class="mobile-warning">
        <div class="warning-icon">⚠️</div>
        <h2>Доступ с компьютера</h2>
        <p>Административная панель доступна только с компьютера или планшета в горизонтальной ориентации.</p>
        <p class="warning-hint">Пожалуйста, откройте панель администратора на ПК для полного функционала.</p>
        <button class="btn btn-danger logout-btn" @click="handleLogout">Выход</button>
      </div>
    </div>

    <div v-else class="admin-dashboard-content">
      <div class="admin-top">
      <div class="admin-top-left">
        <div class="user-card">
          <div class="user-avatar">
            <img v-if="avatarUrl" :src="avatarUrl" :alt="`Аватар ${displayName}`" />
            <span v-else>{{ displayName.value?.charAt(0)?.toUpperCase() || 'U' }}</span>
          </div>
          <div>
            <p class="user-name">{{ displayName }}</p>
          </div>
        </div>
        <div class="tab-buttons">
          <button :class="{ active: activeTab === 'overview' }" @click="activeTab = 'overview'">Обзор</button>
          <button :class="{ active: activeTab === 'users' }" @click="activeTab = 'users'">Пользователи</button>
          <button :class="{ active: activeTab === 'mentor-apps' }" @click="activeTab = 'mentor-apps'">Менторы</button>
          <button :class="{ active: activeTab === 'freelancer-apps' }" @click="activeTab = 'freelancer-apps'">Фрилансеры</button>
          <button :class="{ active: activeTab === 'orders' }" @click="() => { activeTab = 'orders'; fetchOrders() }">Заказы</button>
          <button :class="{ active: activeTab === 'reviews' }" @click="() => { activeTab = 'reviews'; fetchReviews() }">Отзывы</button>
          <button :class="{ active: activeTab === 'complaints' }" @click="activeTab = 'complaints'">Жалобы</button>
        </div>
      </div>
      <div class="admin-top-actions">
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

    <div v-if="loading" class="loading-state">Загрузка admin-данных...</div>

    <div v-if="!loading">
      <section v-if="activeTab === 'overview'" class="panel">
        <div class="stats-grid">
          <div class="stat-card">
            <h3>Всего пользователей</h3>
            <p>{{ stats.totalUsers }}</p>
          </div>
          <div class="stat-card">
            <h3>Администраторов</h3>
            <p>{{ stats.admins }}</p>
          </div>
          <div class="stat-card">
            <h3>Заблокировано</h3>
            <p>{{ stats.bannedUsers }}</p>
          </div>
          <div class="stat-card">
            <h3>Заявок менторов</h3>
            <p>{{ stats.pendingMentorApplications }}</p>
          </div>
          <div class="stat-card">
            <h3>Заявок фрилансеров</h3>
            <p>{{ stats.pendingFreelancerApplications }}</p>
          </div>
        </div>

        <div class="analytics-grid">
          <div class="chart-card">
            <div class="chart-card-header">
              <div>
                <h3>Заказы</h3>
                <span>{{ stats.orders?.total || 0 }} всего</span>
              </div>
            </div>
            <div v-if="orderChartRows.length === 0" class="empty-state">Нет данных по заказам.</div>
            <div v-else class="bar-chart">
              <div v-for="row in orderChartRows" :key="row.label" class="chart-row">
                <div class="chart-row-meta">
                  <span>{{ row.label }}</span>
                  <strong>{{ row.value }}</strong>
                </div>
                <div class="chart-track">
                  <div class="chart-fill" :style="{ width: `${row.percent}%` }"></div>
                </div>
              </div>
            </div>
          </div>

          <div class="chart-card">
            <div class="chart-card-header">
              <div>
                <h3>Заявки</h3>
                <span>
                  {{
                    (stats.applications?.mentor?.total || 0)
                    + (stats.applications?.freelancer?.total || 0)
                    + (stats.applications?.orders?.total || 0)
                  }} всего
                </span>
              </div>
            </div>
            <div class="bar-chart">
              <div v-for="row in applicationChartRows" :key="row.label" class="chart-row">
                <div class="chart-row-meta">
                  <span>{{ row.label }}</span>
                  <strong>{{ row.value }}</strong>
                </div>
                <div class="chart-track">
                  <div class="chart-fill chart-fill-secondary" :style="{ width: `${row.percent}%` }"></div>
                </div>
              </div>
            </div>
          </div>

          <div class="chart-card commission-card">
            <div class="chart-card-header">
              <div>
                <h3>Комиссия платформы</h3>
                <span>По завершённым операциям</span>
              </div>
            </div>
            <div class="commission-total">{{ $formatCurrency(commissionTotal) }}</div>
            <div class="commission-note">
              Ожидает завершения: <strong>{{ $formatCurrency(commissionPending) }}</strong>
            </div>
          </div>
        </div>
      </section>

      <section v-if="activeTab === 'users'" class="panel">
        <div class="panel-heading">
          <h2>Управление пользователями</h2>
        </div>
        <div class="filters-row">
          <input
            v-model="usersFilters.search"
            type="text"
            placeholder="Поиск по имени или email..."
            class="filter-input"
            @keyup.enter="resetFiltersAndFetch('users')"
          />
          <select v-model="usersFilters.role" class="filter-select" @change="resetFiltersAndFetch('users')">
            <option value="">Все роли</option>
            <option value="user">User</option>
            <option value="mentor">Mentor</option>
            <option value="freelancer">Freelancer</option>
            <option value="moderator">Moderator</option>
            <option value="admin">Admin</option>
          </select>
          <select v-model="usersFilters.status" class="filter-select" @change="resetFiltersAndFetch('users')">
            <option value="">Все статусы</option>
            <option value="active">Активные</option>
            <option value="banned">Заблокированные</option>
          </select>
        </div>
        <table class="admin-table">
          <thead>
            <tr>
              <th>Имя</th>
              <th>Email</th>
              <th>Роли</th>
              <th class="order-status-column">Статус</th>
              <th>Действия</th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="userItem in users" :key="userItem.id">
              <td>{{ userItem.name }}</td>
              <td>{{ userItem.email }}</td>
              <td>
                <select v-model="selectedRoles[userItem.id]" multiple class="roles-select">
                  <option v-for="role in roleOptions" :key="role" :value="role">{{ role }}</option>
                </select>
              </td>
              <td>
                <span :class="userItem.is_banned ? 'status-banned' : 'status-active'">
                  {{ userItem.is_banned ? 'Заблокирован' : 'Активен' }}
                </span>
              </td>
              <td class="actions-cell">
                <div class="actions-cell-content">
                  <button class="btn btn-secondary" @click="saveRoles(userItem)">Сохранить роли</button>
                  <div v-if="!userItem.is_banned && isCurrentUser(userItem)" class="unavailable-action">
                    <button
                      class="btn btn-unavailable"
                      disabled
                      title="Нельзя заблокировать свой аккаунт"
                    >
                      Недоступно
                    </button>
                    <span>Это ваш аккаунт</span>
                  </div>
                  <button
                    v-else-if="!userItem.is_banned"
                    class="btn btn-danger"
                    @click="banUser(userItem)"
                  >
                    Заблокировать
                  </button>
                  <button v-else class="btn btn-primary" @click="unbanUser(userItem)">Разблокировать</button>
                </div>
              </td>
            </tr>
          </tbody>
        </table>
        <div v-if="usersPagination.total" class="pagination">
          <button
            v-for="page in usersPagination.last_page"
            :key="page"
            :class="{ active: page === usersPagination.current_page }"
            @click="changePage('users', page)"
            class="pagination-btn"
          >
            {{ page }}
          </button>
        </div>
      </section>

      <section v-if="activeTab === 'mentor-apps'" class="panel">
        <div class="panel-heading">
          <h2>Заявки менторов</h2>
        </div>
        <div class="filters-row">
          <input
            v-model="mentorFilters.search"
            type="text"
            placeholder="Поиск по имени..."
            class="filter-input"
            @keyup.enter="resetFiltersAndFetch('mentor')"
          />
          <select v-model="mentorFilters.status" class="filter-select" @change="resetFiltersAndFetch('mentor')">
            <option value="">Все статусы</option>
            <option value="pending">На рассмотрении</option>
            <option value="approved">Одобрено</option>
            <option value="rejected">Отклонено</option>
          </select>
        </div>
        <table class="admin-table">
          <thead>
            <tr>
              <th>Пользователь</th>
              <th>Email</th>
              <th>Статус</th>
              <th>Действия</th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="app in mentorApplications" :key="app.id">
              <td>{{ app.user?.name || 'N/A' }}</td>
              <td>{{ app.user?.email || 'N/A' }}</td>
              <td><span :class="`status-${app.status}`">{{ formatStatusLabel(app.status) }}</span></td>
              <td class="actions-cell">
                <button class="btn btn-primary" @click="openApplicationModal(app, 'mentor')">Просмотр</button>
                <button v-if="app.status === 'pending'" class="btn btn-success" @click="approveMentor(app)">Одобрить</button>
                <button v-if="app.status === 'pending'" class="btn btn-danger" @click="rejectMentor(app)">Отклонить</button>
              </td>
            </tr>
          </tbody>
        </table>
        <div v-if="mentorPagination.total" class="pagination">
          <button
            v-for="page in mentorPagination.last_page"
            :key="page"
            :class="{ active: page === mentorPagination.current_page }"
            @click="changePage('mentor', page)"
            class="pagination-btn"
          >
            {{ page }}
          </button>
        </div>
      </section>

      <section v-if="activeTab === 'freelancer-apps'" class="panel">
        <div class="panel-heading">
          <h2>Заявки фрилансеров</h2>
        </div>
        <div class="filters-row">
          <input
            v-model="freelancerFilters.search"
            type="text"
            placeholder="Поиск по имени..."
            class="filter-input"
            @keyup.enter="resetFiltersAndFetch('freelancer')"
          />
          <select v-model="freelancerFilters.status" class="filter-select" @change="resetFiltersAndFetch('freelancer')">
            <option value="">Все статусы</option>
            <option value="pending">На рассмотрении</option>
            <option value="approved">Одобрено</option>
            <option value="rejected">Отклонено</option>
          </select>
        </div>
        <table class="admin-table">
          <thead>
            <tr>
              <th>Пользователь</th>
              <th>Email</th>
              <th>Навыки</th>
              <th>Статус</th>
              <th>Действия</th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="app in freelancerApplications" :key="app.id">
              <td>{{ app.user?.name || 'N/A' }}</td>
              <td>{{ app.user?.email || 'N/A' }}</td>
              <td>{{ app.skills?.join(', ') || 'N/A' }}</td>
              <td><span :class="`status-${app.status}`">{{ formatStatusLabel(app.status) }}</span></td>
              <td class="actions-cell">
                <button class="btn btn-primary" @click="openApplicationModal(app, 'freelancer')">Просмотр</button>
                <button v-if="app.status === 'pending'" class="btn btn-success" @click="approveFreelancer(app)">Одобрить</button>
                <button v-if="app.status === 'pending'" class="btn btn-danger" @click="rejectFreelancer(app)">Отклонить</button>
              </td>
            </tr>
          </tbody>
        </table>
        <div v-if="freelancerPagination.total" class="pagination">
          <button
            v-for="page in freelancerPagination.last_page"
            :key="page"
            :class="{ active: page === freelancerPagination.current_page }"
            @click="changePage('freelancer', page)"
            class="pagination-btn"
          >
            {{ page }}
          </button>
        </div>
      </section>

      <section v-if="activeTab === 'orders'" class="panel">
        <div class="panel-heading">
          <h2>Управление заказами</h2>
        </div>
        <div class="filters-row">
          <input
            v-model="ordersFilters.search"
            type="text"
            placeholder="Поиск по названию или описанию..."
            class="filter-input"
            @keyup.enter="resetFiltersAndFetch('orders')"
          />
          <select v-model="ordersFilters.status" class="filter-select" @change="resetFiltersAndFetch('orders')">
            <option value="">Все статусы</option>
            <option value="pending">На модерации</option>
            <option value="open">Открытые</option>
            <option value="applied">Есть отклики</option>
            <option value="in_progress">В работе</option>
            <option value="completed">Завершённые</option>
            <option value="cancelled">Отменённые</option>
          </select>
          <label class="filter-checkbox">
            <input
              v-model="ordersFilters.showDeleted"
              type="checkbox"
              @change="resetFiltersAndFetch('orders')"
            />
            <span class="filter-checkbox__box" aria-hidden="true"></span>
            <span class="filter-checkbox__label">Показать удалённые</span>
          </label>
        </div>
        <table class="admin-table orders-admin-table">
          <thead>
            <tr>
              <th>Название</th>
              <th>Клиент</th>
              <th>Статус</th>
              <th>Бюджет</th>
              <th class="actions-cell">Действия</th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="order in orders" :key="order.id" :class="order.is_deleted ? 'deleted-row' : ''">
              <td>{{ order.title }}</td>
              <td>{{ order.client?.name || 'N/A' }}</td>
              <td class="order-status-column">
                <span :class="`status-${order.status}`">
                  {{ formatOrderStatusLabel(order.status) }}
                </span>
                <span v-if="order.is_deleted" class="deleted-tag">УДАЛЁН</span>
              </td>
              <td>{{ order.budget }} ₽</td>
              <td class="actions-cell">
                <div v-if="!order.is_deleted" class="actions-cell-content">
                  <button class="btn btn-primary" @click="openApplicationModal(order, 'order')">Просмотр</button>
                  <template v-if="!order.is_deleted && order.status === 'pending'">
                    <button class="btn btn-success" @click="approveOrder(order)">Одобрить</button>
                    <button class="btn btn-secondary" @click="rejectOrder(order)">Отклонить</button>
                  </template>
                  <button class="btn btn-danger" @click="deleteOrder(order)">Удалить</button>
                </div>
                <div v-else class="actions-cell-content">
                  <button class="btn btn-primary" @click="openApplicationModal(order, 'order')">Просмотр</button>
                  <button class="btn btn-primary" @click="restoreOrder(order)">Восстановить</button>
                </div>
              </td>
            </tr>
          </tbody>
        </table>
        <div v-if="ordersPagination.total" class="pagination">
          <button
            v-for="page in ordersPagination.last_page"
            :key="page"
            :class="{ active: page === ordersPagination.current_page }"
            @click="changePage('orders', page)"
            class="pagination-btn"
          >
            {{ page }}
          </button>
        </div>
      </section>

      <section v-if="activeTab === 'reviews'" class="panel">
        <div class="panel-heading">
          <h2>Модерация отзывов</h2>
        </div>
        <div class="filters-row">
          <input
            v-model="reviewsFilters.search"
            type="text"
            placeholder="Поиск по автору или содержанию..."
            class="filter-input"
            @keyup.enter="resetFiltersAndFetch('reviews')"
          />
          <select v-model="reviewsFilters.moderationStatus" class="filter-select" @change="resetFiltersAndFetch('reviews')">
            <option value="pending">На рассмотрении</option>
            <option value="approved">Одобрено</option>
            <option value="rejected">Отклонено</option>
          </select>
        </div>
        <table class="admin-table">
          <thead>
            <tr>
              <th>Автор</th>
              <th>Рейтинг</th>
              <th>Содержание</th>
              <th>Статус</th>
              <th>Действия</th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="review in reviews" :key="review.id">
              <td>{{ review.reviewer?.name || 'N/A' }}</td>
              <td>
                <span class="rating-stars">
                  {{ '★'.repeat(review.rating) }}{{ '☆'.repeat(5 - review.rating) }}
                </span>
                {{ review.rating }}/5
              </td>
              <td class="review-comment">{{ review.comment?.substring(0, 50) }}...</td>
              <td>
                <span :class="`status-${review.moderation_status}`">
                  {{ moderationStatusLabels[review.moderation_status] }}
                </span>
              </td>
              <td class="actions-cell">
                <button v-if="review.moderation_status === 'pending'" class="btn btn-success" @click="approveReview(review)">Одобрить</button>
                <button v-if="review.moderation_status === 'pending'" class="btn btn-danger" @click="rejectReview(review)">Отклонить</button>
                <button class="btn btn-secondary" @click="openApplicationModal(review, 'review')">Просмотр</button>
              </td>
            </tr>
          </tbody>
        </table>
        <div v-if="reviewsPagination.total" class="pagination">
          <button
            v-for="page in reviewsPagination.last_page"
            :key="page"
            :class="{ active: page === reviewsPagination.current_page }"
            @click="changePage('reviews', page)"
            class="pagination-btn"
          >
            {{ page }}
          </button>
        </div>
      </section>

      <section v-if="activeTab === 'complaints'" class="panel">
        <div class="panel-heading">
          <div>
            <h2>Жалобы пользователей</h2>
            <p>Все жалобы, включая активные, отклонённые и завершённые модераторами.</p>
          </div>
          <select v-model="complaintStatusFilter" class="filter-select">
            <option value="all">Все статусы</option>
            <option value="pending">Ожидают</option>
            <option value="reviewing">На рассмотрении</option>
            <option value="completed">Завершённые</option>
            <option value="rejected">Отклонённые</option>
          </select>
        </div>

        <div class="application-list">
          <div v-if="filteredComplaints.length === 0" class="empty-state">Жалоб с таким фильтром нет.</div>
          <div v-for="complaint in filteredComplaints" :key="complaint.id" class="application-card complaint-card">
            <div class="application-info">
              <strong>
                {{ complaint.complainant?.name || 'Пользователь' }}
                пожаловался на
                {{ complaint.accused?.name || 'пользователя' }}
              </strong>
              <p>Тип: <span class="status-pill">{{ complaintTypeLabels[complaint.type] || complaint.type }}</span></p>
              <p>Статус: <span class="status-pill">{{ formatStatusLabel(complaint.status) }}</span></p>
              <p v-if="complaint.resolution_notes">
                Решение: <span class="complaint-resolution">{{ complaint.resolution_notes }}</span>
              </p>
              <div class="complaint-description">
                {{ complaint.description }}
              </div>
            </div>
            <div class="application-actions">
              <span v-if="complaint.warnings_count" class="status-pill">
                Предупреждение уже выдано
              </span>
              <template v-else-if="['pending', 'reviewing'].includes(complaint.status)">
                <button class="btn btn-warning" @click="warnComplaint(complaint)">
                  Выдать предупреждение
                </button>
                <button class="btn btn-danger" @click="rejectComplaint(complaint)">
                  Отклонить
                </button>
              </template>
              <span v-else class="status-pill">
                Жалоба обработана
              </span>
            </div>
          </div>
        </div>
      </section>

      <div v-if="banModalVisible" class="modal-overlay" @click.self="closeBanModal">
        <div class="modal-content">
          <div class="modal-header">
            <h3>Заблокировать пользователя</h3>
            <button type="button" class="modal-close" @click="closeBanModal">×</button>
          </div>
          <div class="modal-body">
            <p v-if="banFormData.user" class="modal-info">
              Пользователь: <strong>{{ banFormData.user.name || 'Не указан' }}</strong>
            </p>
            <p v-if="banFormData.user" class="modal-info">
              Email: <strong>{{ banFormData.user.email || 'Не указан' }}</strong>
            </p>
            <label class="modal-field">
              <span>Причина блокировки:</span>
              <textarea
                v-model="banFormData.reason"
                rows="5"
                maxlength="255"
                placeholder="Опишите, почему пользователь заблокирован..."
                class="modal-textarea"
              ></textarea>
              <span class="char-count">{{ banFormData.reason.length }}/255</span>
            </label>
          </div>
          <div class="modal-actions">
            <button type="button" class="btn btn-secondary" @click="closeBanModal">Отмена</button>
            <button type="button" class="btn btn-danger" @click="submitBan">Заблокировать</button>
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

      <div v-if="reviewRejectModalVisible" class="modal-overlay" @click.self="closeReviewRejectModal">
        <div class="modal-content">
          <div class="modal-header">
            <h3>Отклонить отзыв</h3>
            <button type="button" class="modal-close" @click="closeReviewRejectModal">×</button>
          </div>
          <div class="modal-body">
            <p class="modal-info">
              Причина необязательна, но поможет пользователю понять решение модерации.
            </p>
            <label class="modal-field">
              <span>Причина отклонения:</span>
              <textarea
                v-model="reviewRejectFormData.reason"
                rows="5"
                maxlength="500"
                placeholder="Например: отзыв нарушает правила или не относится к пользователю..."
                class="modal-textarea"
              ></textarea>
              <span class="char-count">{{ reviewRejectFormData.reason.length }}/500</span>
            </label>
          </div>
          <div class="modal-actions">
            <button type="button" class="btn btn-secondary" @click="closeReviewRejectModal">Отмена</button>
            <button type="button" class="btn btn-danger" @click="submitReviewReject">Отклонить</button>
          </div>
        </div>
      </div>

      <div v-if="modalVisible" class="modal-overlay" @click.self="closeModal">
        <div class="modal-content">
          <div class="modal-header">
            <h3>
              {{ 
                modalType === 'mentor' 
                  ? 'Заявка на роль ментора' 
                  : modalType === 'freelancer' 
                  ? 'Заявка на роль фрилансера'
                  : modalType === 'order'
                  ? 'Просмотр заказа'
                  : 'Просмотр отзыва'
              }}
            </h3>
            <button class="modal-close" @click="closeModal">×</button>
          </div>
          <div class="modal-body" v-if="modalApplication">
            <!-- Mentor Application -->
            <template v-if="modalType === 'mentor'">
              <p><strong>Пользователь:</strong> {{ modalApplication.user.name }} ({{ modalApplication.user.email }})</p>
              <p><strong>Статус:</strong> {{ formatApplicationStatusLabel(modalApplication.status) }}</p>
              <p><strong>Направления:</strong> {{ modalApplication.categories.join(', ') }}</p>
              <div class="modal-field">
                <strong>Опыт:</strong>
                <div class="modal-text">
                  {{ modalApplication.experience_description || 'Описание опыта не указано' }}
                </div>
              </div>
              <div v-if="modalApplication.diploma_photo_url" class="modal-image-wrapper">
                <strong>Диплом:</strong>
                <img :src="modalApplication.diploma_photo_url" alt="Diploma photo" class="modal-image" />
              </div>
              <p v-else-if="modalApplication.diploma_photo"><strong>Диплом:</strong> {{ modalApplication.diploma_photo }}</p>
            </template>
            
            <!-- Freelancer Application -->
            <template v-else-if="modalType === 'freelancer'">
              <p><strong>Пользователь:</strong> {{ modalApplication.user.name }} ({{ modalApplication.user.email }})</p>
              <p><strong>Статус:</strong> {{ formatApplicationStatusLabel(modalApplication.status) }}</p>
              <p><strong>Портфолио:</strong> <a :href="modalApplication.portfolio_link" target="_blank" rel="noopener noreferrer">{{ modalApplication.portfolio_link }}</a></p>
              <p><strong>Навыки:</strong> {{ modalApplication.skills.join(', ') }}</p>
            </template>
            
            <!-- Review -->
            <template v-else-if="modalType === 'review'">
              <div class="review-details">
                <p><strong>Автор:</strong> {{ modalApplication.reviewer?.name || 'N/A' }}</p>
                <p><strong>Оценка:</strong> 
                  <span class="rating-stars">
                    {{ '★'.repeat(modalApplication.rating) }}{{ '☆'.repeat(5 - modalApplication.rating) }}
                  </span>
                  {{ modalApplication.rating }}/5
                </p>
                <p><strong>Отзыв:</strong></p>
                <div class="modal-text">{{ modalApplication.comment }}</div>
                <p><strong>Статус модерации:</strong> <span :class="`status-${modalApplication.moderation_status}`">{{ moderationStatusLabels[modalApplication.moderation_status] }}</span></p>
                <p v-if="modalApplication.moderation_reason"><strong>Причина отклонения:</strong> {{ modalApplication.moderation_reason }}</p>
                <p v-if="modalApplication.moderated_by"><strong>Модератор:</strong> {{ modalApplication.moderatedBy?.name || 'N/A' }}</p>
              </div>
            </template>

            <!-- Order -->
            <template v-else-if="modalType === 'order'">
              <div class="review-details">
                <p><strong>Название:</strong> {{ modalApplication.title }}</p>
                <p><strong>Клиент:</strong> {{ modalApplication.client?.name || 'Не указан' }}</p>
                <p><strong>Фрилансер:</strong> {{ modalApplication.freelancer?.name || 'Не назначен' }}</p>
                <p>
                  <strong>Статус:</strong>
                  <span :class="`status-${modalApplication.status}`">{{ formatOrderStatusLabel(modalApplication.status) }}</span>
                </p>
                <p><strong>Направление:</strong> {{ modalApplication.direction || 'Не указано' }}</p>
                <p><strong>Бюджет:</strong> {{ modalApplication.budget }} ₽</p>
                <p><strong>Дедлайн:</strong> {{ formatDateLabel(modalApplication.deadline) }}</p>
                <p><strong>Описание:</strong></p>
                <div class="modal-text">{{ modalApplication.description || 'Описание не указано' }}</div>
              </div>
            </template>
          </div>
        </div>
      </div>
    </div>
    </div>
  </div>
</template>

<style scoped>
.admin-dashboard {
  padding: 2rem 0;
}

.admin-top {
  display: flex;
  justify-content: space-between;
  align-items: flex-start;
  gap: 1.5rem;
  margin-bottom: 1.5rem;
  flex-wrap: wrap;
}

.admin-top-left {
  display: flex;
  flex-direction: column;
  gap: 1rem;
  min-width: 0;
}

.user-card {
  display: flex;
  align-items: center;
  gap: 1rem;
  padding: 1rem 1.25rem;
  border-radius: 18px;
  background: var(--surface);
  border: 1px solid var(--border);
  color: var(--text);
}

.user-avatar {
  width: 48px;
  height: 48px;
  border-radius: 50%;
  background: var(--accent);
  display: grid;
  place-items: center;
  color: var(--bg);
  overflow: hidden;
  flex-shrink: 0;
}

.user-avatar img {
  width: 100%;
  height: 100%;
  object-fit: cover;
}

.user-name {
  font-weight: 700;
  margin: 0;
}

.user-email {
  margin: 0.25rem 0 0;
  color: var(--text-muted);
  font-size: 0.95rem;
}

.admin-top-actions {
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

.admin-top h1 {
  font-size: 2rem;
  margin-bottom: 0.5rem;
}

.tab-buttons {
  display: flex;
  flex-wrap: wrap;
  gap: 0.75rem;
}

.tab-buttons button {
  padding: 0.75rem 1rem;
  border: 1px solid var(--border);
  border-radius: 999px;
  cursor: pointer;
  background: var(--surface-light);
  color: var(--text);
}

.logout-button {
  min-width: 120px;
}

.tab-buttons button.active {
  background: var(--accent);
  color: var(--bg);
  border-color: transparent;
}

.loading-state {
  padding: 2rem;
  text-align: center;
  color: var(--text-muted);
}

.panel {
  background: var(--surface);
  border: 1px solid var(--border);
  border-radius: 18px;
  padding: 1.5rem;
  box-shadow: var(--shadow);
  color: var(--text);
}

.panel-heading {
  display: flex;
  justify-content: space-between;
  align-items: flex-start;
  gap: 1rem;
  margin-bottom: 1rem;
  flex-wrap: wrap;
}

.panel-heading h2 {
  margin: 0;
}

.panel-heading p {
  margin: 0.35rem 0 0;
  color: var(--text-muted);
}

.filter-select {
  min-width: 190px;
  border: 1px solid var(--border);
  border-radius: 999px;
  padding: 0.75rem 1rem;
  background: var(--surface-light);
  color: var(--text);
}

.stats-grid {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
  gap: 1rem;
  margin-bottom: 1.5rem;
}

.stat-card {
  padding: 1.5rem;
  border-radius: 18px;
  background: var(--surface-light);
  border: 1px solid var(--border);
  color: var(--text);
}

.stat-card h3 {
  font-size: 0.9rem;
  margin-bottom: 0.75rem;
  text-transform: uppercase;
  letter-spacing: 0.05em;
}

.stat-card p {
  font-size: 2rem;
  margin: 0;
}

.analytics-grid {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(260px, 1fr));
  gap: 1rem;
}

.chart-card {
  background: var(--surface-light);
  border: 1px solid var(--border);
  border-radius: 18px;
  padding: 1.25rem;
  min-height: 240px;
}

.chart-card-header {
  display: flex;
  justify-content: space-between;
  gap: 1rem;
  margin-bottom: 1rem;
}

.chart-card-header h3 {
  margin: 0;
  color: var(--text);
}

.chart-card-header span {
  display: inline-block;
  margin-top: 0.25rem;
  color: var(--text-muted);
  font-size: 0.9rem;
}

.bar-chart {
  display: grid;
  gap: 0.9rem;
}

.chart-row {
  display: grid;
  gap: 0.4rem;
}

.chart-row-meta {
  display: flex;
  justify-content: space-between;
  gap: 1rem;
  color: var(--text);
  font-size: 0.95rem;
}

.chart-row-meta span {
  color: var(--text-muted);
}

.chart-track {
  height: 0.75rem;
  overflow: hidden;
  border-radius: 999px;
  background: var(--surface);
  border: 1px solid var(--border);
}

.chart-fill {
  height: 100%;
  border-radius: inherit;
  background: var(--accent);
}

.chart-fill-secondary {
  background: #38bdf8;
}

.commission-card {
  display: flex;
  flex-direction: column;
  container-type: inline-size;
}

.commission-total {
  margin-top: auto;
  max-width: 100%;
  overflow: hidden;
  font-size: clamp(1.55rem, 13cqw, 3rem);
  line-height: 1.08;
  font-weight: 800;
  font-variant-numeric: tabular-nums;
  overflow-wrap: normal;
  text-overflow: ellipsis;
  white-space: nowrap;
  color: var(--text);
}

.commission-note {
  margin-top: 1rem;
  padding: 0.85rem 1rem;
  border-radius: 14px;
  background: var(--surface);
  color: var(--text-muted);
  border: 1px solid var(--border);
}

.commission-note strong {
  color: var(--text);
}

.admin-table {
  width: 100%;
  border-collapse: collapse;
  margin-top: 1rem;
}

.admin-table th,
.admin-table td {
  padding: 1rem;
  border-bottom: 1px solid var(--border);
  text-align: left;
  vertical-align: middle;
}

.admin-table th {
  color: var(--text-muted);
}

.roles-select {
  width: 100%;
  min-width: 160px;
  padding: 0.5rem;
  border: 1px solid var(--border);
  border-radius: 6px;
  font-size: 0.95rem;
  background: var(--surface-light);
  color: var(--text);
}

.actions-cell {
  vertical-align: middle;
}

.actions-cell-content {
  display: inline-flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 0.5rem;
}

.application-list {
  display: grid;
  gap: 1rem;
  margin-top: 1rem;
}

.application-card {
  display: flex;
  justify-content: space-between;
  gap: 1rem;
  padding: 1.25rem;
  border: 1px solid var(--border);
  border-radius: 16px;
  background: var(--surface-light);
  color: var(--text);
}

.application-card strong {
  display: block;
  margin-bottom: 0.5rem;
}

.application-card p {
  margin: 0.35rem 0;
  color: var(--text-muted);
}

.complaint-card {
  align-items: flex-start;
}

.complaint-description {
  max-width: 100%;
  margin-top: 0.75rem;
  padding: 1rem;
  border: 1px solid var(--border);
  border-radius: 14px;
  background: var(--surface);
  color: var(--text);
  white-space: pre-wrap;
  overflow-wrap: anywhere;
  word-break: break-word;
}

.complaint-resolution {
  color: var(--text);
}

.status-pill {
  display: inline-flex;
  align-items: center;
  width: fit-content;
  padding: 0.25rem 0.65rem;
  border-radius: 999px;
  background: var(--surface);
  border: 1px solid var(--border);
  color: var(--text);
  font-size: 0.85rem;
  font-weight: 700;
}

.application-actions {
  display: flex;
  flex-direction: column;
  gap: 0.75rem;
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
  max-height: min(90vh, 820px);
  width: 100%;
  padding: 1.5rem;
  box-shadow: var(--shadow);
  overflow: hidden;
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

.modal-body p {
  margin: 0.75rem 0;
  color: var(--text);
}

.modal-body {
  overflow-y: auto;
  padding-right: 0.35rem;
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
  margin-top: 1.5rem;
  justify-content: flex-end;
}

.modal-text {
  white-space: pre-wrap;
  overflow-wrap: anywhere;
  word-break: break-word;
  max-height: 260px;
  overflow-y: auto;
  background: var(--surface-light);
  border: 1px solid var(--border);
  border-radius: 12px;
  padding: 1rem;
  margin: 0.75rem 0;
  color: var(--text);
  max-width: 100%;
}

.modal-image-wrapper {
  margin-top: 1rem;
}

.modal-image {
  display: block;
  max-width: min(92%, 620px);
  max-height: 520px;
  object-fit: contain;
  border-radius: 12px;
  margin: 0.75rem auto 0;
  border: 1px solid var(--border);
}

.empty-state {
  color: var(--text-muted);
  padding: 1rem;
  text-align: center;
  border: 1px dashed var(--border);
  border-radius: 10px;
  background: var(--surface-light);
}

.btn {
  border: none;
  border-radius: 8px;
  padding: 0.75rem 1rem;
  font-weight: 600;
  cursor: pointer;
}

.btn-primary {
  background: var(--accent);
  color: var(--bg);
}

.btn-success {
  background: #22c55e;
  color: #ffffff;
}

.btn-danger {
  background: #f56565;
  color: white;
}

.btn-warning {
  background: #f59e0b;
  color: #111827;
}

.btn-secondary {
  background: var(--surface-light);
  color: var(--text);
  border: 1px solid var(--border);
}

.btn-unavailable {
  background: color-mix(in srgb, var(--surface-light) 72%, #64748b);
  color: var(--text-muted);
  border: 1px dashed color-mix(in srgb, var(--border) 70%, #94a3b8);
  cursor: not-allowed;
  opacity: 0.78;
}

.status-active {
  color: #16a34a;
  font-weight: 600;
}

.status-banned {
  color: #dc2626;
  font-weight: 600;
}

@media (max-width: 900px) {
  .admin-top {
    flex-direction: column;
  }

  .application-card {
    flex-direction: column;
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

.admin-dashboard-content {
  width: 100%;
}

/* Filters and Pagination */
.filters-row {
  display: flex;
  gap: 1rem;
  margin-bottom: 1.5rem;
  flex-wrap: wrap;
  align-items: center;
}

.filter-input,
.filter-select {
  padding: 0.65rem 1rem;
  border: 1px solid var(--border);
  border-radius: 8px;
  background: var(--surface);
  color: var(--text);
  font-size: 0.95rem;
  font-family: inherit;
  min-width: 150px;
}

.filter-input:focus,
.filter-select:focus {
  outline: none;
  border-color: var(--primary);
  box-shadow: 0 0 0 3px rgba(59, 130, 246, 0.1);
}

.filter-checkbox {
  display: inline-flex;
  align-items: center;
  gap: 0.65rem;
  min-height: 42px;
  padding: 0.65rem 1rem;
  border: 1px solid var(--border);
  border-radius: 999px;
  background: var(--surface);
  color: var(--text);
  cursor: pointer;
  user-select: none;
  transition: background 0.2s ease, border-color 0.2s ease, transform 0.2s ease;
}

.filter-checkbox:hover {
  background: var(--surface-light);
  border-color: var(--accent);
  transform: translateY(-1px);
}

.filter-checkbox input {
  position: absolute;
  width: 1px;
  height: 1px;
  opacity: 0;
  pointer-events: none;
}

.filter-checkbox__box {
  position: relative;
  display: inline-grid;
  place-items: center;
  width: 1.15rem;
  height: 1.15rem;
  margin: 0;
  flex-shrink: 0;
  border: 1px solid rgba(148, 163, 184, 0.55);
  border-radius: 5px;
  background: var(--surface-light);
  transition: background 0.2s ease, border-color 0.2s ease, box-shadow 0.2s ease;
}

.filter-checkbox__box::after {
  content: "";
  width: 0.55rem;
  height: 0.32rem;
  border-left: 2px solid var(--bg);
  border-bottom: 2px solid var(--bg);
  opacity: 0;
  transform: translateY(-1px) rotate(-45deg);
  transition: opacity 0.2s ease;
}

.filter-checkbox input:checked + .filter-checkbox__box {
  border-color: transparent;
  background: var(--accent);
}

.filter-checkbox input:checked + .filter-checkbox__box::after {
  opacity: 1;
}

.filter-checkbox input:focus-visible + .filter-checkbox__box {
  box-shadow: 0 0 0 3px rgba(226, 232, 240, 0.16);
}

.filter-checkbox__label {
  color: var(--text);
  font-size: 0.95rem;
  font-weight: 700;
}

.pagination {
  display: flex;
  gap: 0.5rem;
  margin-top: 1.5rem;
  flex-wrap: wrap;
  justify-content: center;
}

.pagination-btn {
  padding: 0.5rem 0.75rem;
  border: 1px solid var(--border);
  background: var(--surface);
  color: var(--text);
  border-radius: 6px;
  cursor: pointer;
  font-weight: 500;
  transition: all 0.2s;
}

.pagination-btn:hover {
  background: var(--surface-light);
  border-color: var(--primary);
}

.pagination-btn.active {
  background: var(--primary);
  color: white;
  border-color: var(--primary);
}

/* Table Enhancements */
.admin-table {
  width: 100%;
  border-collapse: collapse;
  margin-top: 1rem;
}

.admin-table thead {
  background: var(--surface-light);
}

.admin-table th {
  padding: 1rem;
  text-align: left;
  font-weight: 600;
  border-bottom: 2px solid var(--border);
  color: var(--text);
}

.admin-table td {
  padding: 0.85rem 1rem;
  border-bottom: 1px solid var(--border);
  color: var(--text);
}

.admin-table tbody tr:hover {
  background: var(--surface-light);
}

.admin-table tbody tr.deleted-row {
  opacity: 0.6;
  background: rgba(239, 68, 68, 0.05);
}

/* Status Classes */
.status-pending,
.status-on_hold,
.status-open,
.status-applied {
  background: rgba(245, 158, 11, 0.2);
  color: #d97706;
  padding: 0.35rem 0.75rem;
  border-radius: 6px;
  font-size: 0.85rem;
  font-weight: 500;
}

.status-approved,
.status-completed,
.status-active {
  background: rgba(34, 197, 94, 0.2);
  color: #16a34a;
  padding: 0.35rem 0.75rem;
  border-radius: 6px;
  font-size: 0.85rem;
  font-weight: 500;
}

.status-rejected,
.status-cancelled,
.status-banned {
  background: rgba(239, 68, 68, 0.2);
  color: #dc2626;
  padding: 0.35rem 0.75rem;
  border-radius: 6px;
  font-size: 0.85rem;
  font-weight: 500;
}

.status-in_progress {
  background: rgba(59, 130, 246, 0.2);
  color: #2563eb;
  padding: 0.35rem 0.75rem;
  border-radius: 6px;
  font-size: 0.85rem;
  font-weight: 500;
}

/* Delete/Moderation Tags */
.deleted-tag {
  display: inline-block;
  background: rgba(239, 68, 68, 0.2);
  color: #dc2626;
  padding: 0.25rem 0.5rem;
  border-radius: 4px;
  font-size: 0.75rem;
  font-weight: 700;
  margin-left: 0.5rem;
}

/* Review Specific */
.rating-stars {
  letter-spacing: 0.2rem;
  color: #f59e0b;
  margin-right: 0.25rem;
}

.review-comment {
  max-width: 300px;
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
  color: var(--text-muted);
}

/* Actions Cell */
.actions-cell {
  vertical-align: middle;
}

.actions-cell-content {
  display: inline-flex;
  gap: 0.5rem;
  flex-wrap: wrap;
  align-items: center;
}

.admin-table th.order-status-column,
.admin-table td.order-status-column {
  width: 150px;
  min-width: 150px;
}

.orders-admin-table th.actions-cell,
.orders-admin-table td.actions-cell {
  width: 210px;
  min-width: 210px;
  max-width: 210px;
}

.orders-admin-table .actions-cell-content {
  display: grid;
  grid-template-columns: repeat(2, minmax(0, 1fr));
  width: 100%;
  gap: 0.4rem;
}

.orders-admin-table .actions-cell .btn {
  width: 100%;
  min-width: 0;
  padding: 0.5rem 0.65rem;
  font-size: 0.8rem;
  white-space: nowrap;
}

.admin-table td.order-status-column span[class^='status-'],
.admin-table td.order-status-column span[class*=' status-'] {
  display: inline-flex;
  align-items: center;
  width: max-content;
  max-width: 100%;
  white-space: nowrap;
  line-height: 1.2;
}

.unavailable-action {
  display: inline-flex;
  flex-direction: column;
  align-items: flex-start;
  gap: 0.25rem;
}

.unavailable-action span {
  color: var(--text-muted);
  font-size: 0.72rem;
  line-height: 1.2;
}

.actions-cell .btn {
  padding: 0.5rem 0.9rem;
  font-size: 0.85rem;
}

/* Panel Heading */
.panel-heading {
  display: flex;
  justify-content: space-between;
  align-items: center;
  margin-bottom: 1.5rem;
}

.panel-heading h2 {
  margin: 0;
}

.panel-heading > div {
  flex: 1;
}

.panel-heading > div p {
  margin: 0.5rem 0 0;
  color: var(--text-muted);
  font-size: 0.9rem;
}
</style>
