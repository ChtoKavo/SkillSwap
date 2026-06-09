<template>
  <div class="rating-stars" :class="{ interactive: interactive }">
    <div class="stars-container">
      <button
        v-for="star in 5"
        :key="star"
        @click="interactive && selectRating(star)"
        @mouseover="interactive && hoverRating(star)"
        @mouseleave="interactive && hoverRating(0)"
        :class="[
          'star',
          {
            filled: star <= (hoverValue || modelValue),
            half: star - 0.5 === (hoverValue || modelValue),
          },
        ]"
        :aria-label="`Оценка ${star} звёзд`"
      >
        ★
      </button>
    </div>
    <span v-if="showLabel" class="rating-label">
      {{ modelValue > 0 ? `${modelValue.toFixed(1)} / 5` : 'Оценить' }}
    </span>
  </div>
</template>

<script setup>
import { ref } from 'vue'

const props = defineProps({
  modelValue: {
    type: Number,
    default: 0,
  },
  interactive: {
    type: Boolean,
    default: false,
  },
  showLabel: {
    type: Boolean,
    default: true,
  },
})

const emit = defineEmits(['update:modelValue'])
const hoverValue = ref(0)

const selectRating = (rating) => {
  emit('update:modelValue', rating)
}

const hoverRating = (rating) => {
  hoverValue.value = rating
}
</script>

<style scoped>
.rating-stars {
  display: inline-flex;
  align-items: center;
  gap: 1rem;
}

.stars-container {
  display: flex;
  gap: 0.25rem;
}

.star {
  background: none;
  border: none;
  font-size: 1.5rem;
  cursor: pointer;
  color: var(--border);
  transition: color 0.2s ease, transform 0.1s ease;
  padding: 0;
  line-height: 1;
}

.rating-stars.interactive .star {
  cursor: pointer;
}

.star.filled {
  color: #fbbf24;
}

.star:hover {
  transform: scale(1.1);
}

.rating-stars.interactive .star:hover {
  color: #fbbf24;
}

.rating-label {
  font-size: 0.875rem;
  color: var(--text-muted);
  font-weight: 500;
  min-width: 60px;
}
</style>
