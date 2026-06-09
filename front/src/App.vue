<script setup>
import { ref, computed, watch, onMounted, onUnmounted } from 'vue'
import { formatCurrency } from './utils/formatCurrency'
import { useRouter, useRoute } from 'vue-router'
import { useAuthStore } from './stores/auth'
import { useNotificationStore } from './stores/notification'
import NotificationContainer from './components/NotificationContainer.vue'
import StickyFooter from './components/StickyFooter.vue'

const router = useRouter()
const route = useRoute()
const authStore = useAuthStore()
const notificationStore = useNotificationStore()

const themeMode = ref(localStorage.getItem('theme') || 'dark')
const themeLabel = computed(() =>
  themeMode.value === 'dark' ? 'Светлая тема' : 'Тёмная тема'
)

const activateTheme = (mode) => {
  document.documentElement.dataset.theme = mode
  localStorage.setItem('theme', mode)
}

const toggleTheme = () => {
  themeMode.value = themeMode.value === 'dark' ? 'light' : 'dark'
}

onMounted(() => {
  activateTheme(themeMode.value)
  updateViewportState()
  window.addEventListener('resize', updateViewportState)
  document.addEventListener('click', handleDocumentClick)
})
watch(themeMode, activateTheme)

const isAuthenticated = computed(() => authStore.isAuthenticated)
const isAdmin = computed(() => authStore.hasRole('admin'))
const isModerator = computed(() => authStore.hasRole('moderator'))
const formattedBalance = computed(() => {
  const balanceValue = authStore.user?.balance ?? 0
  const numericValue = parseFloat(balanceValue)
  return isNaN(numericValue) ? '0.00' : numericValue.toFixed(2)
})

const showNavbar = computed(() => !route.meta.noNavbar)
const showFooter = computed(() => showNavbar.value && !route.meta.noFooter)

const showNotifications = ref(false)
const showMobileMenu = ref(false)
const notificationsDropdownRef = ref(null)
const desktopNotificationButtonRef = ref(null)
const mobileNotificationButtonRef = ref(null)
const isMobileViewport = ref(false)
const notificationPanelPosition = ref({ top: 0, left: 0 })
const notificationHistory = computed(() => notificationStore.history)
const unreadNotifications = computed(() => notificationStore.unreadCount)
let notificationsInterval = null

const notificationDropdownStyle = computed(() => {
  if (isMobileViewport.value) return {}

  return {
    top: `${notificationPanelPosition.value.top}px`,
    left: `${notificationPanelPosition.value.left}px`,
  }
})

const updateViewportState = () => {
  isMobileViewport.value = window.innerWidth <= 768
}

const positionNotificationsPanel = (buttonElement) => {
  if (!buttonElement || isMobileViewport.value) return

  const rect = buttonElement.getBoundingClientRect()
  const panelWidth = Math.min(360, window.innerWidth - 32)
  const left = Math.min(
    Math.max(16, rect.right - panelWidth),
    window.innerWidth - panelWidth - 16
  )

  notificationPanelPosition.value = {
    top: rect.bottom + window.scrollY + 10,
    left: left + window.scrollX,
  }
}

const toggleMobileMenu = () => {
  showMobileMenu.value = !showMobileMenu.value
}

const logout = async () => {
  await authStore.logout()
  notificationStore.clearHistory()
  showNotifications.value = false
  router.push('/')
}

const closeNotifications = () => {
  showNotifications.value = false
}

const toggleNotifications = async (event) => {
  const buttonElement = event?.currentTarget
  showNotifications.value = !showNotifications.value

  if (showNotifications.value) {
    positionNotificationsPanel(buttonElement)
    await notificationStore.fetchNotifications()
    await notificationStore.markAllRead()
  }
}

const clearNotifications = async () => {
  await notificationStore.clearHistory()
  showNotifications.value = false
}

const handleDocumentClick = (event) => {
  if (!showNotifications.value || isMobileViewport.value) return

  const target = event.target
  if (
    notificationsDropdownRef.value?.contains(target) ||
    desktopNotificationButtonRef.value?.contains(target) ||
    mobileNotificationButtonRef.value?.contains(target)
  ) {
    return
  }

  closeNotifications()
}

const formatNotificationTime = (dateString) => {
  const date = new Date(dateString)
  return date.toLocaleTimeString('ru-RU', { hour: '2-digit', minute: '2-digit' })
}

const goToPayments = () => {
  router.push('/payments')
}

watch(
  isAuthenticated,
  (authenticated) => {
    if (authenticated) {
      notificationStore.fetchNotifications()
      if (!notificationsInterval) {
        notificationsInterval = window.setInterval(() => {
          notificationStore.fetchNotifications()
        }, 15000)
      }
      return
    }

    notificationStore.clearHistory()
    if (notificationsInterval) {
      window.clearInterval(notificationsInterval)
      notificationsInterval = null
    }
  },
  { immediate: true }
)

onUnmounted(() => {
  if (notificationsInterval) {
    window.clearInterval(notificationsInterval)
  }
  window.removeEventListener('resize', updateViewportState)
  document.removeEventListener('click', handleDocumentClick)
})
</script>

<template>
  <div id="app" class="app-layout">
    <nav v-if="showNavbar" class="navbar">
      <div class="navbar-inner">
        <div class="nav-brand">
          <router-link to="/">SkillSwap</router-link>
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
        </div>
        <ul class="nav-links">
        <li v-if="!isAuthenticated">
          <router-link to="/login">Вход</router-link>
        </li>
        <li v-if="!isAuthenticated">
          <router-link to="/register">Регистрация</router-link>
        </li>
        <li v-if="isAuthenticated && isAdmin">
          <router-link to="/admin">Админка</router-link>
        </li>
        <li v-if="isAuthenticated && isModerator">
          <router-link to="/dashboard">Панель</router-link>
        </li>
        <li v-if="isAuthenticated">
          <router-link to="/catalog">Каталог</router-link>
        </li>
        <li v-if="isAuthenticated">
          <router-link to="/mentors">Менторы</router-link>
        </li>
        <li v-if="isAuthenticated">
          <router-link to="/messenger">Чаты</router-link>
        </li>
        
        <li v-if="isAuthenticated" class="notifications-nav">
          <button
            ref="desktopNotificationButtonRef"
            type="button"
            class="notification-button"
            aria-label="Уведомления"
            @click.stop="toggleNotifications"
          >
            <svg
              class="notification-bell"
              width="24"
              height="24"
              viewBox="0 0 24 24"
              fill="none"
              aria-hidden="true"
            >
              <path
                d="M13.73 21C13.5542 21.3031 13.3019 21.5547 12.9982 21.7295C12.6946 21.9044 12.3504 21.9965 12 21.9965C11.6496 21.9965 11.3054 21.9044 11.0018 21.7295C10.6982 21.5547 10.4458 21.3031 10.27 21"
                stroke="currentColor"
                stroke-width="2"
                stroke-linecap="round"
                stroke-linejoin="round"
              />
              <path
                d="M18 10C18 8.4087 17.3679 6.88258 16.2426 5.75736C15.1174 4.63214 13.5913 4 12 4C10.4087 4 8.88258 4.63214 7.75736 5.75736C6.63214 6.88258 6 8.4087 6 10C6 17 3 19 3 19H21C21 19 18 17 18 10Z"
                stroke="currentColor"
                stroke-width="2"
                stroke-linecap="round"
                stroke-linejoin="round"
              />
            </svg>
            <span v-if="unreadNotifications" class="notification-badge">{{ unreadNotifications }}</span>
          </button>
        </li>
        <li v-if="isAuthenticated">
          <button type="button" class="balance-button" @click="goToPayments">
            Баланс: {{ $formatCurrency(authStore.user?.balance) }}
          </button>
        </li>
        <li v-if="isAuthenticated">
          <router-link to="/profile">Профиль</router-link>
        </li>
        <li v-if="isAuthenticated">
          <button @click="logout">Выйти</button>
        </li>
        </ul>

        <button
          v-if="isAuthenticated"
          ref="mobileNotificationButtonRef"
          type="button"
          class="notification-button mobile-notifications-button"
          aria-label="Уведомления"
          @click.stop="toggleNotifications"
        >
          <svg
            class="notification-bell"
            width="24"
            height="24"
            viewBox="0 0 24 24"
            fill="none"
            aria-hidden="true"
          >
            <path
              d="M13.73 21C13.5542 21.3031 13.3019 21.5547 12.9982 21.7295C12.6946 21.9044 12.3504 21.9965 12 21.9965C11.6496 21.9965 11.3054 21.9044 11.0018 21.7295C10.6982 21.5547 10.4458 21.3031 10.27 21"
              stroke="currentColor"
              stroke-width="2"
              stroke-linecap="round"
              stroke-linejoin="round"
            />
            <path
              d="M18 10C18 8.4087 17.3679 6.88258 16.2426 5.75736C15.1174 4.63214 13.5913 4 12 4C10.4087 4 8.88258 4.63214 7.75736 5.75736C6.63214 6.88258 6 8.4087 6 10C6 17 3 19 3 19H21C21 19 18 17 18 10Z"
              stroke="currentColor"
              stroke-width="2"
              stroke-linecap="round"
              stroke-linejoin="round"
            />
          </svg>
          <span v-if="unreadNotifications" class="notification-badge">{{ unreadNotifications }}</span>
        </button>
        
        <!-- Бургер меню для мобильных -->
        <button type="button" class="burger-menu" @click="toggleMobileMenu" aria-label="Меню">
          <span :class="{ active: showMobileMenu }"></span>
          <span :class="{ active: showMobileMenu }"></span>
          <span :class="{ active: showMobileMenu }"></span>
        </button>
      </div>

      <!-- Мобильное меню для авторизованных -->
      <div v-if="showMobileMenu && isAuthenticated" class="mobile-menu">
        <router-link to="/catalog" class="mobile-menu-item" @click="showMobileMenu = false">
          <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
            <path d="M6 9l6 6 6-6"/>
          </svg>
          Каталог
        </router-link>
        <router-link to="/mentors" class="mobile-menu-item" @click="showMobileMenu = false">
          <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
            <path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/>
            <circle cx="9" cy="7" r="4"/>
            <path d="M23 21v-2a4 4 0 0 0-3-3.87"/>
            <path d="M16 3.13a4 4 0 0 1 0 7.75"/>
          </svg>
          Менторы
        </router-link>
        <router-link to="/messenger" class="mobile-menu-item" @click="showMobileMenu = false">
          <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
            <path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/>
          </svg>
          Чаты
        </router-link>
        <router-link to="/profile" class="mobile-menu-item" @click="showMobileMenu = false">
          <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
            <path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/>
            <circle cx="12" cy="7" r="4"/>
          </svg>
          Профиль
        </router-link>
        <div class="mobile-menu-balance">
          <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
            <circle cx="12" cy="12" r="10"/>
            <path d="M12 6v6m-3-3h6"/>
          </svg>
          <div class="balance-info">
            <span class="balance-label">Баланс:</span>
            <span class="balance-value">{{ $formatCurrency(authStore.user?.balance) }}</span>
          </div>
          <button class="balance-topup-btn" @click="router.push('/payments'); showMobileMenu = false">+</button>
        </div>
        <hr class="mobile-menu-divider" />
        <button class="mobile-menu-item" @click="logout">
          <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
            <path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4M16 17l5-5-5-5M21 12H9"/>
          </svg>
          Выйти
        </button>
      </div>

      <!-- Мобильное меню для неавторизованных -->
      <div v-if="showMobileMenu && !isAuthenticated" class="mobile-menu">
        <router-link to="/login" class="mobile-menu-item" @click="showMobileMenu = false">
          <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
            <path d="M15 3h4a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2h-4M10 17l5-5-5-5M19.8 12H9"/>
          </svg>
          Вход
        </router-link>
        <router-link to="/register" class="mobile-menu-item" @click="showMobileMenu = false">
          <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
            <path d="M16 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/>
            <circle cx="10.5" cy="7" r="3.5"/>
            <path d="M22 21v-2a4 4 0 0 0-3-3.87M16 3.13a4 4 0 0 1 0 7.75"/>
          </svg>
          Регистрация
        </router-link>
      </div>
    </nav>

    <main :class="['main-content', { 'main-content--full': route.meta.fullWidth }]">
      <router-view />
    </main>

    <StickyFooter v-if="showFooter" />

    <div
      v-if="showNotifications"
      ref="notificationsDropdownRef"
      class="notifications-dropdown"
      :style="notificationDropdownStyle"
      @click.stop
    >
      <div class="notifications-header">
        <strong>Уведомления</strong>
        <div class="notifications-header-actions">
          <button
            v-if="notificationHistory.length"
            type="button"
            class="notifications-clear"
            @click="clearNotifications"
          >
            Очистить
          </button>
          <button
            type="button"
            class="notifications-close"
            aria-label="Закрыть уведомления"
            @click="closeNotifications"
          >
            ×
          </button>
        </div>
      </div>
      <div v-if="notificationHistory.length === 0" class="notifications-empty">
        Новых уведомлений нет
      </div>
      <div v-else class="notifications-list">
        <div
          v-for="notification in notificationHistory"
          :key="notification.id"
          :class="['notification-history-item', `notification-history-${notification.type}`]"
        >
          <div v-if="notification.title" class="notification-history-title">{{ notification.title }}</div>
          <div class="notification-history-message">{{ notification.message }}</div>
          <div class="notification-history-time">{{ formatNotificationTime(notification.createdAt) }}</div>
        </div>
      </div>
    </div>

    <NotificationContainer />
  </div>
</template>

<style scoped>
:global(*) {
  margin: 0;
  padding: 0;
  box-sizing: border-box;
}

.navbar {
  background: var(--surface);
  color: var(--text);
  padding: 0 1rem;
  border-bottom: 1px solid rgba(148, 163, 184, 0.12);
  backdrop-filter: blur(18px);
  position: relative;
  z-index: 1001;
}

.navbar-inner {
  width: min(100%, 1280px);
  margin: 0 auto;
  padding: 1rem 0;
  display: flex;
  justify-content: space-between;
  align-items: center;
  position: relative;
  gap: 1.5rem;
}

.nav-brand {
  display: flex;
  align-items: center;
  gap: 1rem;
  font-size: 1.5rem;
  font-weight: 700;
}

.nav-brand a {
  color: inherit;
  text-decoration: none;
  transition: none;
}

.nav-brand a:hover {
  opacity: 1;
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

.nav-links {
  display: flex;
  list-style: none;
  gap: 1rem;
  align-items: center;
}

.nav-links a,
.nav-links button {
  color: var(--text);
  text-decoration: none;
  transition: opacity 0.25s ease, background 0.25s ease;
}

.nav-links a:hover,
.nav-links button:hover {
  opacity: 0.85;
}

.nav-links button {
  background: rgba(255, 255, 255, 0.08);
  border: 1px solid rgba(255, 255, 255, 0.1);
  border-radius: 999px;
  padding: 0.55rem 0.95rem;
}

.balance-button {
  background: rgba(255, 255, 255, 0.08);
  border-color: rgba(255, 255, 255, 0.15);
}

.notifications-nav {
  position: relative;
}

.notification-button {
  position: relative;
  display: inline-flex;
  align-items: center;
  justify-content: center;
  width: 2.85rem;
  height: 2.85rem;
  padding: 0;
  background: var(--surface-light);
  border-color: var(--border);
}

.notification-bell {
  width: 24px;
  height: 24px;
  color: var(--text);
  display: block;
  flex-shrink: 0;
  transition: color 0.2s ease;
}

.notification-button:hover .notification-bell {
  color: var(--accent);
}

.mobile-notifications-button {
  display: none;
  flex-shrink: 0;
}

.notification-badge {
  position: absolute;
  top: -0.45rem;
  right: -0.45rem;
  min-width: 1.25rem;
  height: 1.25rem;
  padding: 0 0.35rem;
  border-radius: 999px;
  display: inline-flex;
  align-items: center;
  justify-content: center;
  background: #ef4444;
  color: white;
  font-size: 0.75rem;
  font-weight: 700;
}

.notifications-dropdown {
  position: absolute;
  width: min(360px, calc(100vw - 4rem));
  max-height: 420px;
  overflow: hidden;
  background: var(--surface-strong);
  border: 1px solid var(--border);
  border-radius: 18px;
  box-shadow: var(--shadow);
  z-index: 99999;
}

.notifications-header {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 1rem;
  padding: 1rem;
  border-bottom: 1px solid var(--border);
}

.notifications-clear {
  padding: 0;
  border: none;
  background: transparent;
  color: var(--text-muted);
  cursor: pointer;
}

.notifications-header-actions {
  display: inline-flex;
  align-items: center;
  gap: 0.75rem;
}

.notifications-close {
  display: none;
  width: 2.2rem;
  height: 2.2rem;
  border: 1px solid var(--border);
  border-radius: 50%;
  background: var(--surface-light);
  color: var(--text);
  font-size: 1.45rem;
  line-height: 1;
  cursor: pointer;
}

.notifications-empty {
  padding: 1rem;
  color: var(--text-muted);
}

.notifications-list {
  max-height: 340px;
  overflow-y: auto;
}

.notification-history-item {
  padding: 0.9rem 1rem;
  border-left: 3px solid var(--border);
  border-bottom: 1px solid var(--border);
}

.notification-history-item:last-child {
  border-bottom: none;
}

.notification-history-success {
  border-left-color: #22c55e;
}

.notification-history-error {
  border-left-color: #ef4444;
}

.notification-history-warning {
  border-left-color: #f59e0b;
}

.notification-history-info {
  border-left-color: #38bdf8;
}

.notification-history-message {
  color: var(--text);
  line-height: 1.4;
  font-size: 0.95rem;
}

.notification-history-title {
  margin-bottom: 0.2rem;
  color: var(--text);
  font-size: 0.92rem;
  font-weight: 700;
}

.notification-history-time {
  margin-top: 0.35rem;
  color: var(--text-muted);
  font-size: 0.8rem;
}

.modal-overlay {
  position: fixed;
  inset: 0;
  background: rgba(0, 0, 0, 0.5);
  display: flex;
  justify-content: center;
  align-items: center;
  z-index: 1000;
}

.modal-box {
  width: min(520px, 90%);
  background: var(--surface);
  border: 1px solid var(--border);
  border-radius: 18px;
  box-shadow: var(--shadow);
  padding: 1.75rem;
}

.modal-header {
  display: flex;
  justify-content: space-between;
  align-items: center;
  margin-bottom: 1rem;
}

.modal-close {
  font-size: 1.75rem;
  background: transparent;
  border: none;
  color: var(--text);
  cursor: pointer;
  line-height: 1;
}

.modal-body label {
  display: block;
  margin-bottom: 1rem;
  color: var(--text);
  font-weight: 600;
}

.modal-body input,
.modal-body select {
  width: 100%;
  padding: 0.95rem 1rem;
  margin-top: 0.5rem;
  border: 1px solid var(--border);
  border-radius: 14px;
  background: var(--surface-light);
  color: var(--text);
}

.modal-actions {
  display: flex;
  justify-content: flex-end;
  gap: 0.75rem;
  margin-top: 1.5rem;
}

.btn {
  border: none;
  border-radius: 12px;
  padding: 0.85rem 1.35rem;
  cursor: pointer;
  color: var(--text);
}

.btn-primary {
  background: var(--accent);
  color: var(--bg);
}

.btn-secondary {
  background: var(--surface-light);
  color: var(--text);
}

.app-layout {
  display: flex;
  flex-direction: column;
  min-height: 100vh;
}

.main-content {
  flex: 1;
  max-width: 1200px;
  width: 100%;
  margin: 2rem auto;
  padding: 0 2rem;
}

.main-content--full {
  max-width: 1280px;
  width: 100%;
  margin: 1.25rem auto 2.5rem;
  padding: 0 clamp(1rem, 4vw, 2rem);
}

/* Бургер меню */
.burger-menu {
  display: none;
  flex-direction: column;
  background: transparent;
  border: none;
  cursor: pointer;
  gap: 0.4rem;
  padding: 0;
  margin-left: auto;
  position: relative;
  z-index: 99999;
}

.burger-menu span {
  width: 24px;
  height: 3px;
  background-color: var(--text);
  border-radius: 2px;
  transition: all 0.3s ease;
}

.burger-menu span:nth-child(1).active {
  transform: rotate(45deg) translate(10px, 10px);
}

.burger-menu span:nth-child(2).active {
  opacity: 0;
}

.burger-menu span:nth-child(3).active {
  transform: rotate(-45deg) translate(7px, -7px);
}

/* Мобильное меню */
.mobile-menu {
  display: none;
  position: fixed;
  top: 100%;
  left: 0;
  right: 0;
  background: var(--surface-strong);
  border-bottom: 1px solid var(--border);
  border-top: 1px solid var(--border);
  padding: 1rem;
  gap: 0.5rem;
  z-index: 999999;
  animation: slideDown 0.3s ease;
}

@keyframes slideDown {
  from {
    transform: translateY(-10px);
    opacity: 0;
  }
  to {
    transform: translateY(0);
    opacity: 1;
  }
}

.mobile-menu-item {
  display: flex;
  align-items: center;
  gap: 0.75rem;
  padding: 0.75rem 1rem;
  color: var(--text);
  text-decoration: none;
  border-radius: 8px;
  transition: background 0.2s ease;
  border: none;
  background: transparent;
  cursor: pointer;
  font-size: 0.95rem;
  text-align: left;
  width: 100%;
}

.mobile-menu-item:hover {
  background: var(--surface-light);
}

.mobile-menu-item svg {
  flex-shrink: 0;
  color: var(--accent);
}

.mobile-menu-divider {
  border: none;
  height: 1px;
  background: var(--border);
  margin: 0.5rem 0;
}

.mobile-menu-balance {
  display: flex;
  align-items: center;
  gap: 0.75rem;
  padding: 0.75rem 1rem;
  margin: 0.5rem 0;
  background: var(--surface-light);
  border-radius: 12px;
  color: var(--text);
}

.mobile-menu-balance svg {
  flex-shrink: 0;
  color: var(--accent);
}

.balance-info {
  display: flex;
  flex-direction: column;
  flex: 1;
  gap: 0.25rem;
}

.balance-label {
  font-size: 0.85rem;
  color: var(--text-muted);
}

.balance-value {
  font-size: 1rem;
  font-weight: 700;
  color: var(--text);
}

.balance-topup-btn {
  padding: 0.4rem 0.6rem;
  background: linear-gradient(135deg, #0ea5e9, #0284c7);
  color: white;
  border: none;
  border-radius: 8px;
  cursor: pointer;
  font-weight: 700;
  font-size: 1.1rem;
  transition: opacity 0.2s ease, transform 0.2s ease;
}

.balance-topup-btn:hover {
  opacity: 0.9;
  transform: scale(1.1);
}

/* Адаптивные стили для планшетов и мобильных */
@media (max-width: 1024px) {
  .navbar {
    padding: 0 1rem;
  }

  .navbar-inner {
    padding: 1rem 0;
    gap: 1rem;
  }

  .nav-brand {
    font-size: 1.25rem;
    gap: 0.5rem;
  }

  .nav-links {
    gap: 0.5rem;
  }

  .nav-links a,
  .nav-links button {
    font-size: 0.9rem;
  }

  .nav-links button {
    padding: 0.5rem 0.75rem;
  }

  .main-content {
    margin: 1rem auto;
    padding: 0 1rem;
  }

  .notifications-dropdown {
    width: min(340px, calc(100vw - 2rem));
  }
}

@media (max-width: 768px) {
  .navbar {
    padding: 0 1rem;
  }

  .navbar-inner {
    padding: 0.75rem 0;
    flex-wrap: nowrap;
    gap: 0.5rem;
    position: relative;
  }

  .nav-brand {
    font-size: 1.1rem;
    width: auto;
    margin-right: auto;
    gap: 0.5rem;
    flex-shrink: 0;
  }

  .nav-links {
    display: none;
  }

  .mobile-notifications-button {
    display: inline-flex;
    width: 2.85rem;
    height: 2.85rem;
    border-radius: 50%;
    background: var(--surface-light);
    border: 1px solid var(--border);
  }

  .burger-menu {
    display: flex;
    margin-left: 0;
  }

  .mobile-menu {
    display: flex;
    flex-direction: column;
  }

  .notifications-dropdown {
    position: fixed;
    inset: 0;
    width: 100%;
    max-height: none;
    border-radius: 0;
    border: none;
    background: color-mix(in srgb, var(--surface-strong) 86%, transparent);
    backdrop-filter: blur(18px);
    display: flex;
    flex-direction: column;
  }

  .notifications-list {
    max-height: none;
    flex: 1;
  }

  .notifications-header {
    min-height: 4.5rem;
    padding: 1rem 1.25rem;
  }

  .notifications-close {
    display: inline-flex;
    align-items: center;
    justify-content: center;
  }

  .notifications-empty {
    flex: 1;
    display: grid;
    place-items: center;
    padding: 2rem;
    text-align: center;
  }

  .modal-box {
    width: 95%;
    padding: 1.5rem 1.25rem;
  }

  .modal-header {
    margin-bottom: 0.75rem;
  }

  .modal-header h2 {
    font-size: 1.25rem;
  }

  .modal-body label {
    font-size: 0.9rem;
    margin-bottom: 0.75rem;
  }

  .modal-body input,
  .modal-body select {
    padding: 0.8rem 0.9rem;
    font-size: 0.95rem;
  }

  .modal-actions {
    gap: 0.5rem;
    margin-top: 1rem;
  }

  .btn {
    padding: 0.75rem 1rem;
    font-size: 0.9rem;
    flex: 1;
  }

  .main-content {
    margin: 0.5rem auto;
    padding: 0 1rem;
  }

  .main-content--full {
    margin: 0.75rem auto 2rem;
    padding: 0 1rem;
  }
}

@media (max-width: 480px) {
  .navbar {
    padding: 0 0.75rem;
  }

  .navbar-inner {
    padding: 0.6rem 0;
  }

  .nav-brand {
    font-size: 1rem;
  }

  .nav-links a,
  .nav-links button {
    font-size: 0.75rem;
  }

  .nav-links button {
    padding: 0.4rem 0.5rem;
  }

  .notification-badge {
    min-width: 1.1rem;
    height: 1.1rem;
    font-size: 0.65rem;
    top: -0.35rem;
    right: -0.35rem;
  }

  .notifications-dropdown {
    max-height: none;
  }

  .notifications-list {
    max-height: none;
  }

  .notifications-header {
    padding: 0.75rem;
  }

  .notification-history-item {
    padding: 0.75rem 0.9rem;
  }

  .notification-history-message {
    font-size: 0.9rem;
  }

  .notification-history-time {
    font-size: 0.75rem;
  }

  .modal-box {
    width: 98%;
    padding: 1.25rem 1rem;
  }

  .modal-header h2 {
    font-size: 1.1rem;
  }

  .modal-close {
    font-size: 1.5rem;
  }

  .modal-body label {
    font-size: 0.85rem;
  }

  .modal-body input,
  .modal-body select {
    padding: 0.7rem 0.8rem;
    font-size: 0.9rem;
  }

  .btn {
    padding: 0.7rem 0.9rem;
    font-size: 0.85rem;
  }

  .main-content {
    padding: 0 0.75rem;
  }

  .main-content--full {
    padding: 0 0.75rem;
  }

  .burger-menu {
    display: flex;
  }

  .burger-menu span {
    width: 22px;
    height: 2.5px;
  }

  .mobile-menu {
    display: flex;
    flex-direction: column;
    top: 100%;
  }

  .mobile-menu-item {
    padding: 0.65rem 0.9rem;
    font-size: 0.9rem;
  }

  .mobile-menu-item svg {
    width: 18px;
    height: 18px;
  }

  .burger-menu:focus {
    outline: none;
  }
}
</style>

<style>
:root {
  color-scheme: dark;
  --bg: #080b12;
  --surface: rgba(12, 18, 33, 0.92);
  --surface-strong: rgba(16, 26, 48, 0.98);
  --surface-light: rgba(29, 41, 60, 0.92);
  --border: rgba(148, 163, 184, 0.18);
  --text: #d9e2ec;
  --text-muted: #8f9bb3;
  --accent: #d9dfe7;
  --shadow: 0 24px 100px rgba(5, 10, 25, 0.55);
  --glass: rgba(12, 18, 33, 0.72);
}

[data-theme='light'] {
  color-scheme: light;
  --bg: #f8fafc;
  --surface: rgba(248, 250, 252, 0.92);
  --surface-strong: rgba(255, 255, 255, 0.96);
  --surface-light: rgba(241, 245, 249, 0.96);
  --border: rgba(148, 163, 184, 0.28);
  --text: #0f172a;
  --text-muted: #475569;
  --accent: #1f2937;
  --shadow: 0 24px 100px rgba(15, 23, 42, 0.12);
  --glass: rgba(255, 255, 255, 0.72);
}

html,
body,
#app {
  min-height: 100%;
}

body {
  margin: 0;
  padding: 0;
  font-family: Inter, system-ui, -apple-system, BlinkMacSystemFont, 'Segoe UI', sans-serif;
  background: radial-gradient(circle at top, rgba(255,255,255,0.06), transparent 38%),
    radial-gradient(circle at bottom right, rgba(255,255,255,0.08), transparent 28%),
    var(--bg);
  color: var(--text);
  transition: background 0.35s ease, color 0.35s ease;
}

#app {
  background: transparent;
}
</style>
