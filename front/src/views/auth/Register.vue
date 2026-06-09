<script setup>
import { ref } from 'vue'
import { useRouter } from 'vue-router'
import { useNotificationStore } from '../../stores/notification'

const router = useRouter()
const notificationStore = useNotificationStore()

const name = ref('')
const email = ref('')
const password = ref('')
const passwordConfirm = ref('')
const agreeToPolicy = ref(false)
const loading = ref(false)
const showPassword = ref(false)
const showPasswordConfirm = ref(false)

const handleRegister = async () => {
  const trimmedName = name.value.trim()
  const trimmedEmail = email.value.trim()
  const emailPattern = /^[^\s@]+@[^\s@]+\.[^\s@]+$/

  if (!trimmedName || !trimmedEmail || !password.value || !passwordConfirm.value) {
    notificationStore.error('Пожалуйста, заполните все поля')
    return
  }

  if (trimmedName.length < 2 || trimmedName.length > 255) {
    notificationStore.error('Имя должно быть от 2 до 255 символов')
    return
  }

  if (!emailPattern.test(trimmedEmail)) {
    notificationStore.error('Введите корректный email')
    return
  }

  if (!agreeToPolicy.value) {
    notificationStore.error('Пожалуйста, согласитесь с политикой конфиденциальности')
    return
  }

  if (password.value.length < 8) {
    notificationStore.error('Пароль должен содержать минимум 8 символов')
    return
  }

  if (password.value !== passwordConfirm.value) {
    notificationStore.error('Пароли не совпадают')
    return
  }

  loading.value = true
  try {
    const response = await fetch('/api/register', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({
        name: trimmedName,
        email: trimmedEmail,
        password: password.value,
        password_confirmation: passwordConfirm.value,
      }),
    })

    if (response.ok) {
      notificationStore.success('Регистрация прошла успешно! Пожалуйста, войдите.')
      router.push('/login')
    } else {
      const text = await response.text()
      let data = null

      try {
        data = JSON.parse(text)
      } catch (_error) {
        // ignore invalid or empty JSON
      }

      notificationStore.error(
        data?.message || text || `Не удалось зарегистрироваться (${response.status})`
      )
    }
  } catch (error) {
    notificationStore.error('Ошибка регистрации: ' + error.message)
  } finally {
    loading.value = false
  }
}
</script>

<template>
  <div class="register-container">
    <div class="register-box">
      <h1>Создайте аккаунт SkillSwap</h1>
      <form @submit.prevent="handleRegister">
        <div class="form-group">
          <label for="name">Имя</label>
          <input
            id="name"
            v-model="name"
            type="text"
            placeholder="Введите имя"
            minlength="2"
            maxlength="255"
            required
          />
        </div>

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
              minlength="8"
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
          <small class="field-hint">Минимум 8 символов</small>
        </div>

        <div class="form-group">
          <label for="passwordConfirm">Подтвердите пароль</label>
          <div class="password-field">
            <input
              id="passwordConfirm"
              v-model="passwordConfirm"
              :type="showPasswordConfirm ? 'text' : 'password'"
              placeholder="Подтвердите пароль"
              minlength="8"
              maxlength="255"
              required
            />
            <button
              type="button"
              class="password-toggle"
              :aria-label="showPasswordConfirm ? 'Скрыть пароль' : 'Показать пароль'"
              :aria-pressed="showPasswordConfirm"
              @click="showPasswordConfirm = !showPasswordConfirm"
            >
              <svg
                v-if="!showPasswordConfirm"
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

        <div class="form-group checkbox-group">
          <label>
            <input
              v-model="agreeToPolicy"
              type="checkbox"
            />
            <span class="checkbox-control" aria-hidden="true"></span>
            <span class="checkbox-label">
              <span>Я согласен с</span>
              <router-link to="/privacy-policy">политикой конфиденциальности</router-link>
            </span>
          </label>
        </div>

        <button type="submit" :disabled="loading">
          {{ loading ? 'Создание...' : 'Создать аккаунт' }}
        </button>
      </form>

      <p class="login-link">
        Уже есть аккаунт? <router-link to="/login">Войдите</router-link>
      </p>
    </div>
  </div>
</template>

<style scoped>
.register-container {
  display: flex;
  justify-content: center;
  align-items: center;
  min-height: calc(100vh - 80px);
  background: var(--bg);
}

.register-box {
  background: var(--surface);
  padding: 2rem;
  border-radius: 20px;
  box-shadow: var(--shadow);
  width: 100%;
  max-width: 420px;
  border: 1px solid rgba(148, 163, 184, 0.15);
}

.register-box h1 {
  text-align: center;
  margin-bottom: 1.75rem;
  color: var(--text);
  font-size: 1.5rem;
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

.form-group input:focus {
  outline: none;
  box-shadow: 0 0 0 3px rgba(226, 232, 240, 0.12);
  border-color: rgba(226, 232, 240, 0.35);
}

.password-field {
  position: relative;
}

.password-field input {
  padding-right: 3.25rem;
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

.field-hint {
  display: block;
  margin-top: 0.35rem;
  color: var(--text-muted);
  font-size: 0.85rem;
}

.form-group.checkbox-group label {
  display: inline-flex;
  align-items: center;
  margin-bottom: 0;
  gap: 0.75rem;
  cursor: pointer;
  user-select: none;
}

.form-group.checkbox-group input[type="checkbox"] {
  position: absolute;
  width: 1px;
  height: 1px;
  opacity: 0;
  pointer-events: none;
}

.checkbox-control {
  position: relative;
  display: inline-grid;
  place-items: center;
  width: 1.15rem;
  height: 1.15rem;
  flex: 0 0 1.15rem;
  border: 1px solid rgba(148, 163, 184, 0.55);
  border-radius: 5px;
  background: var(--surface-light);
  transition: background 0.2s ease, border-color 0.2s ease, box-shadow 0.2s ease;
}

.checkbox-control::after {
  content: "";
  width: 0.55rem;
  height: 0.32rem;
  border-left: 2px solid var(--bg);
  border-bottom: 2px solid var(--bg);
  opacity: 0;
  transform: translateY(-1px) rotate(-45deg);
  transition: opacity 0.2s ease;
}

.form-group.checkbox-group input[type="checkbox"]:checked + .checkbox-control {
  border-color: transparent;
  background: var(--accent);
}

.form-group.checkbox-group input[type="checkbox"]:checked + .checkbox-control::after {
  opacity: 1;
}

.form-group.checkbox-group input[type="checkbox"]:focus-visible + .checkbox-control {
  box-shadow: 0 0 0 3px rgba(226, 232, 240, 0.16);
}

.checkbox-label {
  display: inline-flex;
  align-items: baseline;
  gap: 0.25rem;
  margin: 0;
  font-size: 0.9rem;
  font-weight: 500;
  line-height: 1.35;
  white-space: nowrap;
}

.form-group.checkbox-group a {
  color: var(--accent);
  text-decoration: none;
}

.form-group.checkbox-group a:hover {
  text-decoration: underline;
}

.form-group.checkbox-group :deep(a) {
  color: var(--accent);
  text-decoration: none;
}

.form-group.checkbox-group :deep(a):hover {
  text-decoration: underline;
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

.login-link {
  text-align: center;
  margin-top: 1.25rem;
  color: var(--text-muted);
}

.login-link a {
  color: var(--accent);
  text-decoration: none;
  font-weight: 600;
}

.login-link a:hover {
  text-decoration: underline;
}
</style>
