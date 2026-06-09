<script setup>
import { ref, onMounted, computed } from 'vue'
import { useRouter } from 'vue-router'
import { useAuthStore } from '../../stores/auth'
import { useNotificationStore } from '../../stores/notification'

const router = useRouter()
const authStore = useAuthStore()
const notificationStore = useNotificationStore()

const portfolioLink = ref('')
const skills = ref([])
const loading = ref(false)
const existingApplication = ref(null)

const availableSkills = [
  'Веб-разработка',
  'Мобильная разработка',
  'UI/UX дизайн',
  'Backend-разработка',
  'Frontend-разработка',
  'DevOps',
  'Анализ данных',
  'Машинное обучение',
  'Копирайтинг',
  'Видеомонтаж',
  'SMM',
  'Тестирование ПО',
]

const statusLabels = {
  pending: 'На рассмотрении',
  approved: 'Одобрена',
  rejected: 'Отклонена',
}

const canSubmit = computed(
  () => !existingApplication.value || existingApplication.value.status === 'rejected'
)

const statusLabel = (status) => statusLabels[status] || status

const toggleSkill = (skill) => {
  const index = skills.value.indexOf(skill)
  if (index > -1) {
    skills.value.splice(index, 1)
  } else {
    skills.value.push(skill)
  }
}

const getApiErrorMessage = async (response) => {
  const err = await response.json().catch(() => null)
  if (!err) return 'Не удалось отправить заявку'
  if (err.message) return err.message
  if (err.errors) return Object.values(err.errors).flat().join(' ')
  return JSON.stringify(err)
}

const loadApplication = async () => {
  try {
    const response = await fetch('/api/freelancer/applications', {
      headers: {
        Authorization: `Bearer ${authStore.token}`,
      },
    })

    if (response.ok) {
      const data = await response.json()
      existingApplication.value = data[0] || null
    }
  } catch {
    notificationStore.error('Не удалось загрузить статус заявки фрилансера')
  }
}

onMounted(loadApplication)

const handleSubmit = async () => {
  if (!canSubmit.value) {
    notificationStore.error('У вас уже есть активная заявка. Дождитесь решения администратора.')
    return
  }

  if (!portfolioLink.value.trim()) {
    notificationStore.error('Укажите ссылку на портфолио')
    return
  }

  try {
    const portfolioUrl = new URL(portfolioLink.value.trim())
    if (!['http:', 'https:'].includes(portfolioUrl.protocol)) {
      throw new Error('Invalid protocol')
    }
  } catch {
    notificationStore.error('Введите корректную ссылку на портфолио')
    return
  }

  if (skills.value.length === 0) {
    notificationStore.error('Выберите хотя бы один навык')
    return
  }

  loading.value = true
  try {
    const response = await fetch('/api/freelancer/apply', {
      method: 'POST',
      headers: {
        Accept: 'application/json',
        'Content-Type': 'application/json',
        Authorization: `Bearer ${authStore.token}`,
      },
      body: JSON.stringify({
        portfolio_link: portfolioLink.value,
        skills: skills.value,
      }),
    })

    if (response.ok) {
      notificationStore.success('Заявка фрилансера отправлена')
      router.push('/profile')
    } else {
      notificationStore.error(await getApiErrorMessage(response))
    }
  } catch (error) {
    notificationStore.error('Ошибка: ' + error.message)
  } finally {
    loading.value = false
  }
}
</script>

<template>
  <div class="application-page">
    <div class="application-card">
      <header class="application-header">
        <h1>Стать фрилансером</h1>
        <p class="application-lead">
          Подайте заявку, чтобы откликаться на заказы и выполнять проекты на SkillSwap.
          Укажите портфолио и навыки — администратор проверит заявку.
        </p>
      </header>

      <div
        v-if="existingApplication"
        class="application-note"
        :class="`application-note--${existingApplication.status}`"
      >
        <p><strong>Статус заявки:</strong> {{ statusLabel(existingApplication.status) }}</p>
        <p v-if="existingApplication.status !== 'rejected'">
          Новую заявку можно отправить только после решения по текущей.
        </p>
        <p v-else>Заявка отклонена — вы можете отправить новую.</p>
      </div>

      <form @submit.prevent="handleSubmit" class="application-form">
        <div class="form-group">
          <label for="portfolio">Ссылка на портфолио</label>
          <p class="form-hint">Behance, GitHub, личный сайт или другая площадка с вашими работами.</p>
          <input
            id="portfolio"
            v-model="portfolioLink"
            type="url"
            placeholder="https://example.com/portfolio"
            :disabled="!canSubmit"
            required
          />
        </div>

        <div class="form-group">
          <label>Ваши навыки</label>
          <p class="form-hint">Отметьте направления, в которых вы готовы выполнять заказы.</p>
          <div class="chip-grid">
            <label
              v-for="skill in availableSkills"
              :key="skill"
              class="chip"
              :class="{ 'chip--active': skills.includes(skill) }"
            >
              <input
                type="checkbox"
                class="chip-input"
                :value="skill"
                :checked="skills.includes(skill)"
                :disabled="!canSubmit"
                @change="toggleSkill(skill)"
              />
              {{ skill }}
            </label>
          </div>
        </div>

        <button type="submit" :disabled="loading || !canSubmit" class="btn-submit">
          {{ loading ? 'Отправка...' : 'Отправить заявку' }}
        </button>
      </form>
    </div>
  </div>
</template>

<style scoped>
.application-page {
  display: flex;
  justify-content: center;
  padding: 0.5rem 0 2rem;
}

.application-card {
  width: 100%;
  max-width: 640px;
  background: var(--surface);
  border: 1px solid var(--border);
  border-radius: 20px;
  padding: 2rem;
  box-shadow: var(--shadow);
}

.application-header {
  margin-bottom: 1.5rem;
}

.application-header h1 {
  margin: 0 0 0.5rem;
  color: var(--text);
  font-size: clamp(1.35rem, 3vw, 1.75rem);
}

.application-lead {
  margin: 0;
  color: var(--text-muted);
  line-height: 1.55;
  font-size: 0.95rem;
}

.application-note {
  background: var(--surface-light);
  border: 1px solid var(--border);
  padding: 1rem 1.15rem;
  border-radius: 14px;
  margin-bottom: 1.5rem;
  color: var(--text);
  font-size: 0.92rem;
  line-height: 1.5;
}

.application-note p {
  margin: 0 0 0.35rem;
}

.application-note p:last-child {
  margin-bottom: 0;
}

.application-note--pending {
  border-color: color-mix(in srgb, #f59e0b 40%, var(--border));
}

.application-note--approved {
  border-color: color-mix(in srgb, #22c55e 40%, var(--border));
}

.application-note--rejected {
  border-color: color-mix(in srgb, #ef4444 40%, var(--border));
}

.application-form {
  display: flex;
  flex-direction: column;
  gap: 0.25rem;
}

.form-group {
  margin-bottom: 1.25rem;
}

.form-group label {
  display: block;
  margin-bottom: 0.35rem;
  color: var(--text);
  font-weight: 600;
}

.form-hint {
  margin: 0 0 0.65rem;
  font-size: 0.85rem;
  color: var(--text-muted);
  line-height: 1.45;
}

.form-group input[type='url'] {
  width: 100%;
  padding: 0.9rem 1rem;
  border: 1px solid var(--border);
  border-radius: 14px;
  background: var(--surface-light);
  color: var(--text);
  font-size: 1rem;
}

.form-group input[type='url']:focus {
  outline: none;
  border-color: color-mix(in srgb, var(--accent) 50%, var(--border));
  box-shadow: 0 0 0 3px color-mix(in srgb, var(--accent) 12%, transparent);
}

.form-group input[type='url']:disabled {
  opacity: 0.6;
  cursor: not-allowed;
}

.chip-grid {
  display: flex;
  flex-wrap: wrap;
  gap: 0.5rem;
}

.chip {
  display: inline-flex;
  align-items: center;
  padding: 0.45rem 0.85rem;
  border-radius: 999px;
  border: 1px solid var(--border);
  background: var(--surface-light);
  color: var(--text-muted);
  font-size: 0.88rem;
  cursor: pointer;
  transition: background 0.2s, color 0.2s, border-color 0.2s;
  user-select: none;
}

.chip--active {
  background: color-mix(in srgb, var(--accent) 18%, var(--surface-light));
  border-color: color-mix(in srgb, var(--accent) 45%, var(--border));
  color: var(--text);
}

.chip-input {
  position: absolute;
  opacity: 0;
  pointer-events: none;
}

.btn-submit {
  width: 100%;
  padding: 0.95rem;
  background: var(--accent);
  color: var(--bg);
  border: none;
  border-radius: 14px;
  font-size: 1rem;
  font-weight: 700;
  cursor: pointer;
  transition: transform 0.2s, opacity 0.2s;
  margin-top: 0.5rem;
}

.btn-submit:hover:not(:disabled) {
  transform: translateY(-2px);
}

.btn-submit:disabled {
  opacity: 0.65;
  cursor: not-allowed;
}
</style>
