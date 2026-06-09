import { defineStore } from 'pinia'
import { computed, ref } from 'vue'
import { useAuthStore } from './auth'

export const useNotificationStore = defineStore('notification', () => {
  const notifications = ref([])
  const history = ref([])
  const loadingHistory = ref(false)

  const normalizeServerNotification = (notification) => ({
    id: notification.id,
    type: notification.type || 'info',
    title: notification.title || '',
    message: notification.message || notification.title || '',
    read: Boolean(notification.read),
    data: notification.data || {},
    createdAt: notification.created_at || notification.createdAt || new Date().toISOString(),
  })

  const addNotification = (notification) => {
    const id = Date.now()
    const notif = { ...notification, id }
    notifications.value.push(notif)

    if (notification.persistHistory) {
      history.value.unshift({ ...notif, read: false, createdAt: new Date().toISOString() })
      history.value = history.value.slice(0, 30)
    }

    if (notification.duration !== 0) {
      setTimeout(() => {
        removeNotification(id)
      }, notification.duration || 3000)
    }

    return id
  }

  const removeNotification = (id) => {
    notifications.value = notifications.value.filter(n => n.id !== id)
  }

  const unreadCount = computed(() => history.value.filter(n => !n.read).length)

  const fetchNotifications = async () => {
    const authStore = useAuthStore()
    if (!authStore.token) {
      history.value = []
      return
    }

    loadingHistory.value = true

    try {
      const response = await fetch('/api/notifications', {
        headers: {
          Authorization: `Bearer ${authStore.token}`,
        },
      })

      if (!response.ok) return

      const data = await response.json()
      history.value = (data.data || []).map(normalizeServerNotification)
    } finally {
      loadingHistory.value = false
    }
  }

  const markAllRead = async () => {
    const authStore = useAuthStore()
    history.value = history.value.map(n => ({ ...n, read: true }))

    if (!authStore.token) return

    await fetch('/api/notifications/read-all', {
      method: 'POST',
      headers: {
        Authorization: `Bearer ${authStore.token}`,
      },
    }).catch(() => {})
  }

  const clearHistory = async () => {
    const authStore = useAuthStore()
    history.value = []

    if (!authStore.token) return

    await fetch('/api/notifications', {
      method: 'DELETE',
      headers: {
        Authorization: `Bearer ${authStore.token}`,
      },
    }).catch(() => {})
  }

  const success = (message, duration = 3000) => {
    return addNotification({ type: 'success', message, duration })
  }

  const error = (message, duration = 5000) => {
    return addNotification({ type: 'error', message, duration })
  }

  const info = (message, duration = 3000) => {
    return addNotification({ type: 'info', message, duration })
  }

  const warning = (message, duration = 4000) => {
    return addNotification({ type: 'warning', message, duration })
  }

  return {
    notifications,
    history,
    loadingHistory,
    unreadCount,
    addNotification,
    removeNotification,
    fetchNotifications,
    markAllRead,
    clearHistory,
    success,
    error,
    info,
    warning,
  }
})
