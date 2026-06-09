<script setup>
import { ref, computed, watch, onMounted, onUnmounted } from 'vue'
import { useRouter } from 'vue-router'
import { useAuthStore } from '../stores/auth'
import { useNotificationStore } from '../stores/notification'
import ReviewsList from '../components/ReviewsList.vue'

const router = useRouter()
const authStore = useAuthStore()
const notificationStore = useNotificationStore()

const user = computed(() => authStore.user)
const roles = computed(() => authStore.roles)
const isMentor = computed(() => roles.value.includes('mentor'))
const isFreelancer = computed(() => roles.value.includes('freelancer'))
const roleLabel = computed(() => {
  if (!roles.value.length) return 'Пользователь'
  return roles.value.map((role) => role.charAt(0).toUpperCase() + role.slice(1)).join(', ')
})

const displayName = computed(() => user.value?.name || user.value?.email?.split('@')[0] || 'Пользователь')

const name = ref('')
const email = ref('')
const about = ref('')
const avatar = ref(null)
const avatarPreview = ref(null)
const loading = ref(false)
const editMode = ref(false)
const mentorApplications = ref([])
const mentorRequests = ref([])
const mentorStudents = ref([])
const pendingOrderApplications = ref([])
const orders = ref([])
const studentRequests = ref([])
const orderResponses = ref([])
const avatarInput = ref(null)
const profileModalVisible = ref(false)

const pendingFreelancerApplications = computed(() => {
  return pendingOrderApplications.value
})
const studentOrdersInProgress = computed(() => {
  return orderResponses.value.filter((application) => {
    return application.status === 'approved' && application.order?.status === 'in_progress'
  })
})
const passwordModalVisible = ref(false)
const password = ref('')
const passwordConfirmation = ref('')
const PROFILE_VIEW_KEY = 'profileView'
const currentProfileView = ref('user')
const profileRoleModalVisible = ref(false)

const profileViewLabelMap = {
  user: 'Профиль',
  mentor: 'Ментор',
  freelancer: 'Фрилансер',
}

const statusLabelMap = {
  pending: 'На рассмотрении',
  approved: 'Одобрено',
  rejected: 'Отклонено',
  open: 'Открыт',
  applied: 'Есть отклики',
  assigned: 'Назначен исполнитель',
  in_progress: 'В работе',
  completed: 'Завершён',
  cancelled: 'Отменён',
}

const getStatusLabel = (status) => statusLabelMap[status] || status || 'Не указан'

const PROFILE_DESKTOP_QUERY = '(min-width: 981px)'
const profileItemsPerPage = ref(4)
const profilePagination = ref({})
let profileMediaQuery = null

const syncProfilePageSize = () => {
  if (typeof window === 'undefined') return
  const nextPageSize = window.matchMedia(PROFILE_DESKTOP_QUERY).matches ? 4 : 2
  if (profileItemsPerPage.value !== nextPageSize) {
    profileItemsPerPage.value = nextPageSize
    profilePagination.value = {}
  }
}

const getProfilePage = (key) => profilePagination.value[key] || 1

const getTotalPages = (items) => {
  const count = Array.isArray(items) ? items.length : 0
  return Math.max(1, Math.ceil(count / profileItemsPerPage.value))
}

const getPaginatedItems = (items, key) => {
  const list = Array.isArray(items) ? items : []
  const totalPages = getTotalPages(list)
  const page = Math.min(getProfilePage(key), totalPages)
  const start = (page - 1) * profileItemsPerPage.value

  if (page !== getProfilePage(key)) {
    profilePagination.value = { ...profilePagination.value, [key]: page }
  }

  return list.slice(start, start + profileItemsPerPage.value)
}

const setProfilePage = (key, page, items) => {
  const totalPages = getTotalPages(items)
  const nextPage = Math.min(Math.max(page, 1), totalPages)
  profilePagination.value = { ...profilePagination.value, [key]: nextPage }
}

const availableProfileViews = computed(() => {
  const views = [{ key: 'user', label: 'Профиль' }]
  if (isMentor.value) {
    views.push({ key: 'mentor', label: 'Ментор' })
  }
  if (isFreelancer.value) {
    views.push({ key: 'freelancer', label: 'Фрилансер' })
  }
  return views
})

const currentProfileViewLabel = computed(() => profileViewLabelMap[currentProfileView.value] || 'Профиль')
const isMentorView = computed(() => currentProfileView.value === 'mentor')
const isFreelancerView = computed(() => currentProfileView.value === 'freelancer')

const switchProfileView = (view) => {
  currentProfileView.value = view
  localStorage.setItem(PROFILE_VIEW_KEY, view)
  profileRoleModalVisible.value = false

  if (view === 'mentor') {
    loadMentorStudents()
    loadMentorRequests()
  } else if (view === 'freelancer') {
    loadPendingOrderApplications()
    loadOrders()
  } else if (view === 'user') {
    loadStudentRequests()
    loadOrderResponses()
  }
}
const restoreProfileView = () => {
  const savedView = localStorage.getItem(PROFILE_VIEW_KEY)
  if (savedView === 'mentor' && isMentor.value) {
    currentProfileView.value = 'mentor'
  } else if (savedView === 'freelancer' && isFreelancer.value) {
    currentProfileView.value = 'freelancer'
  } else {
    currentProfileView.value = 'user'
  }
}

const openRoleSwitchModal = () => {
  const roleViewOptions = availableProfileViews.value.filter((option) => option.key !== 'user')
  if (roleViewOptions.length === 1) {
    const nextView = currentProfileView.value === 'user' ? roleViewOptions[0].key : 'user'
    switchProfileView(nextView)
    return
  }
  profileRoleModalVisible.value = true
}

const closeRoleSwitchModal = () => {
  profileRoleModalVisible.value = false
}

const buildAvatarUrl = (path) => {
  if (!path) return null
  if (path.startsWith('http://') || path.startsWith('https://')) return path
  if (path.startsWith('/storage/')) return path
  return `/storage/${path}`
}

const setProfileFields = (newUser) => {
  name.value = newUser?.name || ''
  email.value = newUser?.email || ''
  about.value = newUser?.about || ''
  password.value = ''
  passwordConfirmation.value = ''
  avatarPreview.value = buildAvatarUrl(newUser?.avatar_url || newUser?.avatar || '')
  avatar.value = null
}

watch(user, (newUser) => {
  setProfileFields(newUser)
}, { immediate: true })

const openProfileModal = () => {
  profileModalVisible.value = true
}

const closeProfileModal = () => {
  profileModalVisible.value = false
  setProfileFields(user.value)
}

const triggerAvatarUpload = () => {
  avatarInput.value?.click()
}

const openPasswordModal = () => {
  passwordModalVisible.value = true
}

const closePasswordModal = () => {
  passwordModalVisible.value = false
  password.value = ''
  passwordConfirmation.value = ''
}

const cancelEdit = () => {
  setProfileFields(user.value)
  editMode.value = false
}

const handleAvatarChange = (event) => {
  const file = event.target.files[0]
  if (file) {
    const allowedTypes = ['image/jpeg', 'image/png', 'image/gif', 'image/webp']

    if (!allowedTypes.includes(file.type)) {
      notificationStore.error('Аватар должен быть JPG, PNG, GIF или WebP')
      event.target.value = ''
      return
    }

    if (file.size > 2 * 1024 * 1024) {
      notificationStore.error('Аватар должен быть не больше 2 МБ')
      event.target.value = ''
      return
    }

    avatar.value = file
    const reader = new FileReader()
    reader.onload = (e) => {
      avatarPreview.value = e.target.result
    }
    reader.readAsDataURL(file)
  }
}

const parseJson = async (response) => {
  const text = await response.text()
  try {
    return JSON.parse(text)
  } catch {
    return { message: text }
  }
}

// use global $formatCurrency provided by plugin

const handleUpdateProfile = async () => {
  const trimmedName = name.value.trim()
  const trimmedEmail = email.value.trim()
  const trimmedAbout = about.value != null ? String(about.value).trim() : ''
  const emailPattern = /^[^\s@]+@[^\s@]+\.[^\s@]+$/

  if (trimmedName.length < 2 || trimmedName.length > 255) {
    notificationStore.error('Имя должно быть от 2 до 255 символов')
    return
  }

  if (!emailPattern.test(trimmedEmail)) {
    notificationStore.error('Введите корректный email')
    return
  }

  if (trimmedAbout.length > 1000) {
    notificationStore.error('Описание профиля должно быть не длиннее 1000 символов')
    return
  }

  loading.value = true
  try {
    const formData = new FormData()
    formData.append('name', trimmedName)
    formData.append('email', trimmedEmail)
    formData.append('about', trimmedAbout)
    if (avatar.value) {
      formData.append('avatar', avatar.value)
    }
    formData.append('_method', 'PUT')

    const response = await fetch('/api/profile', {
      method: 'POST',
      headers: {
        Authorization: `Bearer ${authStore.token}`,
        Accept: 'application/json',
      },
      body: formData,
    })

    if (response.ok) {
      const data = await parseJson(response)
      authStore.setUser(data.user)
      setProfileFields(data.user)
      notificationStore.success('Профиль обновлён')
      profileModalVisible.value = false
    } else {
      const errorData = await parseJson(response)
      notificationStore.error(errorData?.message || 'Не удалось обновить профиль')
    }
  } catch (error) {
    notificationStore.error('Ошибка: ' + error.message)
  } finally {
    loading.value = false
  }
}

const handleChangePassword = async () => {
  if (!password.value || !passwordConfirmation.value) {
    notificationStore.error('Введите новый пароль и подтверждение')
    return
  }

  if (password.value !== passwordConfirmation.value) {
    notificationStore.error('Пароли не совпадают')
    return
  }

  if (password.value.length < 8) {
    notificationStore.error('Пароль должен содержать минимум 8 символов')
    return
  }

  loading.value = true
  try {
    const formData = new FormData()
    formData.append('password', password.value)
    formData.append('password_confirmation', passwordConfirmation.value)
    formData.append('_method', 'PUT')

    const response = await fetch('/api/profile', {
      method: 'POST',
      headers: {
        Authorization: `Bearer ${authStore.token}`,
        Accept: 'application/json',
      },
      body: formData,
    })

    if (response.ok) {
      notificationStore.success('Пароль успешно изменён')
      closePasswordModal()
    } else {
      const errorData = await parseJson(response)
      notificationStore.error(errorData?.message || 'Не удалось изменить пароль')
    }
  } catch (error) {
    notificationStore.error('Ошибка: ' + error.message)
  } finally {
    loading.value = false
  }
}

const loadMentorApplications = async () => {
  try {
    const response = await fetch('/api/mentor/applications', {
      headers: {
        Authorization: `Bearer ${authStore.token}`,
      },
    })
    if (response.ok) {
      mentorApplications.value = await response.json()
    }
  } catch (error) {
    notificationStore.error('Не удалось загрузить заявки ментора')
  }
}

const loadPendingOrderApplications = async () => {
  try {
    const response = await fetch('/api/my-applications', {
      headers: {
        Authorization: `Bearer ${authStore.token}`,
      },
    })
    if (response.ok) {
      pendingOrderApplications.value = await response.json()
    }
  } catch (error) {
    notificationStore.error('Не удалось загрузить ожидающие заявки')
  }
}

const loadOrders = async () => {
  try {
    const response = await fetch('/api/freelancer/orders?mine=1&status=assigned', {
      headers: {
        Authorization: `Bearer ${authStore.token}`,
      },
    })
    if (response.ok) {
      const data = await response.json()
      orders.value = Array.isArray(data) ? data : data.data || []
    }
  } catch (error) {
    notificationStore.error('Не удалось загрузить заказы')
  }
}

const loadMentorRequests = async () => {
  try {
    const response = await fetch('/api/mentor/requests', {
      headers: {
        Authorization: `Bearer ${authStore.token}`,
      },
    })
    if (response.ok) {
      mentorRequests.value = await response.json()
    }
  } catch (error) {
    notificationStore.error('Не удалось загрузить запросы на обучение')
  }
}

const approveMentorRequest = async (requestId) => {
  try {
    const response = await fetch(`/api/mentor/requests/${requestId}/approve`, {
      method: 'POST',
      headers: {
        Authorization: `Bearer ${authStore.token}`,
      },
    })
    const data = await response.json()
    if (!response.ok) {
      notificationStore.error(data.message || 'Не удалось одобрить запрос')
      return
    }
    notificationStore.success(data.message || 'Запрос одобрен')
    await loadMentorRequests()
  } catch (error) {
    notificationStore.error('Не удалось одобрить запрос')
  }
}

const rejectMentorRequest = async (requestId) => {
  try {
    const response = await fetch(`/api/mentor/requests/${requestId}/reject`, {
      method: 'POST',
      headers: {
        Authorization: `Bearer ${authStore.token}`,
      },
    })
    const data = await response.json()
    if (!response.ok) {
      notificationStore.error(data.message || 'Не удалось отклонить запрос')
      return
    }
    notificationStore.success(data.message || 'Запрос отклонён')
    await loadMentorRequests()
  } catch (error) {
    notificationStore.error('Не удалось отклонить запрос')
  }
}

const loadStudentRequests = async () => {
  try {
    const response = await fetch('/api/student/mentor-requests', {
      headers: {
        Authorization: `Bearer ${authStore.token}`,
      },
    })
    if (response.ok) {
      studentRequests.value = await response.json()
    }
  } catch (error) {
    notificationStore.error('Не удалось загрузить заявки ученика')
  }
}

const loadOrderResponses = async () => {
  try {
    const response = await fetch('/api/student/order-responses', {
      headers: {
        Authorization: `Bearer ${authStore.token}`,
      },
    })
    if (response.ok) {
      orderResponses.value = await response.json()
    }
  } catch (error) {
    notificationStore.error('Не удалось загрузить отклики на заказы')
  }
}

const loadMentorStudents = async () => {
  try {
    const response = await fetch('/api/mentor/students', {
      headers: {
        Authorization: `Bearer ${authStore.token}`,
      },
    })
    if (response.ok) {
      mentorStudents.value = await response.json()
    }
  } catch (error) {
    notificationStore.error('Не удалось загрузить учеников ментора')
  }
}

const loadFreelancerApplications = async () => {
  try {
    const response = await fetch('/api/freelancer/applications', {
      headers: {
        Authorization: `Bearer ${authStore.token}`,
      },
    })
    if (response.ok) {
      freelancerApplications.value = await response.json()
    }
  } catch (error) {
    notificationStore.error('Не удалось загрузить заявки фрилансера')
  }
}

const applicationModalVisible = ref(false)
const availableApplicationOptions = computed(() => {
  const options = []
  if (!isMentor.value) {
    options.push({ type: 'mentor', label: 'Ментор' })
  }
  if (!isFreelancer.value) {
    options.push({ type: 'freelancer', label: 'Фрилансер' })
  }
  return options
})

const openApplicationModal = () => {
  applicationModalVisible.value = true
}

const closeApplicationModal = () => {
  applicationModalVisible.value = false
}

const openChatWithUser = async (recipientId, type) => {
  if (!recipientId) {
    notificationStore.error('Невозможно открыть чат: получатель не найден')
    return
  }

  try {
    const chatListResponse = await fetch('/api/chats', {
      headers: {
        Authorization: `Bearer ${authStore.token}`,
      },
    })

    if (chatListResponse.ok) {
      const chatList = await chatListResponse.json()
      const existingChat = chatList.find((chat) => {
        return (
          ((chat.initiator_id === authStore.user?.id && chat.recipient_id === recipientId) ||
          (chat.initiator_id === recipientId && chat.recipient_id === authStore.user?.id)) &&
          chat.type === type
        )
      })

      if (existingChat) {
        const tab = type === 'freelancer'
          ? (isFreelancer.value ? 'freelance' : 'orders')
          : (isMentor.value ? 'mentoring' : 'education')

        router.push({ path: '/messenger', query: { tab, chatId: existingChat.id } })
        return
      }
    }

    const response = await fetch('/api/chats', {
      method: 'POST',
      headers: {
        'Content-Type': 'application/json',
        Authorization: `Bearer ${authStore.token}`,
      },
      body: JSON.stringify({
        recipient_id: recipientId,
        type,
      }),
    })

    const data = await response.json()
    if (!response.ok) {
      notificationStore.error(data.message || 'Не удалось создать чат')
      return
    }

    const tab = type === 'freelancer'
      ? (isFreelancer.value ? 'freelance' : 'orders')
      : (isMentor.value ? 'mentoring' : 'education')

    router.push({ path: '/messenger', query: { tab, chatId: data.id } })
  } catch (error) {
    notificationStore.error('Ошибка создания чата')
  }
}

const openStudentChat = async (student) => {
  if (!student?.id) {
    notificationStore.error('Невозможно открыть чат: студент не найден')
    return
  }

  await openChatWithUser(student.id, 'mentor')
}

const openMentorRequestChat = async (request) => {
  await openChatWithUser(request.mentor?.id, 'mentor')
}

const completionModalVisible = ref(false)
const completionTarget = ref(null) // { type: 'order'|'mentor', id, amount, title }
const completionAmount = ref(0)

const editPriceModalVisible = ref(false)
const editPriceRequest = ref(null)
const editPriceAmount = ref(0)

const openCompleteOrderModal = (order) => {
  completionTarget.value = { type: 'order', id: order.id, title: order.title, price: order.budget || 0 }
  completionAmount.value = order.budget || 0
  completionModalVisible.value = true
}

const openCompleteTrainingModal = (request) => {
  completionTarget.value = { type: 'mentor', id: request.id, title: request.mentor?.name || 'Ментор', price: request.price || 0 }
  completionAmount.value = request.price || 0
  completionModalVisible.value = true
}

const payCompletion = async () => {
  if (!completionTarget.value) return
  const amount = Number(completionAmount.value)
  if (!amount || amount <= 0) {
    notificationStore.error('Укажите корректную сумму')
    return
  }

  if (amount > 10000000) {
    notificationStore.error('Сумма должна быть не больше 10 000 000 ₽')
    return
  }

  try {
    let url = ''
    if (completionTarget.value.type === 'order') {
      url = `/api/orders/${completionTarget.value.id}/complete`
    } else {
      url = `/api/mentor/requests/${completionTarget.value.id}/complete`
    }

    const response = await fetch(url, {
      method: 'POST',
      headers: {
        'Content-Type': 'application/json',
        Authorization: `Bearer ${authStore.token}`,
      },
      body: JSON.stringify({ amount }),
    })

    const data = await response.json()
    if (!response.ok) {
      notificationStore.error(data.message || data.error || 'Не удалось оплатить')
      return
    }

    notificationStore.success(data.message || 'Оплата успешно выполнена')
    completionModalVisible.value = false
    completionTarget.value = null
    completionAmount.value = 0
    // refresh lists
    await Promise.all([loadPendingOrderApplications(), loadOrders(), loadOrderResponses(), loadStudentRequests()])
  } catch (error) {
    notificationStore.error('Ошибка оплаты')
  }
}

const closeCompletionModal = () => {
  completionModalVisible.value = false
  completionTarget.value = null
  completionAmount.value = 0
}

const openEditPriceModal = (request) => {
  editPriceRequest.value = request
  editPriceAmount.value = request.price || 0
  editPriceModalVisible.value = true
}

const closeEditPriceModal = () => {
  editPriceModalVisible.value = false
  editPriceRequest.value = null
  editPriceAmount.value = 0
}

const saveEditPrice = async () => {
  if (!editPriceRequest.value || editPriceAmount.value < 0) {
    notificationStore.error('Укажите корректную стоимость')
    return
  }

  if (Number(editPriceAmount.value) > 10000000) {
    notificationStore.error('Стоимость должна быть не больше 10 000 000 ₽')
    return
  }

  try {
    const response = await fetch(`/api/mentor/requests/${editPriceRequest.value.id}/price`, {
      method: 'PATCH',
      headers: {
        'Content-Type': 'application/json',
        Authorization: `Bearer ${authStore.token}`,
      },
      body: JSON.stringify({ price: Number(editPriceAmount.value) }),
    })

    const data = await response.json()
    if (!response.ok) {
      notificationStore.error(data.message || 'Не удалось изменить стоимость')
      return
    }

    notificationStore.success('Стоимость успешно обновлена')
    closeEditPriceModal()
    await loadMentorRequests()
  } catch (error) {
    notificationStore.error('Ошибка обновления стоимости')
  }
}

const approveOrderApplication = async (applicationId) => {
  try {
    const response = await fetch(`/api/order-applications/${applicationId}/approve`, {
      method: 'POST',
      headers: {
        Authorization: `Bearer ${authStore.token}`,
      },
    })
    const data = await response.json()
    if (!response.ok) {
      notificationStore.error(data.error || data.message || 'Не удалось подтвердить заявку')
      return
    }
    notificationStore.success('Заявка подтверждена')
    await loadOrderResponses()
  } catch (error) {
    notificationStore.error('Ошибка подтверждения заявки')
  }
}

const rejectOrderApplication = async (applicationId) => {
  try {
    const response = await fetch(`/api/order-applications/${applicationId}/reject`, {
      method: 'POST',
      headers: {
        Authorization: `Bearer ${authStore.token}`,
      },
    })
    const data = await response.json()
    if (!response.ok) {
      notificationStore.error(data.error || data.message || 'Не удалось отклонить заявку')
      return
    }
    notificationStore.success('Заявка отклонена')
    await loadOrderResponses()
  } catch (error) {
    notificationStore.error('Ошибка отклонения заявки')
  }
}

const openOrderResponseChat = async (application) => {
  await openChatWithUser(application.user?.id, 'freelancer')
}

const goToMessenger = (tab) => {
  router.push({ path: '/messenger', query: { tab } })
}

const applyAs = (type) => {
  applicationModalVisible.value = false
  const route = type === 'mentor' ? '/mentor/apply' : '/freelancer/apply'
  router.push(route)
}

watch(roles, () => {
  if (currentProfileView.value === 'user') {
    if (isMentor.value && !isFreelancer.value) {
      currentProfileView.value = 'mentor'
    } else if (isFreelancer.value && !isMentor.value) {
      currentProfileView.value = 'freelancer'
    }
  }
})

onMounted(async () => {
  syncProfilePageSize()
  if (typeof window !== 'undefined') {
    profileMediaQuery = window.matchMedia(PROFILE_DESKTOP_QUERY)
    profileMediaQuery.addEventListener?.('change', syncProfilePageSize)
  }

  restoreProfileView()
  await Promise.all([
    loadMentorApplications(),
    loadPendingOrderApplications(),
    loadOrders(),
    loadMentorRequests(),
    loadMentorStudents(),
    loadStudentRequests(),
    loadOrderResponses(),
  ])
})

onUnmounted(() => {
  profileMediaQuery?.removeEventListener?.('change', syncProfilePageSize)
})
</script>

<template>
  <div class="profile-page">
    <div class="profile-header">
      <div class="profile-card">
        <div class="avatar-wrapper">
          <img v-if="avatarPreview" :src="avatarPreview" alt="Avatar" class="profile-avatar" />
          <div v-else class="avatar-placeholder profile-avatar">{{ displayName.value?.charAt(0) || 'U' }}</div>
        </div>
        <div class="profile-meta">
          <h2 class="profile-name">{{ displayName }}</h2>
          <div class="profile-role">{{ roleLabel }}</div>
          <div class="profile-email">{{ email }}</div>
        </div>
      </div>

      <div class="profile-actions-row">
        <button class="btn btn-primary" @click="openProfileModal">Редактировать профиль</button>
        <button class="btn btn-secondary" @click="openPasswordModal">Сменить пароль</button>
        <button
          v-if="availableApplicationOptions.length"
          class="btn btn-secondary"
          @click="openApplicationModal"
        >
          Подать заявку
        </button>
        <button class="btn btn-outline" @click="openRoleSwitchModal">
          Сменить профиль (сейчас: {{ currentProfileViewLabel }})
        </button>
      </div>
    </div>

    <div class="profile-about-card">
      <div class="about-header">
        <h3>О себе</h3>
        <span class="about-note">Можете добавить о себе (не нужно, мы не хотим)</span>
      </div>
      <textarea
        v-model="about"
        :readonly="!editMode"
        class="about-text"
        placeholder="Можете добавить о себе (не нужно, мы не хотим)"
      ></textarea>
      <div class="about-actions" v-if="editMode">
        <button class="btn btn-primary" @click="handleUpdateProfile" :disabled="loading">
          {{ loading ? 'Сохранение...' : 'Сохранить' }}
        </button>
        <button class="btn btn-secondary" @click="cancelEdit" :disabled="loading">Отмена</button>
      </div>
    </div>

    <section v-if="user?.id" class="profile-reviews-card">
      <div class="panel-title-row">
        <h3>Отзывы обо мне</h3>
      </div>
      <ReviewsList :user-id="user.id" />
    </section>

    <div class="profile-panels">
      <template v-if="isMentorView">
        <section class="panel-card">
          <div class="panel-title-row">
            <h3>Мои студенты</h3>
          </div>
          <div v-if="mentorStudents.length === 0" class="panel-empty">Нет студентов.</div>
          <div v-else class="panel-list">
            <div
              v-for="student in getPaginatedItems(mentorStudents, 'mentorStudents')"
              :key="student.id"
              class="panel-item clickable"
              @click="openStudentChat(student.student)"
            >
              <div class="panel-item-row">
                <strong>{{ student.student?.name || 'Студент' }}</strong>
                <span>{{ new Date(student.created_at).toLocaleDateString() }}</span>
              </div>
              <div class="panel-item-row">
                <span>Цель:</span>
                <strong>{{ student.goal_description || '—' }}</strong>
              </div>
              <div class="panel-item-row">
                <span>Статус:</span>
                <strong>{{ getStatusLabel(student.status) }}</strong>
              </div>
            </div>
          </div>
          <div v-if="getTotalPages(mentorStudents) > 1" class="panel-pagination">
            <button class="pagination-button" :disabled="getProfilePage('mentorStudents') === 1" @click="setProfilePage('mentorStudents', getProfilePage('mentorStudents') - 1, mentorStudents)">Назад</button>
            <span>{{ getProfilePage('mentorStudents') }} / {{ getTotalPages(mentorStudents) }}</span>
            <button class="pagination-button" :disabled="getProfilePage('mentorStudents') === getTotalPages(mentorStudents)" @click="setProfilePage('mentorStudents', getProfilePage('mentorStudents') + 1, mentorStudents)">Вперёд</button>
          </div>
        </section>

        <section class="panel-card">
          <div class="panel-title-row">
            <h3>Полученные заявки на обучение</h3>
          </div>
          <div v-if="mentorRequests.length === 0" class="panel-empty">Нет заявок.</div>
          <div v-else class="panel-list">
            <div v-for="request in getPaginatedItems(mentorRequests, 'mentorRequests')" :key="request.id" class="panel-item">
              <div class="panel-item-row">
                <strong>{{ request.student?.name || 'Пользователь' }}</strong>
                <span>{{ new Date(request.created_at).toLocaleDateString() }}</span>
              </div>
              <div class="panel-item-row">
                <span>Цель:</span>
                <strong>{{ request.goal_description || '—' }}</strong>
              </div>
              <div class="panel-item-row mentor-price-row">
                <span>Стоимость:</span>
                <div class="mentor-price-controls">
                  <strong>{{ $formatCurrency(request.price) }}</strong>
                  <button class="btn btn-small" @click="openEditPriceModal(request)">Изменить</button>
                </div>
              </div>
              <div class="panel-item-row">
                <span>Статус:</span>
                <strong>{{ getStatusLabel(request.status) }}</strong>
              </div>
              <div v-if="request.status === 'pending'" class="panel-item-actions">
                <button class="btn btn-primary" @click="approveMentorRequest(request.id)">Одобрить</button>
                <button class="btn btn-secondary" @click="rejectMentorRequest(request.id)">Отклонить</button>
              </div>
            </div>
          </div>
          <div v-if="getTotalPages(mentorRequests) > 1" class="panel-pagination">
            <button class="pagination-button" :disabled="getProfilePage('mentorRequests') === 1" @click="setProfilePage('mentorRequests', getProfilePage('mentorRequests') - 1, mentorRequests)">Назад</button>
            <span>{{ getProfilePage('mentorRequests') }} / {{ getTotalPages(mentorRequests) }}</span>
            <button class="pagination-button" :disabled="getProfilePage('mentorRequests') === getTotalPages(mentorRequests)" @click="setProfilePage('mentorRequests', getProfilePage('mentorRequests') + 1, mentorRequests)">Вперёд</button>
          </div>
        </section>
      </template>

      <template v-else-if="isFreelancerView">
        <section class="panel-card">
          <div class="panel-title-row">
            <h3>Мои заявки на фриланс</h3>
          </div>
          <div v-if="pendingFreelancerApplications.length === 0" class="panel-empty">Нет неподтверждённых или отклонённых заявок на выполнение.</div>
          <div v-else class="panel-list">
            <div v-for="application in getPaginatedItems(pendingFreelancerApplications, 'freelancerApplications')" :key="application.id" class="panel-item">
              <div class="panel-item-row">
                <strong>{{ application.order?.title || 'Заказ' }}</strong>
                <span>{{ new Date(application.created_at).toLocaleDateString() }}</span>
              </div>
              <div class="panel-item-row">
                <span>Клиент:</span>
                <strong>{{ application.order?.client?.name || 'Не указан' }}</strong>
              </div>
              <div class="panel-item-row">
                <span>Бюджет:</span>
                  <strong>{{ $formatCurrency(application.order?.budget) }}</strong>
              </div>
              <div class="panel-item-row">
                <span>Статус заявки:</span>
                <strong>{{ getStatusLabel(application.status) }}</strong>
              </div>
            </div>
          </div>
          <div v-if="getTotalPages(pendingFreelancerApplications) > 1" class="panel-pagination">
            <button class="pagination-button" :disabled="getProfilePage('freelancerApplications') === 1" @click="setProfilePage('freelancerApplications', getProfilePage('freelancerApplications') - 1, pendingFreelancerApplications)">Назад</button>
            <span>{{ getProfilePage('freelancerApplications') }} / {{ getTotalPages(pendingFreelancerApplications) }}</span>
            <button class="pagination-button" :disabled="getProfilePage('freelancerApplications') === getTotalPages(pendingFreelancerApplications)" @click="setProfilePage('freelancerApplications', getProfilePage('freelancerApplications') + 1, pendingFreelancerApplications)">Вперёд</button>
          </div>
        </section>

        <section class="panel-card">
          <div class="panel-title-row">
            <h3>Заказы на выполнение</h3>
          </div>
          <div v-if="orders.length === 0" class="panel-empty">Нет заказов.</div>
          <div v-else class="panel-list">
            <div
              v-for="order in getPaginatedItems(orders, 'freelancerOrders')"
              :key="order.id"
              class="panel-item clickable"
              @click="openChatWithUser(order.client?.id, 'freelancer')"
            >
              <div class="panel-item-row">
                <strong>{{ order.title || 'Заказ' }}</strong>
                <span>{{ new Date(order.created_at).toLocaleDateString() }}</span>
              </div>
              <div class="panel-item-row">
                <span>Клиент:</span>
                <strong>{{ order.client?.name || 'Не указан' }}</strong>
              </div>
              <div class="panel-item-row">
                <span>Бюджет:</span>
                  <strong>{{ $formatCurrency(order.budget) }}</strong>
              </div>
              <div class="panel-item-row">
                <span>Статус:</span>
                <strong>{{ getStatusLabel(order.status) }}</strong>
              </div>
            </div>
          </div>
          <div v-if="getTotalPages(orders) > 1" class="panel-pagination">
            <button class="pagination-button" :disabled="getProfilePage('freelancerOrders') === 1" @click="setProfilePage('freelancerOrders', getProfilePage('freelancerOrders') - 1, orders)">Назад</button>
            <span>{{ getProfilePage('freelancerOrders') }} / {{ getTotalPages(orders) }}</span>
            <button class="pagination-button" :disabled="getProfilePage('freelancerOrders') === getTotalPages(orders)" @click="setProfilePage('freelancerOrders', getProfilePage('freelancerOrders') + 1, orders)">Вперёд</button>
          </div>
        </section>
      </template>

      <template v-else>
        <section class="panel-card">
          <div class="panel-title-row">
            <h3>Мои запросы к ментору</h3>
          </div>
          <div v-if="studentRequests.length === 0" class="panel-empty">Нет запросов к ментору.</div>
          <div v-else class="panel-list">
            <div v-for="request in getPaginatedItems(studentRequests, 'studentRequests')" :key="request.id" class="panel-item clickable" @click="openMentorRequestChat(request)">
              <div class="panel-item-row">
                <strong>{{ request.mentor?.name || 'Ментор' }}</strong>
                <span>{{ new Date(request.created_at).toLocaleDateString() }}</span>
              </div>
              <div class="panel-item-row">
                <span>Цель:</span>
                <strong>{{ request.goal_description || '—' }}</strong>
              </div>
              <div class="panel-item-row">
                <span>Стоимость:</span>
                <strong>{{ $formatCurrency(request.price) }}</strong>
              </div>
              <div class="panel-item-row">
                <span>Статус:</span>
                <strong>{{ getStatusLabel(request.status) }}</strong>
              </div>
              <div v-if="request.status === 'in_progress'" class="panel-item-actions">
                <button class="btn btn-primary" @click.stop.prevent="openCompleteTrainingModal(request)">Завершить обучение</button>
              </div>
            </div>
          </div>
          <div v-if="getTotalPages(studentRequests) > 1" class="panel-pagination">
            <button class="pagination-button" :disabled="getProfilePage('studentRequests') === 1" @click="setProfilePage('studentRequests', getProfilePage('studentRequests') - 1, studentRequests)">Назад</button>
            <span>{{ getProfilePage('studentRequests') }} / {{ getTotalPages(studentRequests) }}</span>
            <button class="pagination-button" :disabled="getProfilePage('studentRequests') === getTotalPages(studentRequests)" @click="setProfilePage('studentRequests', getProfilePage('studentRequests') + 1, studentRequests)">Вперёд</button>
          </div>
        </section>

        <section class="panel-card">
          <div class="panel-title-row">
            <h3>Отклики на мои заказы</h3>
          </div>
          <div v-if="orderResponses.length === 0" class="panel-empty">Нет откликов на заказы.</div>
          <div v-else class="panel-list">
            <div v-for="application in getPaginatedItems(orderResponses, 'orderResponses')" :key="application.id" class="panel-item">
              <div class="panel-item-row clickable" @click="openOrderResponseChat(application)">
                <strong>{{ application.order?.title || 'Заказ' }}</strong>
                <span>{{ new Date(application.created_at).toLocaleDateString() }}</span>
              </div>
              <div class="panel-item-row">
                <span>Фрилансер:</span>
                <strong>{{ application.user?.name || 'Не указан' }}</strong>
              </div>
              <div class="panel-item-row">
                <span>Статус отклика:</span>
                <strong>{{ getStatusLabel(application.status) }}</strong>
              </div>
              <div v-if="application.order">
                <div class="panel-item-row">
                  <span>Статус заказа:</span>
                  <strong>{{ getStatusLabel(application.order.status) }}</strong>
                </div>
              </div>
                <div class="panel-item-actions">
                  <div v-if="application.status === 'pending'">
                    <button class="btn btn-primary" @click="approveOrderApplication(application.id)">Подтвердить</button>
                    <button class="btn btn-secondary" @click="rejectOrderApplication(application.id)">Отклонить</button>
                  </div>
                  <div v-else-if="(application.status === 'approved' || application.order?.status === 'in_progress') && application.order?.status !== 'completed'">
                    <button class="btn btn-primary" @click="openCompleteOrderModal(application.order)">Завершить и оплатить</button>
                  </div>
                </div>
            </div>
          </div>
          <div v-if="getTotalPages(orderResponses) > 1" class="panel-pagination">
            <button class="pagination-button" :disabled="getProfilePage('orderResponses') === 1" @click="setProfilePage('orderResponses', getProfilePage('orderResponses') - 1, orderResponses)">Назад</button>
            <span>{{ getProfilePage('orderResponses') }} / {{ getTotalPages(orderResponses) }}</span>
            <button class="pagination-button" :disabled="getProfilePage('orderResponses') === getTotalPages(orderResponses)" @click="setProfilePage('orderResponses', getProfilePage('orderResponses') + 1, orderResponses)">Вперёд</button>
          </div>
        </section>
      </template>
    </div>

    <input
      id="avatarInput"
      ref="avatarInput"
      type="file"
      accept="image/jpeg,image/png,image/gif,image/webp"
      class="hidden-input"
      @change="handleAvatarChange"
    />

    <div v-if="applicationModalVisible" class="modal-overlay" @click.self="closeApplicationModal">
      <div class="modal-window">
        <h3>Выберите тип заявки</h3>
        <p>Кому вы хотите подать заявку?</p>
        <div class="modal-buttons">
          <button
            v-for="option in availableApplicationOptions"
            :key="option.type"
            class="btn btn-primary"
            @click="applyAs(option.type)"
          >
            {{ option.label }}
          </button>
        </div>
        <button class="btn btn-secondary modal-close-btn" @click="closeApplicationModal">Отмена</button>
      </div>
    </div>

    <div v-if="profileModalVisible" class="modal-overlay" @click.self="closeProfileModal">
      <div class="modal-window modal-form-window">
        <h3>Редактирование профиля</h3>
        <div class="modal-form-row">
          <label>Имя</label>
          <input type="text" v-model="name" class="input-field" minlength="2" maxlength="255" required />
        </div>
        <div class="modal-form-row">
          <label>Email</label>
          <input type="email" v-model="email" class="input-field" required />
        </div>
        <div class="modal-form-row">
          <label>О себе</label>
          <textarea v-model="about" class="input-field textarea-field" rows="4" maxlength="1000"></textarea>
        </div>
        <div class="modal-form-row">
          <label>Аватар</label>
          <label for="avatarInput" class="btn btn-secondary file-picker-button">
            Выбрать файл
          </label>
          <span v-if="avatar?.name" class="small-note">{{ avatar.name }}</span>
        </div>
        <div v-if="avatarPreview" class="modal-avatar-preview">
          <img :src="avatarPreview" alt="Preview" class="preview-avatar" />
        </div>
        <div class="modal-form-actions">
          <button class="btn btn-primary" @click="handleUpdateProfile" :disabled="loading">
            {{ loading ? 'Сохранение...' : 'Сохранить изменения' }}
          </button>
          <button class="btn btn-secondary" @click="closeProfileModal" :disabled="loading">Отмена</button>
        </div>
      </div>
    </div>

    <div v-if="passwordModalVisible" class="modal-overlay" @click.self="closePasswordModal">
      <div class="modal-window modal-form-window">
        <h3>Смена пароля</h3>
        <div class="modal-form-row">
          <label>Новый пароль</label>
          <input type="password" v-model="password" class="input-field" minlength="8" placeholder="Введите новый пароль" />
        </div>
        <div class="modal-form-row">
          <label>Подтверждение пароля</label>
          <input type="password" v-model="passwordConfirmation" class="input-field" minlength="8" placeholder="Повторите пароль" />
        </div>
        <div class="modal-form-actions">
          <button class="btn btn-primary" @click="handleChangePassword" :disabled="loading">
            {{ loading ? 'Сохранение...' : 'Сменить пароль' }}
          </button>
          <button class="btn btn-secondary" @click="closePasswordModal" :disabled="loading">Отмена</button>
        </div>
      </div>
    </div>

    <div v-if="completionModalVisible" class="modal-overlay" @click.self="closeCompletionModal">
      <div class="modal-window modal-form-window">
        <h3 v-if="completionTarget?.type === 'order'">Оплата заказа</h3>
        <h3 v-else>Оплата обучения</h3>
        <div class="modal-form-row">
          <label>Описание</label>
          <div>{{ completionTarget?.title || '' }}</div>
        </div>
        <div class="modal-form-row">
          <label>Сумма</label>
          <div v-if="completionTarget?.price">
            <strong>{{ $formatCurrency(completionAmount) }}</strong>
          </div>
          <div v-else>
            <input type="number" v-model.number="completionAmount" class="input-field" min="0.01" max="10000000" step="0.01" />
          </div>
        </div>
        <div class="modal-form-row">
          <label>Баланс на счёте</label>
          <div>{{ authStore.user?.balance || 0 }} ₽</div>
        </div>
        <div v-if="authStore.user?.balance < completionAmount" class="modal-form-row">
          <div class="small-note">Пожалуйста, пополните счёт</div>
        </div>
        <div class="modal-form-row">
          <label>Баланс на счёте</label>
          <div>{{ $formatCurrency(authStore.user?.balance) }}</div>
        </div>
        <div class="modal-form-actions">
          <button class="btn btn-secondary" @click="closeCompletionModal">Отмена</button>
          <button class="btn btn-primary" @click="payCompletion" :disabled="authStore.user?.balance < completionAmount">Оплатить</button>
        </div>
      </div>
    </div>

    <div v-if="editPriceModalVisible" class="modal-overlay" @click.self="closeEditPriceModal">
      <div class="modal-window">
        <h3>Изменить стоимость обучения</h3>
        <div class="modal-form-group">
          <label>Ученик:</label>
          <div>{{ editPriceRequest?.student?.name || 'Пользователь' }}</div>
        </div>
        <div class="modal-form-group">
          <label>Текущая стоимость:</label>
          <div>{{ $formatCurrency(editPriceRequest?.price) }}</div>
        </div>
        <div class="modal-form-group">
          <label>Новая стоимость (₽):</label>
          <input v-model.number="editPriceAmount" type="number" min="0" max="10000000" step="0.01" />
        </div>
        <div class="modal-form-actions">
          <button class="btn btn-secondary" @click="closeEditPriceModal">Отмена</button>
          <button class="btn btn-primary" @click="saveEditPrice">Сохранить</button>
        </div>
      </div>
    </div>

    <div v-if="profileRoleModalVisible" class="modal-overlay" @click.self="closeRoleSwitchModal">
      <div class="modal-window">
        <h3>Выберите профиль</h3>
        <p>Текущий профиль: <strong>{{ currentProfileViewLabel }}</strong></p>
        <div class="modal-buttons">
          <button
            v-for="option in availableProfileViews"
            :key="option.key"
            :class="['btn', option.key === currentProfileView ? 'btn-primary' : 'btn-outline']"
            @click="switchProfileView(option.key)"
          >
            {{ option.label }}
          </button>
        </div>
        <button class="btn btn-secondary modal-close-btn" @click="closeRoleSwitchModal">Отмена</button>
      </div>
    </div>
  </div>
</template>

<style scoped>
.profile-page {
  max-width: 1200px;
  margin: 0 auto;
  padding: 2rem 1rem;
  color: var(--text);
}

.profile-header {
  display: flex;
  justify-content: space-between;
  gap: 1.5rem;
  align-items: flex-start;
  margin-bottom: 2rem;
  flex-wrap: wrap;
}

.profile-card {
  display: flex;
  align-items: center;
  gap: 1.5rem;
  padding: 1.5rem;
  background: var(--surface);
  border-radius: 24px;
  box-shadow: var(--shadow);
  border: 1px solid var(--border);
  flex: 1;
  min-width: 320px;
}

.avatar-wrapper {
  width: 170px;
  height: 170px;
  border-radius: 32px;
  overflow: hidden;
  background: var(--surface-light);
  display: flex;
  align-items: center;
  justify-content: center;
}

.profile-avatar {
  width: 100%;
  height: 100%;
  object-fit: cover;
}

.avatar-placeholder.profile-avatar {
  font-size: 3rem;
  font-weight: 700;
  color: var(--text-muted);
  background: var(--surface-strong);
  display: flex;
  align-items: center;
  justify-content: center;
}

.modal-avatar-preview {
  margin-top: 1rem;
  display: flex;
  justify-content: center;
}

.preview-avatar {
  width: 120px;
  height: 120px;
  border-radius: 20px;
  object-fit: cover;
  border: 1px solid var(--border);
}

.profile-meta {
  display: grid;
  gap: 0.5rem;
}

.profile-name {
  font-size: 2rem;
  margin: 0;
  color: var(--text);
}

.profile-role,
.profile-email {
  color: var(--text-muted);
  font-size: 0.95rem;
}

.profile-actions-row {
  display: flex;
  flex-direction: column;
  gap: 0.75rem;
  width: min(100%, 280px);
}

.btn {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  gap: 0.5rem;
  border-radius: 999px;
  padding: 0.9rem 1.4rem;
  font-weight: 700;
  cursor: pointer;
  transition: transform 0.2s, box-shadow 0.2s;
  background: var(--surface);
  color: var(--text);
  border: 1px solid var(--border);
}

.btn:hover {
  transform: translateY(-1px);
}

.btn-primary {
  background: var(--accent);
  color: var(--bg);
  border-color: transparent;
}

.btn-secondary {
  background: var(--surface-light);
  color: var(--text);
  border: 1px solid var(--border);
}

.btn-outline {
  background: transparent;
  color: var(--text);
  border: 1px solid var(--border);
}

.profile-about-card {
  background: var(--surface);
  border-radius: 24px;
  padding: 1.5rem;
  box-shadow: var(--shadow);
  margin-bottom: 2rem;
  border: 1px solid var(--border);
}

.profile-reviews-card {
  background: var(--surface);
  border-radius: 24px;
  padding: 1.5rem;
  box-shadow: var(--shadow);
  margin-bottom: 2rem;
  border: 1px solid var(--border);
}

.profile-reviews-card :deep(.reviews-list) {
  margin-top: 0;
}

.about-header {
  display: flex;
  justify-content: space-between;
  align-items: center;
  gap: 1rem;
  margin-bottom: 1rem;
}

.about-header h3 {
  margin: 0;
  font-size: 1.1rem;
  color: var(--text);
}

.about-note {
  color: var(--text-muted);
  font-size: 0.95rem;
}

.about-text {
  width: 100%;
  min-height: 140px;
  border: 1px solid var(--border);
  border-radius: 20px;
  padding: 1rem 1.2rem;
  resize: none;
  font-size: 1rem;
  color: var(--text);
  background: var(--surface-light);
}

.about-text[readonly] {
  background: var(--surface-light);
}

.about-actions {
  display: flex;
  gap: 0.75rem;
  margin-top: 1rem;
  flex-wrap: wrap;
}

.profile-panels {
  display: grid;
  grid-template-columns: repeat(2, 1fr);
  gap: 1.5rem;
}

.panel-card {
  background: var(--surface);
  border-radius: 24px;
  padding: 1.5rem;
  box-shadow: var(--shadow);
  min-height: 220px;
  border: 1px solid var(--border);
}

.panel-title-row {
  display: flex;
  justify-content: space-between;
  align-items: center;
  margin-bottom: 1rem;
}

.panel-card h3 {
  margin: 0;
  font-size: 1.05rem;
  color: var(--text);
}

.panel-empty {
  padding: 1rem;
  border: 1px dashed rgba(148, 163, 184, 0.35);
  border-radius: 16px;
  color: var(--text-muted);
  background: var(--surface-light);
}

.panel-list {
  display: grid;
  gap: 1rem;
}

.panel-item {
  padding: 1rem;
  border-radius: 18px;
  background: var(--surface-light);
  display: grid;
  gap: 0.75rem;
  border: 1px solid var(--border);
  color: var(--text);
}

.panel-item.clickable {
  cursor: pointer;
  transition: background-color 0.2s ease, transform 0.2s ease;
}

.panel-item.clickable:hover {
  background-color: var(--surface-strong);
  transform: translateY(-1px);
}

.panel-item-row {
  display: flex;
  justify-content: space-between;
  align-items: center;
  gap: 0.5rem;
  flex-wrap: wrap;
}

.panel-item-row span,
.panel-item-row strong {
  word-break: break-word;
}

.mentor-price-controls {
  display: inline-flex;
  align-items: center;
  gap: 0.5rem;
  min-width: 0;
}

.mentor-price-controls strong {
  white-space: nowrap;
  word-break: normal;
}

.mentor-price-controls .btn-small {
  padding: 0.4rem 0.6rem;
  font-size: 0.85rem;
  flex: 0 0 auto;
}

.panel-item-actions {
  display: flex;
  gap: 0.5rem;
  flex-wrap: wrap;
  margin-top: 0.5rem;
}

.panel-item-actions .btn {
  flex: 1;
  min-width: 120px;
}

.panel-pagination {
  display: flex;
  align-items: center;
  justify-content: center;
  gap: 0.75rem;
  margin-top: 1rem;
  color: var(--text-muted);
  font-weight: 700;
}

.pagination-button {
  border: 1px solid var(--border);
  border-radius: 999px;
  padding: 0.55rem 0.9rem;
  background: var(--surface-light);
  color: var(--text);
  cursor: pointer;
  font-weight: 700;
}

.pagination-button:disabled {
  opacity: 0.45;
  cursor: not-allowed;
}

.hidden-input {
  position: absolute;
  left: -9999px;
  top: -9999px;
  width: 1px;
  height: 1px;
  opacity: 0;
  overflow: hidden;
}

.modal-overlay {
  position: fixed;
  inset: 0;
  background: rgba(15, 23, 42, 0.65);
  display: flex;
  align-items: center;
  justify-content: center;
  z-index: 1000;
  padding: 1rem;
}

.modal-window {
  width: 100%;
  max-width: 420px;
  background: var(--surface);
  border-radius: 24px;
  padding: 1.75rem;
  box-shadow: 0 24px 80px rgba(15, 23, 42, 0.18);
  text-align: center;
  color: var(--text);
  border: 1px solid var(--border);
}

.modal-window h3 {
  margin-top: 0;
  margin-bottom: 0.75rem;
  color: var(--text);
}

.modal-window p {
  color: var(--text-muted);
  margin-bottom: 1.5rem;
}

.modal-form-row {
  display: flex;
  flex-direction: column;
  align-items: stretch;
  gap: 0.5rem;
  margin-bottom: 1rem;
  text-align: left;
}

.modal-form-row label {
  font-weight: 700;
  color: var(--text);
  font-size: 0.95rem;
}

.input-field {
  width: 100%;
  border: 1px solid var(--border);
  border-radius: 18px;
  padding: 0.9rem 1rem;
  font-size: 1rem;
  color: var(--text);
  background: var(--surface-light);
}

.textarea-field {
  min-height: 120px;
  resize: vertical;
}

.modal-form-actions {
  display: flex;
  gap: 0.75rem;
  flex-wrap: wrap;
  justify-content: center;
  margin-top: 1rem;
}

.file-picker-button {
  cursor: pointer;
}

.small-note {
  color: var(--text-muted);
  font-size: 0.9rem;
  margin-top: 0.35rem;
}

.modal-close-btn {
  width: 100%;
}

@media (max-width: 980px) {
  .profile-header,
  .profile-panels {
    grid-template-columns: 1fr;
    flex-direction: column;
  }

  .profile-header {
    flex-direction: column;
  }

  .profile-actions-row {
    flex-direction: row;
    flex-wrap: wrap;
    width: 100%;
  }

  .profile-card {
    width: 100%;
  }

  .profile-panels {
    grid-template-columns: 1fr;
  }
}

/* Адаптив для планшетов */
@media (max-width: 1024px) {
  .profile-page {
    padding: 1.5rem 1rem;
  }

  .profile-header {
    gap: 1rem;
    margin-bottom: 1.5rem;
  }

  .profile-card {
    gap: 1rem;
    padding: 1.25rem;
  }

  .avatar-wrapper {
    width: 140px;
    height: 140px;
  }

  .profile-name {
    font-size: 1.65rem;
  }

  .profile-actions-row {
    width: 100%;
  }

  .btn {
    padding: 0.8rem 1.2rem;
    font-size: 0.95rem;
  }

  .profile-panels {
    gap: 1.25rem;
  }

  .panel-card {
    padding: 1.25rem;
    min-height: 200px;
  }
}

/* Адаптив для мобильных устройств */
@media (max-width: 768px) {
  .profile-page {
    padding: 1rem 0.75rem;
  }

  .profile-header {
    flex-direction: column;
    gap: 1rem;
    margin-bottom: 1.25rem;
  }

  .profile-card {
    flex-direction: column;
    text-align: center;
    align-items: center;
    gap: 1rem;
    padding: 1rem;
  }

  .avatar-wrapper {
    width: 130px;
    height: 130px;
  }

  .profile-name {
    font-size: 1.4rem;
  }

  .profile-role,
  .profile-email {
    font-size: 0.9rem;
  }

  .profile-actions-row {
    width: 100%;
    flex-direction: column;
    gap: 0.6rem;
  }

  .btn {
    padding: 0.75rem 1rem;
    font-size: 0.9rem;
    width: 100%;
  }

  .profile-about-card,
  .profile-reviews-card {
    padding: 1rem;
    margin-bottom: 1.25rem;
    border-radius: 18px;
  }

  .about-header {
    flex-direction: column;
    align-items: flex-start;
    gap: 0.5rem;
  }

  .about-header h3 {
    font-size: 1rem;
  }

  .about-note {
    font-size: 0.85rem;
  }

  .about-text {
    min-height: 120px;
    padding: 0.9rem 1rem;
    font-size: 0.95rem;
    border-radius: 16px;
  }

  .profile-panels {
    grid-template-columns: 1fr;
    gap: 1rem;
  }

  .panel-card {
    padding: 1rem;
    min-height: auto;
    border-radius: 18px;
  }

  .panel-title-row h3 {
    font-size: 1rem;
  }

  .panel-item {
    padding: 0.9rem;
    border-radius: 14px;
    gap: 0.6rem;
  }

  .panel-item-row {
    font-size: 0.9rem;
    flex-direction: column;
    align-items: flex-start;
    gap: 0.4rem;
  }

  .panel-item-row > :first-child {
    width: 100%;
  }

  .mentor-price-row {
    width: 100%;
  }

  .mentor-price-controls {
    width: 100%;
    justify-content: flex-start;
    gap: 0.75rem;
  }

  .mentor-price-controls strong {
    flex: 0 0 auto;
    min-width: max-content;
  }

  .mentor-price-controls .btn-small {
    flex: 1;
    min-width: 120px;
    text-align: center;
  }

  .panel-item-actions {
    width: 100%;
  }

  .panel-item-actions .btn {
    width: 100%;
  }

  .modal-overlay {
    padding: 1rem;
  }

  .modal-window {
    max-width: 90%;
    padding: 1.5rem 1.25rem;
  }

  .modal-window h3 {
    font-size: 1.1rem;
    margin-bottom: 1rem;
  }

  .modal-form-row {
    margin-bottom: 0.9rem;
  }

  .modal-form-row label {
    font-size: 0.9rem;
  }

  .input-field {
    padding: 0.8rem 0.9rem;
    font-size: 0.95rem;
    border-radius: 14px;
  }

  .modal-form-actions {
    gap: 0.5rem;
    margin-top: 0.75rem;
  }

  .preview-avatar {
    width: 100px;
    height: 100px;
  }
}

/* Адаптив для маленьких экранов */
@media (max-width: 480px) {
  .profile-page {
    padding: 0.75rem 0.5rem;
  }

  .profile-header {
    gap: 0.75rem;
    margin-bottom: 1rem;
  }

  .profile-card {
    gap: 0.75rem;
    padding: 0.9rem;
  }

  .avatar-wrapper {
    width: 110px;
    height: 110px;
  }

  .avatar-placeholder.profile-avatar {
    font-size: 2.5rem;
  }

  .profile-name {
    font-size: 1.25rem;
  }

  .profile-role,
  .profile-email {
    font-size: 0.8rem;
  }

  .profile-actions-row {
    gap: 0.5rem;
  }

  .btn {
    padding: 0.65rem 0.9rem;
    font-size: 0.85rem;
    border-radius: 12px;
  }

  .btn-small {
    padding: 0.35rem 0.5rem;
    font-size: 0.75rem;
  }

  .profile-about-card,
  .profile-reviews-card {
    padding: 0.9rem;
    margin-bottom: 1rem;
    border-radius: 16px;
  }

  .about-header h3 {
    font-size: 0.95rem;
  }

  .about-note {
    font-size: 0.8rem;
  }

  .about-text {
    min-height: 100px;
    padding: 0.8rem 0.9rem;
    font-size: 0.9rem;
    border-radius: 12px;
  }

  .profile-panels {
    gap: 0.75rem;
  }

  .panel-card {
    padding: 0.85rem;
    border-radius: 16px;
  }

  .panel-title-row h3 {
    font-size: 0.95rem;
  }

  .panel-item {
    padding: 0.8rem;
    border-radius: 12px;
    gap: 0.5rem;
  }

  .panel-item-row {
    font-size: 0.85rem;
    flex-direction: column;
    align-items: flex-start;
    gap: 0.3rem;
  }

  .panel-item-row > :first-child {
    width: 100%;
  }

  .mentor-price-row {
    width: 100%;
  }

  .mentor-price-controls {
    width: 100%;
    justify-content: flex-start;
    gap: 0.6rem;
  }

  .mentor-price-controls strong {
    flex: 0 0 auto;
    min-width: max-content;
    white-space: nowrap;
    word-break: normal;
  }

  .mentor-price-controls .btn-small {
    flex: 1;
    min-width: 110px;
    padding: 0.55rem 0.75rem;
    font-size: 0.8rem;
    text-align: center;
  }

  .panel-item-actions {
    display: flex;
    flex-direction: column;
    gap: 0.4rem;
    margin-top: 0.5rem;
    width: 100%;
  }

  .panel-item-actions .btn {
    padding: 0.6rem 0.8rem;
    font-size: 0.8rem;
    width: 100%;
  }

  .modal-window {
    max-width: 95%;
    padding: 1.25rem 1rem;
  }

  .modal-window h3 {
    font-size: 1rem;
    margin-bottom: 0.75rem;
  }

  .modal-window p {
    font-size: 0.9rem;
    margin-bottom: 1rem;
  }

  .modal-form-row {
    margin-bottom: 0.75rem;
  }

  .modal-form-row label {
    font-size: 0.85rem;
  }

  .input-field {
    padding: 0.7rem 0.8rem;
    font-size: 0.9rem;
    border-radius: 12px;
  }

  .modal-form-actions {
    flex-direction: column;
    gap: 0.4rem;
  }

  .modal-close-btn {
    width: 100%;
  }

  .preview-avatar {
    width: 90px;
    height: 90px;
  }

  .small-note {
    font-size: 0.8rem;
  }

  .file-picker-button {
    width: 100%;
  }
}
</style>
