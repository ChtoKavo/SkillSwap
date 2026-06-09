<template>
  <div class="reviews-list">
    <h3 class="reviews-title">
      Отзывы ({{ reviews.length }})
      <span v-if="avgRating > 0" class="avg-rating">
        <RatingStars :model-value="avgRating" :interactive="false" :show-label="false" />
        {{ avgRating.toFixed(1) }}/5
      </span>
    </h3>

    <div v-if="loading" class="loading">Загрузка отзывов...</div>

    <div v-else-if="reviews.length === 0" class="no-reviews">
      <p>Пока нет отзывов</p>
    </div>

    <div v-else class="reviews-container">
      <div v-for="review in reviews" :key="review.id" class="review-item">
        <div class="review-header">
          <div class="reviewer-info">
            <img 
              v-if="review.reviewer?.avatar_url" 
              :src="review.reviewer.avatar_url" 
              :alt="review.reviewer.name"
              class="avatar"
            />
            <div v-else class="avatar avatar-placeholder">
              {{ review.reviewer?.name?.charAt(0).toUpperCase() || 'U' }}
            </div>
            <div class="reviewer-details">
              <h4 class="reviewer-name">{{ review.reviewer?.name || 'Аноним' }}</h4>
              <span class="review-date">{{ formatDate(review.created_at) }}</span>
            </div>
          </div>
          <div class="review-actions" v-if="isAuthor(review)">
            <button 
              @click="openDeleteReviewModal(review.id)"
              class="btn-delete"
              title="Удалить отзыв"
            >
              ✕
            </button>
          </div>
        </div>

        <div class="review-rating">
          <RatingStars :model-value="review.rating" :interactive="false" :show-label="false" />
          <span class="rating-text">{{ review.rating }}/5</span>
        </div>

        <p v-if="review.comment" class="review-comment">{{ review.comment }}</p>
      </div>
    </div>

    <div v-if="deleteModalVisible" class="modal-overlay" @click.self="closeDeleteReviewModal">
      <div class="modal-window" role="dialog" aria-modal="true" aria-labelledby="delete-review-title">
        <div class="modal-header">
          <h3 id="delete-review-title">Удалить отзыв?</h3>
          <button type="button" class="modal-close" @click="closeDeleteReviewModal">×</button>
        </div>
        <p class="modal-description">
          Отзыв будет удалён без возможности восстановления.
        </p>
        <div class="modal-actions">
          <button type="button" class="btn-modal btn-modal-secondary" @click="closeDeleteReviewModal">
            Отмена
          </button>
          <button type="button" class="btn-modal btn-modal-danger" @click="confirmDeleteReview">
            Удалить
          </button>
        </div>
      </div>
    </div>
  </div>
</template>

<script setup>
import { ref, computed, onMounted } from 'vue'
import RatingStars from './RatingStars.vue'
import { useAuthStore } from '../stores/auth'
import { useNotificationStore } from '../stores/notification'

const props = defineProps({
  userId: {
    type: Number,
    required: true,
  },
})

const authStore = useAuthStore()
const notificationStore = useNotificationStore()

const reviews = ref([])
const loading = ref(true)
const deleteModalVisible = ref(false)
const pendingDeleteReviewId = ref(null)
const avgRating = computed(() => {
  if (reviews.value.length === 0) return 0
  const sum = reviews.value.reduce((acc, r) => acc + r.rating, 0)
  return sum / reviews.value.length
})

const isAuthor = (review) => {
  return review.reviewer?.id === authStore.user?.id
}

const formatDate = (dateString) => {
  const date = new Date(dateString)
  const now = new Date()
  const diff = now - date

  const minutes = Math.floor(diff / 60000)
  const hours = Math.floor(diff / 3600000)
  const days = Math.floor(diff / 86400000)

  if (minutes < 60) {
    return `${minutes} мин назад`
  } else if (hours < 24) {
    return `${hours} ч назад`
  } else if (days < 7) {
    return `${days} дн назад`
  } else {
    return date.toLocaleDateString('ru-RU')
  }
}

const loadReviews = async () => {
  loading.value = true
  try {
    const response = await fetch(`/api/users/${props.userId}/reviews`, {
      headers: {
        Authorization: `Bearer ${authStore.token}`,
      },
    })

    const data = await response.json()

    if (data.success) {
      reviews.value = data.data
    }
  } catch (err) {
    console.error('Error loading reviews:', err)
  } finally {
    loading.value = false
  }
}

const openDeleteReviewModal = (reviewId) => {
  pendingDeleteReviewId.value = reviewId
  deleteModalVisible.value = true
}

const closeDeleteReviewModal = () => {
  deleteModalVisible.value = false
  pendingDeleteReviewId.value = null
}

const confirmDeleteReview = async () => {
  const reviewId = pendingDeleteReviewId.value
  if (!reviewId) return

  try {
    const response = await fetch(`/api/reviews/${reviewId}`, {
      method: 'DELETE',
      headers: {
        Authorization: `Bearer ${authStore.token}`,
      },
    })

    const data = await response.json()

    if (data.success) {
      reviews.value = reviews.value.filter((r) => r.id !== reviewId)
      closeDeleteReviewModal()
      notificationStore.addNotification({
        type: 'success',
        message: 'Отзыв удалён',
      })
    } else {
      notificationStore.addNotification({
        type: 'error',
        message: data.message || 'Ошибка при удалении отзыва',
      })
    }
  } catch (err) {
    console.error('Error deleting review:', err)
    notificationStore.addNotification({
      type: 'error',
      message: 'Ошибка при удалении отзыва',
    })
  }
}

onMounted(() => {
  loadReviews()
})
</script>

<style scoped>
.reviews-list {
  margin-top: 2rem;
}

.reviews-title {
  font-size: 1.25rem;
  font-weight: 600;
  margin-bottom: 1.5rem;
  color: var(--text);
  display: flex;
  align-items: center;
  gap: 1rem;
}

.avg-rating {
  display: inline-flex;
  align-items: center;
  gap: 0.5rem;
  font-size: 0.875rem;
  color: var(--text-muted);
  background-color: var(--surface-light);
  padding: 0.25rem 0.75rem;
  border-radius: 0.375rem;
}

.loading {
  text-align: center;
  padding: 2rem;
  color: var(--text-muted);
}

.no-reviews {
  text-align: center;
  padding: 2rem;
  color: var(--text-muted);
  background-color: var(--surface-light);
  border-radius: 0.5rem;
}

.reviews-container {
  display: flex;
  flex-direction: column;
  gap: 1rem;
}

.review-item {
  background: var(--surface);
  border: 1px solid var(--border);
  border-radius: 0.5rem;
  padding: 1rem;
  transition: box-shadow 0.2s;
}

.review-item:hover {
  box-shadow: var(--shadow);
}

.review-header {
  display: flex;
  justify-content: space-between;
  align-items: flex-start;
  margin-bottom: 0.75rem;
}

.reviewer-info {
  display: flex;
  gap: 0.75rem;
  align-items: flex-start;
}

.avatar {
  width: 2.5rem;
  height: 2.5rem;
  border-radius: 50%;
  object-fit: cover;
  background-color: var(--surface-light);
}

.avatar-placeholder {
  display: flex;
  align-items: center;
  justify-content: center;
  font-weight: 600;
  color: white;
  background-color: var(--accent);
}

.reviewer-details {
  display: flex;
  flex-direction: column;
}

.reviewer-name {
  font-weight: 600;
  color: var(--text);
  margin: 0;
  font-size: 0.9rem;
}

.review-date {
  font-size: 0.75rem;
  color: var(--text-muted);
  margin-top: 0.25rem;
}

.review-actions {
  display: flex;
  gap: 0.5rem;
}

.btn-delete {
  background: none;
  border: none;
  color: #dc2626;
  cursor: pointer;
  font-size: 1.25rem;
  padding: 0;
  transition: color 0.2s;
}

.btn-delete:hover {
  color: #991b1b;
}

.review-rating {
  display: flex;
  align-items: center;
  gap: 0.75rem;
  margin-bottom: 0.75rem;
}

.rating-text {
  font-size: 0.875rem;
  font-weight: 500;
  color: var(--text);
}

.review-comment {
  color: var(--text-muted);
  line-height: 1.5;
  margin: 0;
  white-space: pre-wrap;
  word-break: break-word;
}

.modal-overlay {
  position: fixed;
  inset: 0;
  z-index: 1000;
  display: flex;
  align-items: center;
  justify-content: center;
  padding: 1rem;
  background: rgba(0, 0, 0, 0.58);
}

.modal-window {
  width: min(100%, 420px);
  padding: 1.35rem;
  border-radius: 16px;
  background: var(--surface);
  border: 1px solid var(--border);
  color: var(--text);
  box-shadow: var(--shadow);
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
  font-size: 1.2rem;
}

.modal-close {
  border: none;
  background: transparent;
  color: var(--text);
  font-size: 1.5rem;
  line-height: 1;
  cursor: pointer;
}

.modal-description {
  margin: 0;
  color: var(--text-muted);
  line-height: 1.5;
}

.modal-actions {
  display: flex;
  justify-content: flex-end;
  gap: 0.75rem;
  margin-top: 1.25rem;
}

.btn-modal {
  border: none;
  border-radius: 999px;
  padding: 0.75rem 1.2rem;
  font-weight: 700;
  cursor: pointer;
}

.btn-modal-secondary {
  background: var(--surface-light);
  color: var(--text);
  border: 1px solid var(--border);
}

.btn-modal-danger {
  background: #ef4444;
  color: #ffffff;
}
</style>
