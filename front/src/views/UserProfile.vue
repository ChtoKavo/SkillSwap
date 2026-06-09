<template>
  <div class="user-profile-page">
    <div v-if="loading" class="loading-container">
      <p>Загрузка профиля...</p>
    </div>

    <div v-else-if="error" class="error-container">
      <p>{{ error }}</p>
      <button type="button" class="btn-back" @click="goBack">Вернуться</button>
    </div>

    <div v-else class="profile-container">
      <div class="profile-header">
        <div class="profile-cover">
          <img 
            v-if="user?.avatar_url" 
            :src="user.avatar_url" 
            :alt="user.name"
            class="profile-avatar"
          />
          <div v-else class="profile-avatar avatar-placeholder">
            {{ user?.name?.charAt(0).toUpperCase() || 'U' }}
          </div>
        </div>

        <div class="profile-info">
          <h1 class="profile-name">{{ user?.name }}</h1>
          
          <div v-if="user?.about" class="profile-about">
            {{ user.about }}
          </div>

          <div class="profile-stats">
            <div class="stat">
              <span class="stat-value">{{ user?.review_count || 0 }}</span>
              <span class="stat-label">Отзывов</span>
            </div>
            <div class="stat">
              <span class="stat-value">{{ user?.avg_rating || 0 }}</span>
              <span class="stat-label">Рейтинг</span>
            </div>
            <div class="stat">
              <span class="stat-label">Участник с</span>
              <span class="stat-value">{{ formatDate(user?.created_at) }}</span>
            </div>
          </div>

          <div class="rating-display" v-if="user?.review_count > 0">
            <RatingStars :model-value="user.avg_rating" :interactive="false" :show-label="false" />
            <span class="rating-text">{{ user.avg_rating }}/5 ({{ user.review_count }} отзывов)</span>
          </div>
        </div>

        <div class="profile-actions">
          <button type="button" class="btn btn-secondary" @click="goBack">
            Вернуться
          </button>
          <button
            v-if="canInteractWithProfile"
            type="button"
            class="btn btn-danger"
            @click="openComplaintModal"
          >
            Пожаловаться
          </button>
        </div>
      </div>

      <div class="reviews-section">
        <div class="section-header">
          <h2>Отзывы пользователей</h2>
          <button 
            v-if="!showReviewForm && canInteractWithProfile"
            @click="showReviewForm = true"
            class="btn btn-primary"
          >
            Оставить отзыв
          </button>
        </div>

        <ReviewForm 
          v-if="showReviewForm && canInteractWithProfile"
          :user-id="userId"
          @submitted="onReviewSubmitted"
          @cancel="showReviewForm = false"
        />

        <ReviewsList :user-id="userId" :key="reviewsRefreshKey" />
      </div>
    </div>

    <div v-if="showComplaintModal" class="modal-overlay" @click.self="closeComplaintModal">
      <div class="modal-window">
        <div class="modal-header">
          <h3>Жалоба на пользователя</h3>
          <button type="button" class="modal-close" @click="closeComplaintModal">×</button>
        </div>
        <p class="modal-description">
          Опишите проблему. Жалоба попадёт модераторам на рассмотрение.
        </p>
        <label class="modal-field">
          Тип жалобы
          <select v-model="complaintForm.type">
            <option value="inappropriate_behavior">Неподобающее поведение</option>
            <option value="fraud">Мошенничество</option>
            <option value="harassment">Оскорбления или преследование</option>
            <option value="spam">Спам</option>
            <option value="other">Другое</option>
          </select>
        </label>
        <label class="modal-field">
          Описание
          <textarea
            v-model="complaintForm.description"
            rows="5"
            maxlength="2000"
            placeholder="Расскажите, что произошло..."
          ></textarea>
        </label>
        <div v-if="complaintError" class="error-message">{{ complaintError }}</div>
        <div class="modal-actions">
          <button type="button" class="btn btn-secondary" :disabled="complaintLoading" @click="closeComplaintModal">
            Отмена
          </button>
          <button type="button" class="btn btn-danger" :disabled="complaintLoading" @click="submitComplaint">
            {{ complaintLoading ? 'Отправка...' : 'Отправить жалобу' }}
          </button>
        </div>
      </div>
    </div>
  </div>
</template>

<script setup>
import { ref, computed, onMounted } from 'vue'
import { useRouter, useRoute } from 'vue-router'
import { useAuthStore } from '../stores/auth'
import { useNotificationStore } from '../stores/notification'
import RatingStars from '../components/RatingStars.vue'
import ReviewForm from '../components/ReviewForm.vue'
import ReviewsList from '../components/ReviewsList.vue'

const route = useRoute()
const router = useRouter()
const authStore = useAuthStore()
const notificationStore = useNotificationStore()

const userId = computed(() => parseInt(route.params.userId))
const user = ref(null)
const loading = ref(true)
const error = ref('')
const showReviewForm = ref(false)
const reviewsRefreshKey = ref(0)
const showComplaintModal = ref(false)
const complaintLoading = ref(false)
const complaintError = ref('')
const complaintForm = ref({
  type: 'inappropriate_behavior',
  description: '',
})

const isAuthenticated = computed(() => !!authStore.token)
const isOwnProfile = computed(() => authStore.user?.id === userId.value)
const canInteractWithProfile = computed(() => isAuthenticated.value && !isOwnProfile.value && !!user.value?.can_interact)

const goBack = () => {
  if (router.options.history.state.back) {
    router.back()
    return
  }

  router.push('/mentors')
}

const formatDate = (dateString) => {
  if (!dateString) return ''
  const date = new Date(dateString)
  return date.toLocaleDateString('ru-RU', { year: 'numeric', month: 'long', day: 'numeric' })
}

const loadUserProfile = async () => {
  loading.value = true
  error.value = ''

  try {
    const response = await fetch(`/api/users/${userId.value}`, {
      headers: {
        Authorization: `Bearer ${localStorage.getItem('token')}`,
      },
    })

    const data = await response.json()

    if (data.success) {
      user.value = data.data
    } else {
      error.value = data.message || 'Не удалось загрузить профиль'
    }
  } catch (err) {
    console.error('Error loading user profile:', err)
    error.value = 'Ошибка при загрузке профиля'
  } finally {
    loading.value = false
  }
}

const onReviewSubmitted = () => {
  showReviewForm.value = false
  // Refresh reviews list
  reviewsRefreshKey.value++
}

const openComplaintModal = () => {
  complaintError.value = ''
  showComplaintModal.value = true
}

const closeComplaintModal = () => {
  if (complaintLoading.value) return
  showComplaintModal.value = false
  complaintError.value = ''
  complaintForm.value = {
    type: 'inappropriate_behavior',
    description: '',
  }
}

const submitComplaint = async () => {
  if (complaintForm.value.description.trim().length < 10) {
    complaintError.value = 'Опишите причину жалобы минимум в 10 символов'
    return
  }

  complaintLoading.value = true
  complaintError.value = ''

  try {
    const response = await fetch('/api/complaints', {
      method: 'POST',
      headers: {
        Accept: 'application/json',
        'Content-Type': 'application/json',
        Authorization: `Bearer ${authStore.token}`,
      },
      body: JSON.stringify({
        accused_id: userId.value,
        type: complaintForm.value.type,
        description: complaintForm.value.description.trim(),
      }),
    })

    const data = await response.json().catch(() => ({}))

    if (!response.ok) {
      complaintError.value = data.message || 'Не удалось отправить жалобу'
      return
    }

    notificationStore.success(data.message || 'Жалоба отправлена')
    showComplaintModal.value = false
    complaintForm.value = {
      type: 'inappropriate_behavior',
      description: '',
    }
  } catch (err) {
    console.error('Error submitting complaint:', err)
    complaintError.value = 'Ошибка при отправке жалобы'
  } finally {
    complaintLoading.value = false
  }
}

onMounted(() => {
  if (!isAuthenticated.value) {
    router.push('/login')
    return
  }

  loadUserProfile()
})
</script>

<style scoped>
.user-profile-page {
  min-height: 100vh;
  background-color: var(--bg);
  padding: 2rem 0;
}

.loading-container,
.error-container {
  max-width: 1200px;
  margin: 0 auto;
  padding: 2rem;
  text-align: center;
  color: var(--text-muted);
}

.error-container {
  background: var(--surface);
  border-radius: 0.5rem;
  border: 1px solid var(--border);
}

.btn-back {
  display: inline-block;
  margin-top: 1rem;
  padding: 0.75rem 1.5rem;
  border: 1px solid var(--border);
  background-color: var(--surface-light);
  color: var(--text);
  border-radius: 0.375rem;
  cursor: pointer;
  text-decoration: none;
  font-weight: 500;
  transition: background-color 0.2s;
}

.btn-back:hover {
  background-color: var(--border);
}

.profile-container {
  max-width: 1000px;
  margin: 0 auto;
  background: var(--surface);
  border: 1px solid var(--border);
  border-radius: 24px;
  overflow: hidden;
  box-shadow: var(--shadow);
}

.profile-header {
  padding: 2rem;
  background: var(--surface);
  color: var(--text);
  position: relative;
  border-bottom: 1px solid var(--border);
}

.profile-cover {
  display: flex;
  justify-content: center;
  margin-bottom: 1rem;
}

.profile-avatar {
  width: 150px;
  height: 150px;
  border-radius: 50%;
  object-fit: cover;
  border: 5px solid var(--accent);
  background-color: var(--surface);
}

.avatar-placeholder {
  display: flex;
  align-items: center;
  justify-content: center;
  font-size: 3rem;
  font-weight: bold;
  color: white;
  background-color: var(--accent);
}

.profile-name {
  font-size: 1.75rem;
  font-weight: 700;
  margin: 0 0 0.5rem 0;
  text-align: center;
  color: var(--text);
}

.profile-about {
  text-align: center;
  margin: 1rem 0;
  line-height: 1.6;
  max-width: 600px;
  margin-left: auto;
  margin-right: auto;
  color: var(--text-muted);
}

.profile-stats {
  display: flex;
  justify-content: center;
  gap: 2rem;
  margin: 1.5rem 0;
  flex-wrap: wrap;
}

.stat {
  text-align: center;
  min-width: 120px;
  padding: 1rem;
  border: 1px solid var(--border);
  border-radius: 18px;
  background: var(--surface-light);
}

.stat-value {
  display: block;
  font-size: 1.5rem;
  font-weight: 700;
  color: var(--text);
}

.stat-label {
  display: block;
  font-size: 0.875rem;
  color: var(--text-muted);
}

.rating-display {
  display: flex;
  align-items: center;
  justify-content: center;
  gap: 0.75rem;
  margin-top: 1rem;
}

.rating-text {
  color: var(--text-muted);
  font-weight: 500;
}

.profile-actions {
  position: absolute;
  top: 1rem;
  left: 1rem;
  right: 1rem;
  display: flex;
  justify-content: space-between;
  gap: 1rem;
  pointer-events: none;
}

.profile-actions .btn {
  pointer-events: auto;
}

.reviews-section {
  padding: 2rem;
  background-color: var(--surface-light);
}

.section-header {
  display: flex;
  justify-content: space-between;
  align-items: center;
  margin-bottom: 1.5rem;
}

.section-header h2 {
  margin: 0;
  font-size: 1.5rem;
  color: var(--text);
}

.btn {
  padding: 0.75rem 1.5rem;
  border: 1px solid var(--border);
  border-radius: 999px;
  font-weight: 500;
  cursor: pointer;
  transition: all 0.2s;
  text-decoration: none;
  display: inline-flex;
  align-items: center;
  justify-content: center;
}

.btn-primary {
  background-color: var(--accent);
  color: var(--bg);
  border-color: transparent;
}

.btn-secondary {
  background-color: var(--surface);
  color: var(--text);
}

.btn-danger {
  background-color: #ef4444;
  color: white;
  border-color: transparent;
}

.btn:hover {
  opacity: 0.85;
}

.btn:disabled {
  cursor: not-allowed;
  opacity: 0.65;
}

.modal-overlay {
  position: fixed;
  inset: 0;
  z-index: 1000;
  display: flex;
  align-items: center;
  justify-content: center;
  padding: 1rem;
  background: rgba(0, 0, 0, 0.6);
}

.modal-window {
  width: min(520px, 100%);
  background: var(--surface);
  color: var(--text);
  border: 1px solid var(--border);
  border-radius: 24px;
  box-shadow: var(--shadow);
  padding: 1.5rem;
}

.modal-header {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 1rem;
  margin-bottom: 0.75rem;
}

.modal-header h3 {
  margin: 0;
}

.modal-close {
  border: none;
  background: transparent;
  color: var(--text);
  font-size: 1.6rem;
  line-height: 1;
  cursor: pointer;
}

.modal-description {
  color: var(--text-muted);
  line-height: 1.5;
  margin: 0 0 1rem;
}

.modal-field {
  display: grid;
  gap: 0.5rem;
  margin-bottom: 1rem;
  color: var(--text);
  font-weight: 600;
}

.modal-field select,
.modal-field textarea {
  width: 100%;
  border: 1px solid var(--border);
  border-radius: 16px;
  background: var(--surface-light);
  color: var(--text);
  padding: 0.9rem 1rem;
  font: inherit;
}

.modal-field textarea {
  resize: vertical;
  min-height: 130px;
}

.modal-actions {
  display: flex;
  justify-content: flex-end;
  gap: 0.75rem;
  flex-wrap: wrap;
  margin-top: 1rem;
}

@media (max-width: 640px) {
  .profile-header {
    padding: 1.5rem 1rem;
  }

  .profile-name {
    font-size: 1.5rem;
  }

  .profile-stats {
    gap: 1rem;
  }

  .section-header {
    flex-direction: column;
    align-items: flex-start;
    gap: 1rem;
  }

  .btn-back {
    position: static;
    width: 100%;
    text-align: center;
    margin-top: 1rem;
  }

  .reviews-section {
    padding: 1.5rem 1rem;
  }
}

/* Адаптив для планшетов */
@media (max-width: 1024px) {
  .user-profile-page {
    padding: 1.5rem 1rem;
  }

  .profile-container {
    border-radius: 20px;
  }

  .profile-header {
    padding: 1.75rem;
  }

  .profile-avatar {
    width: 140px;
    height: 140px;
    border-width: 4px;
  }

  .profile-name {
    font-size: 1.6rem;
  }

  .profile-stats {
    gap: 1.5rem;
  }

  .stat {
    padding: 0.9rem;
    min-width: 110px;
  }

  .reviews-section {
    padding: 1.75rem;
  }

  .section-header h2 {
    font-size: 1.35rem;
  }

  .modal-window {
    max-width: 480px;
  }
}

/* Адаптив для мобильных устройств */
@media (max-width: 768px) {
  .user-profile-page {
    padding: 1rem 0;
  }

  .profile-container {
    margin: 0 0.5rem;
    border-radius: 18px;
  }

  .profile-header {
    padding: 1.5rem 1rem;
    border-radius: 0;
  }

  .profile-cover {
    margin-bottom: 1rem;
  }

  .profile-avatar {
    width: 130px;
    height: 130px;
    border-width: 3px;
  }

  .avatar-placeholder {
    font-size: 2.5rem;
  }

  .profile-name {
    font-size: 1.4rem;
    margin-bottom: 0.4rem;
  }

  .profile-about {
    font-size: 0.95rem;
    margin: 0.8rem auto;
  }

  .profile-stats {
    gap: 1rem;
    margin: 1.25rem 0;
    justify-content: center;
  }

  .stat {
    padding: 0.8rem;
    min-width: 100px;
    border-radius: 14px;
  }

  .stat-value {
    font-size: 1.3rem;
  }

  .stat-label {
    font-size: 0.8rem;
  }

  .rating-display {
    gap: 0.6rem;
    margin-top: 0.8rem;
  }

  .rating-text {
    font-size: 0.9rem;
  }

  .profile-actions {
    position: static;
    display: flex;
    flex-direction: column;
    gap: 0.75rem;
    margin-top: 1rem;
    pointer-events: auto;
  }

  .profile-actions .btn {
    pointer-events: auto;
    width: 100%;
  }

  .reviews-section {
    padding: 1.5rem 1rem;
    background-color: var(--surface-light);
  }

  .section-header {
    flex-direction: column;
    align-items: flex-start;
    gap: 1rem;
    margin-bottom: 1.25rem;
  }

  .section-header h2 {
    font-size: 1.2rem;
    width: 100%;
  }

  .section-header .btn {
    width: 100%;
  }

  .btn {
    padding: 0.7rem 1.2rem;
    font-size: 0.9rem;
  }

  .btn-back {
    padding: 0.7rem 1.2rem;
    font-size: 0.9rem;
    margin-top: 0.75rem;
  }

  .modal-overlay {
    padding: 1rem;
  }

  .modal-window {
    max-width: 90%;
    padding: 1.4rem 1.2rem;
  }

  .modal-header {
    gap: 0.75rem;
    margin-bottom: 0.6rem;
  }

  .modal-header h3 {
    font-size: 1.1rem;
  }

  .modal-close {
    font-size: 1.5rem;
  }

  .modal-description {
    font-size: 0.95rem;
    margin-bottom: 0.9rem;
  }

  .modal-field {
    margin-bottom: 0.9rem;
    font-size: 0.9rem;
  }

  .modal-field select,
  .modal-field textarea {
    padding: 0.8rem 0.9rem;
    font-size: 0.95rem;
    border-radius: 14px;
  }

  .modal-field textarea {
    min-height: 120px;
  }

  .modal-actions {
    gap: 0.6rem;
    margin-top: 0.9rem;
  }

  .error-message {
    color: #ef4444;
    font-size: 0.9rem;
    margin: 0.75rem 0;
  }
}

/* Адаптив для маленьких экранов */
@media (max-width: 480px) {
  .user-profile-page {
    padding: 0.75rem 0;
  }

  .loading-container,
  .error-container {
    padding: 1rem 0.75rem;
  }

  .profile-container {
    margin: 0 0.4rem;
    border-radius: 16px;
  }

  .profile-header {
    padding: 1.25rem 0.75rem;
  }

  .profile-cover {
    margin-bottom: 0.8rem;
  }

  .profile-avatar {
    width: 110px;
    height: 110px;
    border-width: 2px;
  }

  .avatar-placeholder {
    font-size: 2rem;
  }

  .profile-name {
    font-size: 1.25rem;
    margin-bottom: 0.3rem;
  }

  .profile-about {
    font-size: 0.9rem;
    margin: 0.6rem auto;
    line-height: 1.4;
  }

  .profile-stats {
    gap: 0.75rem;
    margin: 1rem 0;
  }

  .stat {
    padding: 0.7rem;
    min-width: 90px;
    border-radius: 12px;
    border-width: 1px;
  }

  .stat-value {
    font-size: 1.1rem;
  }

  .stat-label {
    font-size: 0.75rem;
  }

  .rating-display {
    gap: 0.5rem;
    margin-top: 0.6rem;
  }

  .rating-text {
    font-size: 0.85rem;
  }

  .profile-actions {
    flex-direction: column;
    gap: 0.6rem;
    margin-top: 0.9rem;
  }

  .profile-actions .btn {
    width: 100%;
    padding: 0.65rem 1rem;
    font-size: 0.85rem;
  }

  .reviews-section {
    padding: 1.25rem 0.75rem;
  }

  .section-header {
    gap: 0.75rem;
    margin-bottom: 1rem;
  }

  .section-header h2 {
    font-size: 1.1rem;
  }

  .section-header .btn {
    width: 100%;
    padding: 0.65rem 1rem;
    font-size: 0.85rem;
  }

  .btn {
    padding: 0.65rem 1rem;
    font-size: 0.85rem;
    border-radius: 12px;
  }

  .btn-back {
    padding: 0.65rem 1rem;
    font-size: 0.85rem;
    margin-top: 0.6rem;
  }

  .modal-overlay {
    padding: 0.75rem;
  }

  .modal-window {
    max-width: 95%;
    padding: 1.2rem 1rem;
    border-radius: 20px;
  }

  .modal-header {
    gap: 0.5rem;
    margin-bottom: 0.5rem;
  }

  .modal-header h3 {
    font-size: 1rem;
  }

  .modal-close {
    font-size: 1.4rem;
  }

  .modal-description {
    font-size: 0.9rem;
    margin-bottom: 0.8rem;
    line-height: 1.4;
  }

  .modal-field {
    margin-bottom: 0.8rem;
    font-size: 0.85rem;
  }

  .modal-field select,
  .modal-field textarea {
    padding: 0.7rem 0.8rem;
    font-size: 0.9rem;
    border-radius: 12px;
  }

  .modal-field textarea {
    min-height: 100px;
  }

  .modal-actions {
    flex-direction: column;
    gap: 0.5rem;
    margin-top: 0.75rem;
  }

  .modal-actions .btn {
    width: 100%;
  }

  .error-message {
    color: #ef4444;
    font-size: 0.85rem;
    margin: 0.6rem 0;
  }
}
</style>
