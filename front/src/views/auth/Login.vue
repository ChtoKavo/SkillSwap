<script setup>
import { ref } from 'vue'
import { useRouter } from 'vue-router'
import { useAuthStore } from '../../stores/auth'
import { useNotificationStore } from '../../stores/notification'

const router = useRouter()
const authStore = useAuthStore()
const notificationStore = useNotificationStore()

const email = ref('')
const password = ref('')
const loading = ref(false)
const showPassword = ref(false)

const handleLogin = async () => {
  const trimmedEmail = email.value.trim()

  if (!trimmedEmail || !password.value) {
    notificationStore.error('Пожалуйста, заполните все поля')
    return
  }

  loading.value = true
  try {
    const response = await fetch('/api/login', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ email: trimmedEmail, password: password.value }),
    })

    const data = await response.json().catch(() => ({}))

    if (response.ok) {
      authStore.setToken(data.token)
      authStore.setUser(data.user)
      notificationStore.success('Вход выполнен')
      router.push(
        authStore.hasRole('admin')
          ? '/admin'
          : authStore.hasRole('moderator')
          ? '/dashboard'
          : '/profile'
      )
      return
    }

    if (response.status === 403) {
      const reason = data.reason ? ` Причина: ${data.reason}` : ''
      notificationStore.error((data.message || 'Ваш аккаунт заблокирован') + reason)
      return
    }

    notificationStore.error(data.message || 'Неверный email или пароль')
  } catch (error) {
    notificationStore.error('Ошибка входа: ' + error.message)
  } finally {
    loading.value = false
  }
}
</script>

<template>
  <div class="login-container">
    <div class="login-box">
      <h1>Вход в SkillSwap</h1>
      <form @submit.prevent="handleLogin">
        <div class="form-group">
          <label for="email">Email</label>
          <input
            id="email"
            v-model="email"
            type="email"
            placeholder="Введите email"
            maxlength="255"
            required
          />
        </div>

        <div class="form-group">
          <label for="password">Пароль</label>
          <div class="password-field">
            <input
              id="password"
              v-model="password"
              :type="showPassword ? 'text' : 'password'"
              placeholder="Введите пароль"
              maxlength="255"
              required
            />
            <button
              type="button"
              class="password-toggle"
              :aria-label="showPassword ? 'Скрыть пароль' : 'Показать пароль'"
              :aria-pressed="showPassword"
              @click="showPassword = !showPassword"
            >
              <svg
                v-if="!showPassword"
                width="20"
                height="20"
                viewBox="0 0 24 24"
                fill="none"
                stroke="currentColor"
                stroke-width="2"
                stroke-linecap="round"
                stroke-linejoin="round"
                aria-hidden="true"
              >
                <path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7-10-7-10-7Z" />
                <circle cx="12" cy="12" r="3" />
              </svg>
              <svg
                v-else
                width="20"
                height="20"
                viewBox="0 0 24 24"
                fill="none"
                stroke="currentColor"
                stroke-width="2"
                stroke-linecap="round"
                stroke-linejoin="round"
                aria-hidden="true"
              >
                <path d="M3 3l18 18" />
                <path d="M10.6 10.6A2 2 0 0 0 13.4 13.4" />
                <path d="M9.9 4.2A9.8 9.8 0 0 1 12 4c6.5 0 10 8 10 8a18.5 18.5 0 0 1-3.1 4.4" />
                <path d="M6.1 6.4A18.7 18.7 0 0 0 2 12s3.5 8 10 8a9.7 9.7 0 0 0 4.1-.9" />
              </svg>
            </button>
          </div>
        </div>

        <button type="submit" :disabled="loading">
          {{ loading ? 'Вход...' : 'Войти' }}
        </button>
      </form>

      <p class="register-link">
        Нет аккаунта? <router-link to="/register">Зарегистрируйтесь</router-link>
      </p>
    </div>
  </div>
</template>

<style scoped>
.login-container {
  display: flex;
  justify-content: center;
  align-items: center;
  min-height: calc(100vh - 80px);
  background: var(--bg);
}

.login-box {
  background: var(--surface);
  padding: 2rem;
  border-radius: 20px;
  box-shadow: var(--shadow);
  width: 100%;
  max-width: 420px;
  border: 1px solid rgba(148, 163, 184, 0.15);
}

.login-box h1 {
  text-align: center;
  margin-bottom: 1.75rem;
  color: var(--text);
}

.form-group {
  margin-bottom: 1rem;
}

.form-group label {
  display: block;
  margin-bottom: 0.5rem;
  color: var(--text-muted);
  font-weight: 600;
}

.form-group input {
  width: 100%;
  padding: 0.95rem 1rem;
  border: 1px solid var(--border);
  border-radius: 14px;
  background: var(--surface-light);
  color: var(--text);
  font-size: 1rem;
}

.password-field {
  position: relative;
}

.password-field input {
  padding-right: 3.25rem;
}

.form-group input:focus {
  outline: none;
  box-shadow: 0 0 0 3px rgba(226, 232, 240, 0.12);
  border-color: rgba(226, 232, 240, 0.35);
}

.password-toggle {
  position: absolute;
  top: 50%;
  right: 0.65rem;
  display: grid;
  place-items: center;
  width: 2.25rem;
  height: 2.25rem;
  padding: 0;
  border: none;
  border-radius: 10px;
  background: transparent;
  color: var(--text-muted);
  transform: translateY(-50%);
}

.password-toggle:hover:not(:disabled) {
  color: var(--text);
  background: rgba(148, 163, 184, 0.12);
  transform: translateY(-50%);
}

.password-toggle:focus-visible {
  outline: 3px solid rgba(226, 232, 240, 0.16);
  outline-offset: 2px;
}

button {
  width: 100%;
  padding: 0.95rem;
  background: var(--accent);
  color: var(--bg);
  border: none;
  border-radius: 14px;
  font-size: 1rem;
  font-weight: 700;
  cursor: pointer;
  transition: transform 0.2s;
}

button:hover:not(:disabled) {
  transform: translateY(-2px);
}

button:disabled {
  opacity: 0.75;
  cursor: not-allowed;
}

.register-link {
  text-align: center;
  margin-top: 1.25rem;
  color: var(--text-muted);
}

.register-link a {
  color: var(--accent);
  text-decoration: none;
  font-weight: 600;
}

.register-link a:hover {
  text-decoration: underline;
}
</style>
