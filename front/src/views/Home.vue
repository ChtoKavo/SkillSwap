<script setup>
import { computed, ref, onMounted } from 'vue'
import { useAuthStore } from '../stores/auth'
import RatingStars from '../components/RatingStars.vue'

const authStore = useAuthStore()
const isAuthenticated = computed(() => authStore.isAuthenticated)

const latestReviews = ref([])
const reviewsLoading = ref(true)

const steps = [
  {
    title: 'Зарегистрируйся',
    text: 'Создай профиль за 1 минуту',
  },
  {
    title: 'Заполни профиль',
    text: 'Укажи свои навыки (чему учишь) и интересы (что хочешь изучить).',
  },
  {
    title: "Найди 'своего' человека",
    text: 'Используй поиск и фильтры, чтобы найти идеального наставника или ученика.',
  },
]

const advantages = [
  {
    title: 'Удобный мессенджер',
    text: 'Встроенный чат для общения с наставниками, учениками и заказчиками без переключения между сервисами.',
  },
  {
    title: 'Сообщества по интересам',
    text: 'Находите единомышленников, обсуждайте темы и развивайтесь вместе в рамках платформы.',
  },
  {
    title: 'Честный рейтинг',
    text: 'Прозрачная система оценок и отзывов помогает выбрать надёжного специалиста.',
  },
]

const categories = [
  'Программирование',
  'Маркетинг',
  'Фотография',
  'Иностранные языки',
  'Танцы',
  'Кулинария',
  'Дизайн',
  'Музыка',
]

const primaryCta = computed(() => (isAuthenticated.value ? '/catalog' : '/register'))
const secondaryCta = computed(() => (isAuthenticated.value ? '/mentors' : '/login'))

const reviewerInitial = (review) =>
  review.reviewer?.name?.charAt(0).toUpperCase() || 'U'

const loadLatestReviews = async () => {
  reviewsLoading.value = true
  try {
    const response = await fetch('/api/reviews/latest?limit=3')
    const data = await response.json()
    if (data.success) {
      latestReviews.value = data.data
    }
  } catch (err) {
    console.error('Error loading latest reviews:', err)
  } finally {
    reviewsLoading.value = false
  }
}

onMounted(() => {
  loadLatestReviews()
})
</script>

<template>
  <div class="home">
    <section class="home-hero panel-dark">
      <div class="home-hero-bg" aria-hidden="true" />
      <div class="home-hero-inner">
        <div class="home-hero-content">
          <p class="home-hero-text">
            Тысячи специалистов готовы поделиться опытом. Находите учеников, наставников
            и единомышленников для совместных проектов.
          </p>
          <div class="home-hero-actions">
            <router-link :to="primaryCta" class="btn btn-light">Начать обучение</router-link>
            <router-link :to="secondaryCta" class="btn btn-outline-light">Присоединиться сейчас</router-link>
          </div>
        </div>
        <div class="home-hero-visual">
          <img src="/people.png" alt="Специалисты SkillSwap" class="home-hero-image" />
        </div>
      </div>
    </section>

    <section class="home-steps">
      <article v-for="step in steps" :key="step.title" class="home-step-card">
        <h3>{{ step.title }}</h3>
        <p>{{ step.text }}</p>
      </article>
    </section>

    <section class="home-categories">
      <p class="home-categories-text">
        <span v-for="(category, index) in categories" :key="category">
          {{ category }}<span v-if="index < categories.length - 1">, </span>
        </span>
        и т.д.
      </p>
    </section>

    <section class="home-advantages">
      <h2 class="home-section-title">Преимущества платформы</h2>
      <div class="home-advantages-grid">
        <article v-for="item in advantages" :key="item.title" class="home-advantage-card">
          <h3>{{ item.title }}</h3>
          <p>{{ item.text }}</p>
        </article>
      </div>
    </section>

    <section class="home-reviews">
      <div class="home-reviews-header">
        <h2 class="home-section-title">Отзывы</h2>
        <span class="home-reviews-label">Последние отзывы</span>
      </div>
      <p v-if="reviewsLoading" class="home-reviews-status">Загрузка отзывов...</p>
      <p v-else-if="latestReviews.length === 0" class="home-reviews-status">
        Пока нет отзывов — будьте первым, кто оценит наставника или ученика.
      </p>
      <div v-else class="home-reviews-grid">
        <article v-for="review in latestReviews" :key="review.id" class="home-review-card">
          <div class="home-review-top">
            <img
              v-if="review.reviewer?.avatar_url"
              :src="review.reviewer.avatar_url"
              :alt="review.reviewer.name"
              class="home-review-avatar home-review-avatar--img"
            />
            <div v-else class="home-review-avatar">{{ reviewerInitial(review) }}</div>
            <div>
              <strong>{{ review.reviewer?.name || 'Пользователь' }}</strong>
              <RatingStars
                :model-value="review.rating"
                :interactive="false"
                :show-label="false"
              />
            </div>
          </div>
          <p v-if="review.comment">{{ review.comment }}</p>
          <p v-else class="home-review-empty">Оценка без комментария</p>
        </article>
      </div>
    </section>

    <section class="home-cta panel-dark">
      <div class="home-cta-inner">
        <div>
          <h2 class="home-cta-title">Свяжитесь с нами</h2>
          <p class="home-cta-subtitle">Оставьте заявку и станьте одним из нас</p>
        </div>
        <router-link :to="isAuthenticated ? '/mentor/apply' : '/register'" class="btn btn-light btn-cta">
          Отправить заявку
        </router-link>
      </div>
    </section>
  </div>
</template>

<style scoped>
.home {
  --home-panel: #0f172a;
  --home-panel-text: #f8fafc;
  --home-card: var(--surface-light);
  --home-card-border: var(--border);
  --home-categories-bg: color-mix(in srgb, var(--accent) 14%, var(--surface));
  color: var(--text);
  width: 100%;
  display: flex;
  flex-direction: column;
  gap: 1.25rem;
}

[data-theme='light'] .home {
  --home-panel: #1e293b;
  --home-panel-text: #f8fafc;
}

.panel-dark {
  background: var(--home-panel);
  color: var(--home-panel-text);
  border-radius: 28px;
  overflow: hidden;
}

.home-hero {
  position: relative;
  min-height: 320px;
}

.home-hero-bg {
  position: absolute;
  inset: 0;
  background:
    linear-gradient(120deg, rgba(15, 23, 42, 0.82), rgba(15, 23, 42, 0.45)),
    url('/back.png') center / cover no-repeat;
  opacity: 0.95;
}

.home-hero-inner {
  position: relative;
  z-index: 1;
  display: grid;
  grid-template-columns: 1fr;
  gap: 1.5rem;
  align-items: center;
  padding: 2rem 1.5rem;
  min-height: 320px;
}

@media (min-width: 900px) {
  .home-hero-inner {
    grid-template-columns: 1.1fr 0.9fr;
    padding: 2.5rem 2.5rem 2rem;
    min-height: 380px;
  }
}

.home-hero-text {
  margin: 0;
  max-width: 34rem;
  font-size: clamp(1.05rem, 2.2vw, 1.45rem);
  line-height: 1.55;
  font-weight: 500;
}

.home-hero-actions {
  display: flex;
  flex-wrap: wrap;
  gap: 0.75rem;
  margin-top: 1.5rem;
}

.home-hero-visual {
  display: flex;
  justify-content: center;
  align-items: flex-end;
}

.home-hero-image {
  width: min(100%, 420px);
  max-height: 300px;
  object-fit: contain;
  object-position: bottom center;
}

.btn {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  padding: 0.8rem 1.35rem;
  border-radius: 999px;
  font-weight: 700;
  text-decoration: none;
  transition: transform 0.2s ease, opacity 0.2s ease, background 0.2s ease;
  border: 1px solid transparent;
  font-size: 0.95rem;
}

.btn:hover {
  transform: translateY(-2px);
}

.btn-light {
  background: #d9dfe7;
  color: #080b12;
  border-color: transparent;
}

.btn-light:hover {
  background: #eef2f7;
  color: #080b12;
}

.btn-outline-light {
  background: transparent;
  color: var(--home-panel-text);
  border-color: color-mix(in srgb, var(--home-panel-text) 35%, transparent);
}

.btn-outline-light:hover {
  background: color-mix(in srgb, var(--home-panel-text) 10%, transparent);
}

.home-steps {
  display: grid;
  grid-template-columns: 1fr;
  gap: 0.75rem;
}

@media (min-width: 768px) {
  .home-steps {
    grid-template-columns: repeat(3, 1fr);
  }
}

.home-step-card {
  background: var(--home-card);
  border: 1px solid var(--home-card-border);
  border-radius: 20px;
  padding: 1.25rem 1.35rem;
  min-height: 110px;
}

.home-step-card h3 {
  margin: 0 0 0.5rem;
  font-size: 1.05rem;
}

.home-step-card p {
  margin: 0;
  color: var(--text-muted);
  line-height: 1.5;
  font-size: 0.92rem;
}

.home-categories {
  padding: 0.9rem 1.25rem;
  border-radius: 16px;
  background: var(--home-categories-bg);
  border: 1px solid var(--border);
}

.home-categories-text {
  margin: 0;
  text-align: center;
  color: var(--text-muted);
  font-size: 0.92rem;
  line-height: 1.6;
}

.home-advantages,
.home-reviews {
  margin: 0;
}

.home-section-title {
  margin: 0 0 1rem;
  font-size: clamp(1.35rem, 2.5vw, 1.75rem);
}

.home-advantages-grid,
.home-reviews-grid {
  display: grid;
  grid-template-columns: 1fr;
  gap: 0.75rem;
}

@media (min-width: 900px) {
  .home-advantages-grid,
  .home-reviews-grid {
    grid-template-columns: repeat(3, 1fr);
  }
}

.home-advantage-card,
.home-review-card {
  background: var(--home-card);
  border: 1px solid var(--home-card-border);
  border-radius: 20px;
  padding: 1.25rem 1.35rem;
}

.home-advantage-card h3 {
  margin: 0 0 0.65rem;
  font-size: 1rem;
}

.home-advantage-card p,
.home-review-card p {
  margin: 0;
  color: var(--text-muted);
  line-height: 1.55;
  font-size: 0.92rem;
}

.home-reviews-header {
  display: flex;
  flex-wrap: wrap;
  align-items: baseline;
  gap: 0.75rem;
  margin-bottom: 1rem;
}

.home-reviews-label {
  color: var(--text-muted);
  font-size: 0.9rem;
}

.home-review-top {
  display: flex;
  gap: 0.75rem;
  align-items: center;
  margin-bottom: 0.85rem;
}

.home-review-avatar {
  width: 2.5rem;
  height: 2.5rem;
  border-radius: 50%;
  display: grid;
  place-items: center;
  background: var(--accent);
  color: var(--bg);
  font-weight: 700;
  flex-shrink: 0;
}

.home-reviews-status {
  margin: 0;
  padding: 1.25rem;
  text-align: center;
  color: var(--text-muted);
  background: var(--home-card);
  border: 1px solid var(--home-card-border);
  border-radius: 20px;
}

.home-review-empty {
  font-style: italic;
  opacity: 0.85;
}

.home-review-avatar--img {
  object-fit: cover;
}

.home-cta {
  margin: 0;
}

.home-cta-inner {
  display: flex;
  flex-direction: column;
  gap: 1.25rem;
  align-items: flex-start;
  padding: 2rem 1.5rem;
}

@media (min-width: 768px) {
  .home-cta-inner {
    flex-direction: row;
    align-items: center;
    justify-content: space-between;
    padding: 2.5rem 2rem;
  }
}

.home-cta-title {
  margin: 0 0 0.35rem;
  font-size: clamp(1.75rem, 4vw, 2.75rem);
  line-height: 1.1;
}

.home-cta-subtitle {
  margin: 0;
  color: color-mix(in srgb, var(--home-panel-text) 75%, transparent);
}

.btn-cta {
  flex-shrink: 0;
  min-width: 200px;
}
</style>
