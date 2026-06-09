<script setup>
import { ref, onMounted } from 'vue'
import { useAuthStore } from '../../stores/auth'
import { useNotificationStore } from '../../stores/notification'

const authStore = useAuthStore()
const notificationStore = useNotificationStore()

const students = ref([])
const loading = ref(false)

onMounted(async () => {
  await loadStudents()
})

const loadStudents = async () => {
  loading.value = true
  try {
    // TODO: Replace with actual API call
    const response = await fetch('/api/mentor/students', {
      headers: {
        Authorization: `Bearer ${authStore.token}`,
      },
    })

    if (response.ok) {
      students.value = await response.json()
    }
  } catch (error) {
    notificationStore.error('Не удалось загрузить учеников')
  } finally {
    loading.value = false
  }
}
</script>

<template>
  <div class="my-students">
    <h1>Мои ученики</h1>

    <div v-if="loading" class="loading">Загрузка...</div>

    <div v-else class="students-list">
      <div
        v-for="student in students"
        :key="student.id"
        class="student-card"
      >
        <img v-if="student.avatar" :src="student.avatar" :alt="student.name" class="avatar" />
        <div v-else class="avatar-placeholder">{{ student.name.charAt(0) }}</div>

        <div class="student-info">
          <h3>{{ student.name }}</h3>
          <p class="subject">Subject: {{ student.subject }}</p>
          <p class="status">Status: {{ student.status }}</p>
          <p class="date">Started: {{ student.startedAt }}</p>
        </div>

        <button class="btn-message">Message</button>
      </div>

      <div v-if="students.length === 0" class="no-students">
        You don't have any students yet
      </div>
    </div>
  </div>
</template>

<style scoped>
.my-students {
  max-width: 900px;
}

.my-students h1 {
  margin-bottom: 2rem;
  color: #333;
}

.loading {
  text-align: center;
  padding: 2rem;
  color: #666;
}

.students-list {
  display: grid;
  gap: 1rem;
}

.student-card {
  background: white;
  padding: 1.5rem;
  border-radius: 8px;
  box-shadow: 0 2px 4px rgba(0, 0, 0, 0.1);
  display: flex;
  gap: 1.5rem;
  align-items: center;
  transition: box-shadow 0.3s;
}

.student-card:hover {
  box-shadow: 0 4px 8px rgba(0, 0, 0, 0.15);
}

.avatar,
.avatar-placeholder {
  width: 80px;
  height: 80px;
  border-radius: 50%;
  object-fit: cover;
  background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
  color: white;
  display: flex;
  align-items: center;
  justify-content: center;
  font-size: 1.5rem;
  font-weight: bold;
  flex-shrink: 0;
}

.student-info {
  flex: 1;
}

.student-info h3 {
  margin: 0;
  color: #333;
}

.student-info p {
  margin: 0.25rem 0;
  font-size: 0.9rem;
  color: #666;
}

.subject {
  font-weight: 500;
}

.status {
  color: #667eea;
}

.btn-message {
  padding: 0.5rem 1rem;
  background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
  color: white;
  border: none;
  border-radius: 4px;
  cursor: pointer;
  transition: transform 0.2s;
  flex-shrink: 0;
}

.btn-message:hover {
  transform: translateY(-2px);
}

.no-students {
  text-align: center;
  padding: 2rem;
  color: #999;
}
</style>
