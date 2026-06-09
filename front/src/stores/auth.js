import { defineStore } from 'pinia'
import { ref, computed } from 'vue'

export const useAuthStore = defineStore('auth', () => {
  const user = ref(null)
  const token = ref(localStorage.getItem('token') || null)
  const roles = ref([])
  const loadingUser = ref(false)

  const isAuthenticated = computed(() => !!token.value && !!user.value)

  const hasRole = (role) => {
    return roles.value.some((r) => r === role)
  }

  const setUser = (userData) => {
    user.value = userData
    if (Array.isArray(userData?.roles)) {
      roles.value = userData.roles.map((r) => {
        if (typeof r === 'string') {
          return r
        }
        if (r && typeof r.name === 'string') {
          return r.name
        }
        return null
      }).filter(Boolean)
    } else {
      roles.value = []
    }
  }

  const setToken = (newToken) => {
    token.value = newToken
    localStorage.setItem('token', newToken)
  }

  const logout = async () => {
    try {
      if (token.value) {
        await fetch('/api/logout', {
          method: 'POST',
          headers: {
            'Content-Type': 'application/json',
            Authorization: `Bearer ${token.value}`,
          },
        })
      }
    } catch (error) {
      // Ignore logout errors.
    } finally {
      user.value = null
      token.value = null
      roles.value = []
      localStorage.removeItem('token')
    }
  }

  const loadUser = async (force = false) => {
    if (!token.value || (user.value && !force) || loadingUser.value) {
      return
    }

    loadingUser.value = true

    try {
      const response = await fetch('/api/me', {
        headers: {
          Authorization: `Bearer ${token.value}`,
        },
      })

      if (response.ok) {
        const userData = await response.json()
        setUser(userData)
      } else {
        const data = await response.json().catch(() => ({}))
        if (response.status === 403) {
          const reason = data.reason ? ` Причина: ${data.reason}` : ''
          throw new Error((data.message || 'Ваш аккаунт заблокирован') + reason)
        }
        await logout()
      }
    } catch (error) {
      await logout()
      if (error instanceof Error && error.message.includes('заблокирован')) {
        throw error
      }
    } finally {
      loadingUser.value = false
    }
  }

  return {
    user,
    token,
    roles,
    isAuthenticated,
    loadingUser,
    setUser,
    setToken,
    logout,
    loadUser,
    hasRole,
  }
})
