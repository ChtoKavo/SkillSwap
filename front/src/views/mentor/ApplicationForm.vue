<script setup>
import { ref, onMounted, computed } from 'vue'
import { useRouter } from 'vue-router'
import { useAuthStore } from '../../stores/auth'
import { useNotificationStore } from '../../stores/notification'

const router = useRouter()
const authStore = useAuthStore()
const notificationStore = useNotificationStore()

const diplomaFile = ref(null)
const categories = ref([])
const customDirection = ref('')
const experience = ref('')
const loading = ref(false)
const existingApplication = ref(null)

const availableCategories = [
  'Математика',
  'Физика',
  'Химия',
  'Биология',
  'Английский язык',
  'История',
  'Программирование',
  'Дизайн',
  'Музыка',
  'Маркетинг',
  'Фотография',
  'Иностранные языки',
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

const handleFileChange = (event) => {
  const file = event.target.files[0]
  if (file) {
    diplomaFile.value = file
  }
}

const loadApplication = async () => {
  try {
    const response = await fetch('/api/mentor/applications', {
      headers: {
        Authorization: `Bearer ${authStore.token}`,
      },
    })

    if (response.ok) {
      const data = await response.json()
      existingApplication.value = data[0] || null
    }
  } catch {
    notificationStore.error('Не удалось загрузить статус заявки ментора')
  }
}

onMounted(loadApplication)

const toggleCategory = (category) => {
  const index = categories.value.indexOf(category)
  if (index > -1) {
    categories.value.splice(index, 1)
  } else {
    categories.value.push(category)
  }
}

const addCustomDirection = () => {
  const direction = customDirection.value.replace(/\s+/g, ' ').trim()

  if (!direction) return

  const alreadyAdded = categories.value.some(
    (category) => category.toLowerCase() === direction.toLowerCase()
  )

  if (!alreadyAdded) {
    categories.value.push(direction)
  }

  customDirection.value = ''
}

const removeDirection = (direction) => {
  categories.value = categories.value.filter((category) => category !== direction)
}

const getApiErrorMessage = async (response) => {
  const err = await response.json().catch(() => null)
  if (!err) return 'Не удалось отправить заявку'
  if (err.message) return err.message
  if (err.errors) return Object.values(err.errors).flat().join(' ')
  return JSON.stringify(err)
}

const handleSubmit = async () => {
  if (!canSubmit.value) {
    notificationStore.error('У вас уже есть активная заявка. Дождитесь решения администратора.')
    return
  }

  if (!diplomaFile.value) {
    notificationStore.error('Загрузите фото диплома или сертификата')
    return
  }

  if (categories.value.length === 0) {
    notificationStore.error('Выберите или добавьте хотя бы одно направление')
    return
  }

  if (!experience.value.trim()) {
    notificationStore.error('Опишите ваш опыт преподавания')
    return
  }

  loading.value = true
  try {
    const formData = new FormData()
    formData.append('diploma_photo', diplomaFile.value)
    categories.value
      .map((category) => category.replace(/\s+/g, ' ').trim())
      .filter(Boolean)
      .forEach((category) => {
        formData.append('categories[]', category)
      })
    formData.append('experience_description', experience.value)

    const response = await fetch('/api/mentor/apply', {
      method: 'POST',
      headers: {
        Accept: 'application/json',
        Authorization: `Bearer ${authStore.token}`,
      },
      body: formData,
    })

    if (response.ok) {
      notificationStore.success('Заявка наставника отправлена')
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
        <h1>Стать наставником</h1>
        <p class="application-lead">
          Заполните форму, чтобы преподавать на SkillSwap. После проверки заявки вы получите доступ
          к функциям наставника.
        </p>
      </header>

      <div v-if="existingApplication" class="application-note" :class="`application-note--${existingApplication.status}`">
        <p><strong>Статус заявки:</strong> {{ statusLabel(existingApplication.status) }}</p>
        <p v-if="existingApplication.status !== 'rejected'">
          Новую заявку можно отправить только после решения по текущей.
        </p>
        <p v-else>Заявка отклонена — вы можете отправить новую.</p>
      </div>

      <form @submit.prevent="handleSubmit" class="application-form">
        <div class="form-group">
          <label for="diploma">Диплом или сертификат</label>
          <p class="form-hint">Загрузите фото документа, подтверждающего квалификацию (JPG, PNG).</p>
          <input
            id="diploma"
            type="file"
            accept="image/*"
            class="file-input"
            @change="handleFileChange"
            :disabled="!canSubmit"
            required
          />
          <label
            for="diploma"
            class="file-upload"
            :class="{ 'file-upload--disabled': !canSubmit, 'file-upload--selected': diplomaFile }"
          >
            <span class="file-upload__icon" aria-hidden="true">↥</span>
            <span class="file-upload__content">
              <span class="file-upload__title">
                {{ diplomaFile ? 'Файл выбран' : 'Выбрать файл' }}
              </span>
              <span class="file-upload__name">
                {{ diplomaFile?.name || 'JPG, PNG или WEBP до 2 МБ' }}
              </span>
            </span>
          </label>
        </div>

        <div class="form-group">
          <label>Направления обучения</label>
          <p class="form-hint">Выберите готовые направления или добавьте свои. Этот список проверит модератор вместе с заявкой.</p>
          <div class="chip-grid">
            <label
              v-for="cat in availableCategories"
              :key="cat"
              class="chip"
              :class="{ 'chip--active': categories.includes(cat) }"
            >
              <input
                type="checkbox"
                class="chip-input"
                :value="cat"
                :checked="categories.includes(cat)"
                :disabled="!canSubmit"
                @change="toggleCategory(cat)"
              />
              {{ cat }}
            </label>
          </div>

          <div class="custom-direction-row">
            <input
              v-model="customDirection"
              type="text"
              class="custom-direction-input"
              placeholder="Например: UX-исследования, Python, таргет"
              :disabled="!canSubmit"
              @keydown.enter.prevent="addCustomDirection"
            />
            <button
              type="button"
              class="btn-add-direction"
              :disabled="!canSubmit || !customDirection.trim()"
              @click="addCustomDirection"
            >
              Добавить
            </button>
          </div>

          <div v-if="categories.length" class="selected-directions">
            <span
              v-for="direction in categories"
              :key="direction"
              class="selected-direction"
            >
              {{ direction }}
              <button
                type="button"
                :disabled="!canSubmit"
                :aria-label="`Удалить направление ${direction}`"
                @click="removeDirection(direction)"
              >
                ×
              </button>
            </span>
          </div>
        </div>

        <div class="form-group">
          <label for="experience">Опыт и квалификация</label>
          <textarea
            id="experience"
            v-model="experience"
            placeholder="Расскажите о стаже преподавания, достижениях учеников и подходе к обучению 50 словами или больше"
            rows="8"
            :disabled="!canSubmit"
            required
          />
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

.form-group textarea {
  width: 100%;
  padding: 0.9rem 1rem;
  border: 1px solid var(--border);
  border-radius: 14px;
  background: var(--surface-light);
  color: var(--text);
  font-size: 1rem;
  font-family: inherit;
}

.form-group textarea {
  resize: vertical;
  min-height: 140px;
}

.form-group textarea:focus,
.file-upload:focus-within {
  outline: none;
  border-color: color-mix(in srgb, var(--accent) 50%, var(--border));
  box-shadow: 0 0 0 3px color-mix(in srgb, var(--accent) 12%, transparent);
}

.form-group textarea:disabled,
.file-upload--disabled {
  opacity: 0.6;
  cursor: not-allowed;
}

.file-input {
  position: absolute;
  width: 1px;
  height: 1px;
  opacity: 0;
  pointer-events: none;
}

.file-upload {
  display: flex;
  align-items: center;
  gap: 0.9rem;
  width: 100%;
  min-height: 4.25rem;
  padding: 0.85rem 1rem;
  border: 1px dashed color-mix(in srgb, var(--accent) 40%, var(--border));
  border-radius: 16px;
  background:
    linear-gradient(135deg, color-mix(in srgb, var(--accent) 12%, transparent), transparent),
    var(--surface-light);
  color: var(--text);
  cursor: pointer;
  transition: border-color 0.2s ease, background 0.2s ease, transform 0.2s ease;
}

.file-upload:hover {
  transform: translateY(-1px);
  border-color: color-mix(in srgb, var(--accent) 70%, var(--border));
  background:
    linear-gradient(135deg, color-mix(in srgb, var(--accent) 18%, transparent), transparent),
    var(--surface-light);
}

.file-upload--disabled:hover {
  transform: none;
}

.file-upload--selected {
  border-style: solid;
}

.file-upload__icon {
  display: grid;
  place-items: center;
  width: 2.35rem;
  height: 2.35rem;
  flex: 0 0 2.35rem;
  border-radius: 12px;
  background: color-mix(in srgb, var(--accent) 18%, var(--surface));
  color: var(--accent);
  font-size: 1.25rem;
  font-weight: 800;
}

.file-upload__content {
  display: grid;
  gap: 0.2rem;
  min-width: 0;
}

.file-upload__title {
  font-weight: 700;
  color: var(--text);
}

.file-upload__name {
  color: var(--text-muted);
  font-size: 0.88rem;
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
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

.custom-direction-row {
  display: grid;
  grid-template-columns: minmax(0, 1fr) auto;
  gap: 0.6rem;
  margin-top: 0.9rem;
}

.custom-direction-input {
  width: 100%;
  padding: 0.85rem 1rem;
  border: 1px solid var(--border);
  border-radius: 14px;
  background: var(--surface-light);
  color: var(--text);
  font: inherit;
}

.custom-direction-input:focus {
  outline: none;
  border-color: color-mix(in srgb, var(--accent) 50%, var(--border));
  box-shadow: 0 0 0 3px color-mix(in srgb, var(--accent) 12%, transparent);
}

.custom-direction-input:disabled {
  opacity: 0.6;
}

.btn-add-direction {
  padding: 0 1rem;
  border: 1px solid var(--border);
  border-radius: 14px;
  background: var(--accent);
  color: var(--bg);
  font-weight: 700;
  cursor: pointer;
}

.btn-add-direction:disabled {
  opacity: 0.55;
  cursor: not-allowed;
}

.selected-directions {
  display: flex;
  flex-wrap: wrap;
  gap: 0.5rem;
  margin-top: 0.85rem;
}

.selected-direction {
  display: inline-flex;
  align-items: center;
  gap: 0.4rem;
  max-width: 100%;
  padding: 0.45rem 0.45rem 0.45rem 0.75rem;
  border-radius: 999px;
  background: color-mix(in srgb, var(--accent) 18%, var(--surface-light));
  color: var(--text);
  font-size: 0.88rem;
  font-weight: 600;
}

.selected-direction button {
  width: 22px;
  height: 22px;
  border: 0;
  border-radius: 50%;
  background: color-mix(in srgb, var(--text) 12%, transparent);
  color: var(--text);
  cursor: pointer;
  line-height: 1;
}

.selected-direction button:disabled {
  cursor: not-allowed;
  opacity: 0.5;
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

@media (max-width: 560px) {
  .custom-direction-row {
    grid-template-columns: 1fr;
  }

  .btn-add-direction {
    min-height: 46px;
  }
}
</style>
