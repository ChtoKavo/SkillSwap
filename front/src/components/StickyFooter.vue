<script setup>
import { ref, onMounted, onUnmounted, computed } from 'vue'
import { useAuthStore } from '../stores/auth'

const authStore = useAuthStore()
const footerRef = ref(null)
const isVisible = ref(false)

const footerData = computed(() => ({
  sections: [
    {
      title: 'Платформа',
      links: [
        { label: 'Главная', to: '/' },
        { label: 'Каталог заказов', to: '/catalog', auth: true },
        { label: 'Менторы', to: '/mentors', auth: true },
        { label: 'Профиль', to: '/profile', auth: true },
      ],
    },
    {
      title: 'Обучение',
      links: [
        { label: 'Стать ментором', to: '/mentor/apply', auth: true },
        { label: 'Чаты', to: '/messenger', auth: true },

      ],
    },
    {
      title: 'Сервисы',
      links: [
        { label: 'Фриланс', to: '/catalog', auth: true },
        { label: 'Платежи', to: '/payments', auth: true },
        { label: 'Вход', to: '/login', guest: true },
        { label: 'Регистрация', to: '/register', guest: true },
      ],
    },
    {
      title: 'Поддержка',
      links: [
        { label: 'Панель модератора', to: '/dashboard', role: 'moderator' },
        { label: 'Админ-панель', to: '/admin', role: 'admin' },
        { label: 'Главная', to: '/' },
        { label: 'Политика конфиденциальности', to: '/privacy-policy' },
      ],
    },
  ],
  social: [
    
  ],
  title: 'SkillSwap',
  subtitle: 'Менторы, фриланс и обучение в одном месте',
  copyright: `©${new Date().getFullYear()} SkillSwap. Все права защищены`,
}))

const visibleSections = computed(() =>
  footerData.value.sections.map((section) => ({
    ...section,
    links: section.links.filter((link) => {
      if (link.auth && !authStore.isAuthenticated) return false
      if (link.guest && authStore.isAuthenticated) return false
      if (link.role && !authStore.hasRole(link.role)) return false
      return true
    }),
  }))
)

let observer = null

onMounted(() => {
  observer = new IntersectionObserver(
    ([entry]) => {
      if (entry.isIntersecting) {
        isVisible.value = true
        observer?.disconnect()
      }
    },
    { threshold: 0.15 }
  )

  if (footerRef.value) {
    observer.observe(footerRef.value)
  }
})

onUnmounted(() => {
  observer?.disconnect()
})
</script>

<template>
  <footer ref="footerRef" class="site-footer" :class="{ 'is-visible': isVisible }">
    <div class="footer-overlay" />
    <div class="footer-blob footer-blob-top" />
    <div class="footer-blob footer-blob-bottom" />
    <div
      class="site-footer-inner"
      :class="{ 'is-visible': isVisible }"
    >
            <div class="footer-nav">
              <div class="footer-grid">
                <div
                  v-for="(section, index) in visibleSections"
                  :key="section.title"
                  class="footer-section"
                  :style="{ '--delay': `${0.1 + index * 0.1}s` }"
                >
                  <h3 class="footer-section-title">{{ section.title }}</h3>
                  <component
                    :is="link.to ? 'router-link' : 'a'"
                    v-for="(link, linkIndex) in section.links"
                    :key="link.label"
                    :to="link.to"
                    :href="link.href || '#'"
                    class="footer-link"
                    :style="{ '--link-delay': `${0.2 + linkIndex * 0.05}s` }"
                  >
                    <span class="footer-link-text">{{ link.label }}</span>
                  </component>
                </div>
              </div>
            </div>

            <div class="footer-bottom">
              <div class="footer-brand">
                <h1 class="footer-title">SkillSwap</h1>
                <div class="footer-brand-line">
                  <span class="footer-accent-line" />
                  <p class="footer-subtitle">{{ footerData.subtitle }}</p>
                </div>
              </div>

              <div class="footer-meta">
                <p class="footer-copyright">{{ footerData.copyright }}</p>
                <div class="footer-social">
                  <a
                    v-for="(social, index) in footerData.social"
                    :key="social.label"
                    :href="social.href"
                    class="footer-social-link"
                    :aria-label="social.label"
                    target="_blank"
                    rel="noopener noreferrer"
                    :style="{ '--social-delay': `${0.5 + index * 0.1}s` }"
                  >
                    {{ social.icon }}
                  </a>
                </div>
              </div>
            </div>
    </div>
  </footer>
</template>

<style scoped>
.site-footer {
  position: relative;
  width: 100vw;
  max-width: 100%;
  margin-top: 3rem;
  margin-left: calc(50% - 50vw);
  margin-right: calc(50% - 50vw);
  flex-shrink: 0;
  overflow: hidden;
  background: linear-gradient(
    135deg,
    var(--surface) 0%,
    var(--surface-light) 50%,
    var(--surface-strong) 100%
  );
  border-top: 1px solid var(--border);
  box-shadow: var(--shadow);
}

.site-footer-inner {
  position: relative;
  display: flex;
  flex-direction: column;
  justify-content: space-between;
  gap: 2rem;
  min-height: min(70vh, 720px);
  width: 100%;
  max-width: 1280px;
  margin: 0 auto;
  padding: 2rem clamp(1rem, 4vw, 3rem) 2.5rem;
  overflow: hidden;
}

@media (min-width: 768px) {
  .site-footer-inner {
    padding: 2.5rem clamp(1.5rem, 5vw, 4rem) 3rem;
  }
}

@media (min-width: 1024px) {
  .site-footer-inner {
    padding: 3rem clamp(2rem, 6vw, 5rem);
  }
}

.footer-overlay {
  position: absolute;
  inset: 0;
  background: linear-gradient(to top, var(--bg), transparent 40%);
  pointer-events: none;
}

.footer-blob {
  position: absolute;
  border-radius: 50%;
  filter: blur(60px);
  pointer-events: none;
  opacity: 0;
  transform: scale(0.8);
  transition: opacity 2s ease, transform 2s ease;
}

.site-footer.is-visible .footer-blob {
  opacity: 1;
  transform: scale(1);
}

.footer-blob-top {
  top: 0;
  right: 0;
  width: min(24rem, 50vw);
  height: min(24rem, 50vw);
  background: color-mix(in srgb, var(--accent) 12%, transparent);
  animation: blob-pulse 4s ease-in-out infinite;
}

.footer-blob-bottom {
  bottom: 0;
  left: 0;
  width: min(24rem, 50vw);
  height: min(24rem, 50vw);
  background: color-mix(in srgb, var(--text-muted) 18%, transparent);
  animation: blob-pulse 5s ease-in-out infinite 1s;
}

@keyframes blob-pulse {
  0%,
  100% {
    transform: scale(1);
    opacity: 0.35;
  }
  50% {
    transform: scale(1.12);
    opacity: 0.55;
  }
}

.footer-nav,
.footer-bottom {
  position: relative;
  z-index: 1;
}

.footer-grid {
  display: grid;
  grid-template-columns: repeat(2, minmax(0, 1fr));
  gap: 1.5rem;
}

@media (min-width: 768px) {
  .footer-grid {
    grid-template-columns: repeat(4, minmax(0, 1fr));
    gap: 2rem;
  }
}

.footer-section {
  display: flex;
  flex-direction: column;
  gap: 0.5rem;
  opacity: 0;
  transform: translateX(-20px);
  transition:
    opacity 0.6s ease var(--delay),
    transform 0.6s ease var(--delay);
}

.site-footer-inner.is-visible .footer-section {
  opacity: 1;
  transform: translateX(0);
}

.footer-section-title {
  margin: 0 0 0.5rem;
  padding-bottom: 0.35rem;
  border-bottom: 1px solid var(--border);
  font-size: 0.7rem;
  font-weight: 700;
  letter-spacing: 0.08em;
  text-transform: uppercase;
  color: var(--text-muted);
  transition: color 0.3s ease;
}

.footer-section-title:hover {
  color: var(--text);
}

.footer-link {
  display: inline-block;
  width: fit-content;
  color: var(--text-muted);
  text-decoration: none;
  font-size: 0.8rem;
  opacity: 0;
  transform: translateY(10px);
  transition:
    color 0.3s ease,
    transform 0.4s ease var(--link-delay),
    opacity 0.4s ease var(--link-delay);
}

@media (min-width: 768px) {
  .footer-link {
    font-size: 0.9rem;
  }
}

.site-footer-inner.is-visible .footer-link {
  opacity: 1;
  transform: translateY(0);
}

.footer-link:hover {
  color: var(--text);
  transform: translateX(8px);
}

.footer-link-text {
  position: relative;
}

.footer-link-text::after {
  content: '';
  position: absolute;
  left: 0;
  bottom: -2px;
  width: 0;
  height: 2px;
  background: var(--accent);
  transition: width 0.3s ease;
}

.footer-link:hover .footer-link-text::after {
  width: 100%;
}

.footer-bottom {
  display: flex;
  flex-direction: column;
  gap: 1.5rem;
  margin-top: 2rem;
  opacity: 0;
  transform: translateY(30px);
  transition: opacity 0.8s ease 0.5s, transform 0.8s ease 0.5s;
}

.site-footer-inner.is-visible .footer-bottom {
  opacity: 1;
  transform: translateY(0);
}

@media (min-width: 768px) {
  .footer-bottom {
    flex-direction: row;
    align-items: flex-end;
    justify-content: space-between;
  }
}

.footer-title {
  margin: 0;
  font-size: clamp(3rem, 12vw, 7rem);
  line-height: 0.85;
  font-weight: 700;
  letter-spacing: -0.03em;
  background: linear-gradient(
    90deg,
    var(--text) 0%,
    var(--text-muted) 50%,
    color-mix(in srgb, var(--text) 60%, transparent) 100%
  );
  -webkit-background-clip: text;
  background-clip: text;
  color: transparent;
  cursor: default;
  transition: transform 0.3s ease;
}

.footer-title:hover {
  transform: scale(1.02);
}

.footer-brand-line {
  display: flex;
  align-items: center;
  gap: 0.75rem;
  margin-top: 0.75rem;
}

.footer-accent-line {
  display: block;
  width: 2.5rem;
  height: 2px;
  background: linear-gradient(90deg, var(--accent), var(--text-muted));
  animation: line-pulse 2s ease-in-out infinite;
}

@keyframes line-pulse {
  0%,
  100% {
    transform: scaleX(1);
  }
  50% {
    transform: scaleX(1.2);
  }
}

.footer-subtitle {
  margin: 0;
  font-size: 0.8rem;
  color: var(--text-muted);
}

.footer-meta {
  text-align: left;
}

@media (min-width: 768px) {
  .footer-meta {
    text-align: right;
  }
}

.footer-copyright {
  margin: 0 0 0.75rem;
  font-size: 0.8rem;
  color: var(--text-muted);
}

.footer-social {
  display: flex;
  gap: 0.5rem;
}

.footer-social-link {
  display: flex;
  align-items: center;
  justify-content: center;
  width: 2rem;
  height: 2rem;
  border-radius: 50%;
  background: var(--surface-light);
  border: 1px solid var(--border);
  color: var(--text-muted);
  text-decoration: none;
  font-size: 0.65rem;
  font-weight: 700;
  opacity: 0;
  transform: scale(0);
  transition:
    opacity 0.4s ease var(--social-delay),
    transform 0.5s cubic-bezier(0.34, 1.56, 0.64, 1) var(--social-delay),
    background 0.3s ease,
    color 0.3s ease,
    border-color 0.3s ease;
}

@media (min-width: 768px) {
  .footer-social-link {
    width: 2.25rem;
    height: 2.25rem;
    font-size: 0.7rem;
  }
}

.site-footer-inner.is-visible .footer-social-link {
  opacity: 1;
  transform: scale(1);
}

.footer-social-link:hover {
  background: var(--accent);
  color: var(--bg);
  border-color: transparent;
  transform: scale(1.15) rotate(8deg);
}
</style>
