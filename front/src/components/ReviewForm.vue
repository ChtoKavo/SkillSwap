<template>
  <div class="review-form">
    <h3 class="form-title">Оставить отзыв</h3>
    
    <div class="form-group">
      <label class="label">Оценка</label>
      <RatingStars 
        v-model="form.rating" 
        :interactive="true"
        :show-label="true"
      />
    </div>

    <div class="form-group">
      <label class="label">Комментарий (не обязательно)</label>
      <textarea
        v-model="form.comment"
        placeholder="Поделитесь своим мнением..."
        class="textarea"
        rows="4"
        maxlength="1000"
      />
      <span class="char-count">{{ form.comment.length }}/1000</span>
    </div>

    <div class="form-actions">
      <button 
        @click="submitReview"
        :disabled="!form.rating || loading"
        class="btn btn-primary"
      >
        <span v-if="!loading">Отправить отзыв</span>
        <span v-else>Отправка...</span>
      </button>
      <button 
        @click="$emit('cancel')"
        :disabled="loading"
        class="btn btn-secondary"
      >
        Отмена
      </button>
    </div>

    <div v-if="error" class="error-message">{{ error }}</div>
  </div>
</template>

<script setup>
import { ref } from 'vue'
import RatingStars from './RatingStars.vue'
import { useNotificationStore } from '../stores/notification'
import { useAuthStore } from '../stores/auth'

const props = defineProps({
  userId: {
    type: Number,
    required: true,
  },
})

const emit = defineEmits(['submitted', 'cancel'])
const notificationStore = useNotificationStore()
const authStore = useAuthStore()

const form = ref({
  rating: 0,
  comment: '',
})

const loading = ref(false)
const error = ref('')

const submitReview = async () => {
  if (!form.value.rating) {
    error.value = 'Пожалуйста, выберите оценку'
    return
  }

  loading.value = true
  error.value = ''

  try {
    const response = await fetch('/api/reviews', {
      method: 'POST',
      headers: {
        Accept: 'application/json',
        'Content-Type': 'application/json',
        Authorization: `Bearer ${authStore.token}`,
      },
      body: JSON.stringify({
        reviewed_user_id: props.userId,
        rating: form.value.rating,
        comment: form.value.comment || null,
      }),
    })

    const contentType = response.headers.get('content-type') || ''
    const data = contentType.includes('application/json')
      ? await response.json()
      : { message: 'Ошибка при отправке отзыва' }

    if (!response.ok) {
      error.value = data.message || 'Ошибка при отправке отзыва'
      return
    }

    notificationStore.addNotification({
      type: 'success',
      message: 'Отзыв успешно добавлен!',
    })

    emit('submitted', data.data)
    form.value = { rating: 0, comment: '' }
  } catch (err) {
    console.error('Error submitting review:', err)
    error.value = 'Ошибка при отправке отзыва'
  } finally {
    loading.value = false
  }
}
</script>

<style scoped>
.review-form {
  background: var(--surface);
  border-radius: 0.5rem;
  padding: 1.5rem;
  border: 1px solid var(--border);
  margin-bottom: 1.5rem;
}

.form-title {
  font-size: 1.125rem;
  font-weight: 600;
  margin-bottom: 1rem;
  color: var(--text);
}

.form-group {
  margin-bottom: 1rem;
}

.label {
  display: block;
  font-size: 0.875rem;
  font-weight: 500;
  margin-bottom: 0.5rem;
  color: var(--text-muted);
}

.textarea {
  width: 100%;
  padding: 0.75rem;
  border: 1px solid var(--border);
  border-radius: 0.375rem;
  background: var(--bg);
  color: var(--text);
  font-family: inherit;
  font-size: 0.875rem;
  resize: vertical;
  transition: border-color 0.2s;
}

.textarea:focus {
  outline: none;
  border-color: var(--accent);
  box-shadow: 0 0 0 3px var(--border);
}

.char-count {
  display: block;
  font-size: 0.75rem;
  color: var(--text-muted);
  margin-top: 0.25rem;
}

.form-actions {
  display: flex;
  gap: 1rem;
  margin-top: 1rem;
}

.btn {
  padding: 0.75rem 1.5rem;
  border: none;
  border-radius: 0.375rem;
  font-weight: 500;
  cursor: pointer;
  transition: all 0.2s;
  font-size: 0.875rem;
}

.btn-primary {
  background-color: var(--accent);
  color: white;
}

.btn-primary:hover:not(:disabled) {
  opacity: 0.85;
}

.btn-primary:disabled {
  opacity: 0.5;
  cursor: not-allowed;
}

.btn-secondary {
  background-color: var(--border);
  color: var(--text);
}

.btn-secondary:hover:not(:disabled) {
  background-color: var(--surface-light);
}

.btn-secondary:disabled {
  opacity: 0.5;
  cursor: not-allowed;
}

.error-message {
  color: #dc2626;
  font-size: 0.875rem;
  margin-top: 0.75rem;
  padding: 0.75rem;
  background-color: rgba(220, 38, 38, 0.1);
  border-radius: 0.375rem;
  border-left: 3px solid #dc2626;
}
</style>
