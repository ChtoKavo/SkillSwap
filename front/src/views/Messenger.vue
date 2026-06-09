<script setup>
import { ref, onMounted, onUnmounted, computed, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { useAuthStore } from '../stores/auth'
import { useNotificationStore } from '../stores/notification'

const authStore = useAuthStore()
const route = useRoute()
const router = useRouter()
const notificationStore = useNotificationStore()

const chats = ref([])
const selectedChat = ref(null)
const selectedChatId = ref(null)
const messages = ref([])
const messageInput = ref('')
const messageFiles = ref([])
const messageFileInput = ref(null)
const loading = ref(false)
const imageViewerOpen = ref(false)
const imageViewerIndex = ref(0)
const showSidebarMobile = ref(false)
const deletingMessageId = ref(null)
const messagePendingDelete = ref(null)

const tabs = ref('')
const chatSearch = ref('')

const currentUserId = computed(() => authStore.user?.id)
const unreadNotifications = computed(() => notificationStore.unreadCount)
let pollIntervalId = null

const tabOptions = [
  { value: '', label: 'Все' },
  { value: 'mentoring', label: 'Менторство' },
  { value: 'freelance', label: 'Фриланс' },
]
const MAX_FILE_SIZE = 10 * 1024 * 1024

const sidebarTitle = computed(() => {
  const activeTab = tabOptions.find((tab) => tab.value === tabs.value)
  return activeTab ? activeTab.label : 'Чаты'
})

const getDefaultTab = () => {
  return ''
}

const resolveChatTab = (chat) => {
  if (!chat) return getDefaultTab()

  if (chat.type === 'freelancer') {
    return 'freelance'
  }

  if (chat.type === 'mentor') {
    return 'mentoring'
  }

  return getDefaultTab()
}

const filteredChats = computed(() => {
  return chats.value.filter((chat) => {
    let typeMatch = false

    switch (tabs.value) {
      case 'mentoring':
        typeMatch = chat.type === 'mentor'
        break
      case 'freelance':
        typeMatch = chat.type === 'freelancer'
        break
      default:
        typeMatch = true
    }

    if (!typeMatch) return false

    const search = chatSearch.value.trim().toLowerCase()
    if (!search) return true

    const nameMatch = getChatName(chat).toLowerCase().includes(search)
    const messageMatch = (chat.messages || []).some((message) =>
      message.content?.toLowerCase().includes(search)
    )

    return nameMatch || messageMatch
  })
})

const getChatName = (chat) => {
  if (!currentUserId.value) return chat.initiator?.name || chat.recipient?.name || 'Чат'
  return chat.initiator_id === currentUserId.value
    ? chat.recipient?.name || 'Чат'
    : chat.initiator?.name || 'Чат'
}

const getChatLastMessage = (chat) => chat.messages?.[0]?.content || 'Начать разговор'

const getChatPartner = (chat) => {
  if (!chat || !currentUserId.value) return null
  return chat.initiator_id === currentUserId.value ? chat.recipient : chat.initiator
}

const openChatPartnerProfile = (chat = selectedChat.value) => {
  const partner = getChatPartner(chat)
  if (!partner?.id) {
    notificationStore.error('Профиль пользователя не найден')
    return
  }

  router.push(`/user/${partner.id}`)
}

const buildAvatarUrl = (path) => {
  if (!path) return null
  if (path.startsWith('http://') || path.startsWith('https://')) return path
  if (path.startsWith('/storage/')) return path
  return `/storage/${path}`
}

const getChatAvatarUrl = (chat) => {
  const partner = getChatPartner(chat)
  if (!partner) return null
  return buildAvatarUrl(partner.avatar_url || partner.avatar || '')
}

const getChatAvatarInitials = (chat) => {
  const partner = getChatPartner(chat)
  return partner?.name?.charAt(0)?.toUpperCase() || partner?.email?.charAt(0)?.toUpperCase() || 'Ч'
}

const getChatAvatarAlt = (chat) => {
  const partner = getChatPartner(chat)
  return partner?.name ? `Аватар ${partner.name}` : 'Аватар'
}

const getAttachmentPath = (attachment) => {
  if (typeof attachment === 'string') return attachment
  if (attachment && typeof attachment === 'object') return attachment.path || attachment.url || ''
  return ''
}

const isImageAttachment = (attachment) => {
  const mime = typeof attachment === 'object' ? attachment?.mime : ''
  if (mime?.startsWith('image/')) return true
  return /\.(jpe?g|png|gif|bmp|webp|svg)(\?.*)?$/i.test(getAttachmentPath(attachment))
}

const getAttachmentName = (attachment) => {
  if (attachment && typeof attachment === 'object' && attachment.name) {
    return attachment.name
  }

  const url = getAttachmentPath(attachment)
  try {
    const path = new URL(url, window.location.origin).pathname
    return path.split('/').filter(Boolean).pop() || 'attachment'
  } catch {
    return url.split('/').filter(Boolean).pop() || 'attachment'
  }
}

const getAttachmentUrl = (attachment) => {
  const attachmentPath = getAttachmentPath(attachment)
  if (!attachmentPath) return ''
  const storageMatch = attachmentPath.match(/\/storage\/(.*)$/)
  const path = storageMatch ? storageMatch[1] : attachmentPath
  if (/^https?:\/\//i.test(path)) return path
  const url = `/api/chat-attachments/${encodeURIComponent(path)}`
  return authStore.token ? `${url}?token=${encodeURIComponent(authStore.token)}` : url
}

const imageAttachments = computed(() => {
  return messages.value.flatMap((message) => {
    return (message.attachments || [])
      .filter(isImageAttachment)
      .map((attachment) => getAttachmentUrl(attachment))
  })
})

const imageViewerCurrentUrl = computed(() => imageAttachments.value[imageViewerIndex.value] || '')

const openImageViewer = (attachmentUrl) => {
  const index = imageAttachments.value.indexOf(attachmentUrl)
  if (index === -1) return
  imageViewerIndex.value = index
  imageViewerOpen.value = true
}

const closeImageViewer = () => {
  imageViewerOpen.value = false
}

const prevImage = () => {
  if (imageViewerIndex.value > 0) imageViewerIndex.value -= 1
}

const nextImage = () => {
  if (imageViewerIndex.value < imageAttachments.value.length - 1) imageViewerIndex.value += 1
}

const onViewerClick = (event) => {
  const rect = event.currentTarget.getBoundingClientRect()
  const x = event.clientX - rect.left
  const width = rect.width
  if (x < width * 0.35) prevImage()
  else if (x > width * 0.65) nextImage()
}

const selectChatById = (chatId) => {
  if (!chatId) return
  const chat = chats.value.find((item) => item.id === Number(chatId))
  if (chat) {
    selectedChat.value = chat
    loadMessages()
  }
}

const startPolling = () => {
  if (pollIntervalId !== null) return
  pollIntervalId = window.setInterval(async () => {
    await loadChats()
    if (selectedChat.value) await loadMessages()
  }, 3000)
}

const stopPolling = () => {
  if (pollIntervalId !== null) {
    clearInterval(pollIntervalId)
    pollIntervalId = null
  }
}

onMounted(async () => {
  const tab = route.query.tab
  if (['mentoring', 'freelance'].includes(tab)) {
    tabs.value = tab
  } else {
    tabs.value = getDefaultTab()
  }
  if (route.query.chatId) selectedChatId.value = route.query.chatId
  await loadChats()
  selectChatById(selectedChatId.value)
  startPolling()
})

onUnmounted(() => stopPolling())

watch(() => route.query.tab, (tab) => {
  if (['mentoring', 'freelance'].includes(tab)) {
    tabs.value = tab
  }
})

watch(() => route.query.chatId, (chatId) => {
  selectedChatId.value = chatId
  selectChatById(chatId)
})

const loadChats = async () => {
  try {
    const response = await fetch('/api/chats', {
      headers: { Authorization: `Bearer ${authStore.token}` }
    })
    if (response.ok) chats.value = await response.json()
  } catch (error) {
    notificationStore.error('Не удалось загрузить чаты')
  }
}

const selectChat = async (chat) => {
  selectedChat.value = chat
  messages.value = []
  closeSidebarMobile()
  await loadMessages()
}

const loadMessages = async () => {
  if (!selectedChat.value) return
  try {
    const response = await fetch(`/api/chats/${selectedChat.value.id}/messages`, {
      headers: { Authorization: `Bearer ${authStore.token}` }
    })
    if (response.ok) {
      const data = await response.json()
      messages.value = data.map((item) => ({
        ...item,
        isOwn: item.sender_id === currentUserId.value
      }))
    }
  } catch (error) {
    notificationStore.error('Не удалось загрузить сообщения')
  }
}

const triggerFileInput = () => messageFileInput.value?.click()

const revokePreview = (preview) => {
  if (preview) URL.revokeObjectURL(preview)
}

const handleFileChange = (event) => {
  const file = event.target.files[0]
  if (!file) return

  if (messageFiles.value.length >= 5) {
    notificationStore.error('Можно прикрепить не больше 5 файлов')
    event.target.value = null
    return
  }

  if (file.size > MAX_FILE_SIZE) {
    notificationStore.error('Файл должен быть не больше 10 МБ')
    event.target.value = null
    return
  }

  messageFiles.value.push({
    file,
    preview: file.type.startsWith('image/') ? URL.createObjectURL(file) : null
  })
  event.target.value = null
}

const removeAttachment = (index) => {
  const removed = messageFiles.value.splice(index, 1)[0]
  if (removed?.preview) revokePreview(removed.preview)
}

const clearAttachments = () => {
  messageFiles.value.forEach((item) => {
    if (item.preview) revokePreview(item.preview)
  })
  messageFiles.value = []
}

const parseApiResponse = async (response) => {
  const text = await response.text()
  if (!text) return {}

  try {
    return JSON.parse(text)
  } catch (_error) {
    return {
      message: text.trim().startsWith('<!DOCTYPE') || text.trim().startsWith('<html')
        ? 'Сервер вернул HTML вместо JSON. Проверьте лимит загрузки файла на сервере.'
        : text,
    }
  }
}

const sendMessage = async () => {
  if (!selectedChat.value || (!messageInput.value.trim() && messageFiles.value.length === 0)) return

  if (messageInput.value.length > 5000) {
    notificationStore.error('Сообщение должно быть не длиннее 5000 символов')
    return
  }

  const oversizedFile = messageFiles.value.find((item) => item.file.size > MAX_FILE_SIZE)
  if (oversizedFile) {
    notificationStore.error(`Файл "${oversizedFile.file.name}" должен быть не больше 10 МБ`)
    return
  }

  const content = messageInput.value
  const attachments = [...messageFiles.value]
  messageInput.value = ''

  const formData = new FormData()
  formData.append('content', content)
  attachments.forEach((item) => formData.append('attachments[]', item.file))

  try {
    const response = await fetch(`/api/chats/${selectedChat.value.id}/messages`, {
      method: 'POST',
      headers: {
        Accept: 'application/json',
        Authorization: `Bearer ${authStore.token}`,
      },
      body: formData
    })

    const data = await parseApiResponse(response)

    if (response.ok) {
      messages.value.push({ ...data, isOwn: data.sender_id === currentUserId.value })
      clearAttachments()
      await loadChats()
    } else {
      const validationMessage = data?.errors
        ? Object.values(data.errors).flat().find(Boolean)
        : null
      notificationStore.error(
        validationMessage
        || data?.message
        || (response.status === 413 ? 'Файл слишком большой для загрузки' : 'Не удалось отправить сообщение')
      )
      messageInput.value = content
      messageFiles.value = attachments
    }
  } catch (error) {
    notificationStore.error('Ошибка: ' + error.message)
    messageInput.value = content
    messageFiles.value = attachments
  }
}

const openDeleteMessageModal = (message) => {
  if (!message?.id || deletingMessageId.value) return
  messagePendingDelete.value = message
}

const closeDeleteMessageModal = () => {
  if (deletingMessageId.value) return
  messagePendingDelete.value = null
}

const confirmDeleteMessage = async () => {
  const message = messagePendingDelete.value
  if (!selectedChat.value || !message?.id || deletingMessageId.value) return

  deletingMessageId.value = message.id

  try {
    const response = await fetch(`/api/chats/${selectedChat.value.id}/messages/${message.id}`, {
      method: 'DELETE',
      headers: {
        Authorization: `Bearer ${authStore.token}`,
        Accept: 'application/json',
      },
    })

    const data = await response.json().catch(() => ({}))

    if (!response.ok) {
      notificationStore.error(data.message || 'Не удалось удалить сообщение')
      return
    }

    messages.value = messages.value.filter((item) => item.id !== message.id)
    messagePendingDelete.value = null
    notificationStore.success(data.message || 'Сообщение удалено')
    await loadChats()
  } catch (error) {
    notificationStore.error('Ошибка удаления: ' + error.message)
  } finally {
    deletingMessageId.value = null
  }
}

const formatMessageDate = (dateString) => {
  const date = new Date(dateString)
  if (Number.isNaN(date.getTime())) return dateString

  const now = new Date()
  const today = new Date(now.getFullYear(), now.getMonth(), now.getDate())
  const messageDay = new Date(date.getFullYear(), date.getMonth(), date.getDate())
  const diff = Math.round((today - messageDay) / 86400000)

  if (diff === 0) return 'Сегодня'
  if (diff === 1) return 'Вчера'
  return date.toLocaleDateString('ru-RU', { day: 'numeric', month: 'long' })
}

const toggleSidebarMobile = () => {
  showSidebarMobile.value = !showSidebarMobile.value
}

const closeSidebarMobile = () => {
  showSidebarMobile.value = false
}

const goBackToChats = () => {
  selectedChat.value = null
  messages.value = []
}
</script>

<template>
  <div class="messenger-wrapper">
    <!-- Sidebar -->
    <aside :class="['sidebar-panel', { active: showSidebarMobile, 'is-hidden-mobile': selectedChat }]">
      <div class="sidebar-top">
        <div class="sidebar-heading">
          <div>
          <p class="sidebar-label">Фильтры</p>
          <h2 class="sidebar-title">{{ sidebarTitle }}</h2>
          </div>
        </div>
        <div class="sidebar-search">
          <input v-model="chatSearch" type="text" placeholder="Поиск чатов..." />
        </div>
      </div>

      <div class="filter-buttons">
        <button
          v-for="tab in tabOptions"
          :key="tab.value"
          :class="['filter-button', { active: tabs === tab.value }]"
          @click="tabs = tab.value"
        >
          {{ tab.label }}
        </button>
      </div>

      <div class="chats-list">
        <div
          v-for="chat in filteredChats"
          :key="chat.id"
          :class="['chat-item', { active: selectedChat?.id === chat.id }]"
          @click="selectChat(chat)"
        >
          <div class="chat-avatar">
            <img
              v-if="getChatAvatarUrl(chat)"
              :src="getChatAvatarUrl(chat)"
              :alt="getChatAvatarAlt(chat)"
            />
            <span v-else>{{ getChatAvatarInitials(chat) }}</span>
          </div>
          <div class="chat-info">
            <h3>{{ getChatName(chat) }}</h3>
            <p>{{ getChatLastMessage(chat) }}</p>
          </div>
        </div>
        <div v-if="filteredChats.length === 0" class="no-chats">Чатов нет</div>
      </div>
    </aside>

    <!-- Mobile overlay -->
    <div v-if="showSidebarMobile" class="mobile-overlay" @click="closeSidebarMobile"></div>

    <!-- Chat view -->
    <section :class="['chat-view', { 'has-selected-chat': selectedChat }]">
      <!-- Mobile chats list -->
      <div v-if="!selectedChat" class="mobile-chats-view">
        <div class="filter-header-mobile">
          <div class="filter-buttons-mobile">
            <button
              v-for="tab in tabOptions"
              :key="tab.value"
              :class="['filter-button-mobile', { active: tabs === tab.value }]"
              @click="tabs = tab.value"
            >
              {{ tab.label }}
            </button>
          </div>
        </div>

        <div class="mobile-search">
          <input v-model="chatSearch" type="text" placeholder="Поиск чатов..." />
        </div>

        <div class="mobile-chats-list">
          <div
            v-for="chat in filteredChats"
            :key="chat.id"
            class="mobile-chat-item"
            @click="selectChat(chat)"
          >
            <div class="chat-avatar">
              <img
                v-if="getChatAvatarUrl(chat)"
                :src="getChatAvatarUrl(chat)"
                :alt="getChatAvatarAlt(chat)"
              />
              <span v-else>{{ getChatAvatarInitials(chat) }}</span>
            </div>
            <div class="chat-info">
              <h3>{{ getChatName(chat) }}</h3>
              <p>{{ getChatLastMessage(chat) }}</p>
            </div>
          </div>
          <div v-if="filteredChats.length === 0" class="no-chats">Чатов нет</div>
        </div>
      </div>

      <!-- Chat panel -->
      <div class="chat-panel" v-if="selectedChat">
        <div class="chat-header">
          <button
            type="button"
            class="back-button"
            @click="goBackToChats"
            aria-label="Вернуться к чатам"
          >
            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
              <line x1="19" y1="12" x2="5" y2="12"/>
              <polyline points="12 19 5 12 12 5"/>
            </svg>
          </button>
          <button
            type="button"
            class="chat-header-left chat-profile-link"
            :aria-label="`Открыть профиль ${getChatName(selectedChat)}`"
            @click="openChatPartnerProfile(selectedChat)"
          >
            <div class="chat-avatar">
              <img
                v-if="getChatAvatarUrl(selectedChat)"
                :src="getChatAvatarUrl(selectedChat)"
                :alt="getChatAvatarAlt(selectedChat)"
              />
              <span v-else>{{ getChatAvatarInitials(selectedChat) }}</span>
            </div>
            <div>
              <div class="chat-title">{{ getChatName(selectedChat) }}</div>
              <div class="chat-subtitle">{{ getChatLastMessage(selectedChat) }}</div>
            </div>
          </button>
        </div>

        <div class="messages-container">
          <div
            v-for="message in messages"
            :key="message.id"
            class="message"
            :class="message.isOwn ? 'own' : ''"
          >
            <button
              v-if="message.isOwn"
              type="button"
              class="message-delete-button"
              :disabled="deletingMessageId === message.id"
              :aria-label="deletingMessageId === message.id ? 'Удаление сообщения' : 'Удалить сообщение'"
              title="Удалить сообщение"
              @click="openDeleteMessageModal(message)"
            >
              <svg
                width="16"
                height="16"
                viewBox="0 0 24 24"
                fill="none"
                stroke="currentColor"
                stroke-width="2"
                stroke-linecap="round"
                stroke-linejoin="round"
                aria-hidden="true"
              >
                <path d="M3 6h18" />
                <path d="M8 6V4h8v2" />
                <path d="M19 6l-1 14H6L5 6" />
                <path d="M10 11v5" />
                <path d="M14 11v5" />
              </svg>
            </button>
            <p>{{ message.content }}</p>
            <div v-if="message.attachments?.length" class="message-attachments">
              <div
                v-for="(attachment, index) in message.attachments"
                :key="index"
                class="message-attachment"
              >
                <template v-if="isImageAttachment(attachment)">
                  <button
                    type="button"
                    class="attachment-image-button"
                    @click="openImageViewer(getAttachmentUrl(attachment))"
                  >
                    <img :src="getAttachmentUrl(attachment)" alt="Изображение" class="attachment-image" />
                  </button>
                </template>
                <template v-else>
                  <div class="attachment-file">
                    <span class="attachment-icon">📎</span>
                    <a
                      :href="getAttachmentUrl(attachment)"
                      :download="getAttachmentName(attachment)"
                      target="_blank"
                      rel="noopener noreferrer"
                    >
                      {{ getAttachmentName(attachment) }}
                    </a>
                  </div>
                </template>
              </div>
            </div>
            <span class="timestamp">{{ formatMessageDate(message.created_at) }}</span>
          </div>
        </div>

        <input ref="messageFileInput" type="file" class="hidden-input" @change="handleFileChange" />

        <div class="message-composer">
          <div class="attachment-preview" v-if="messageFiles.length">
            <div v-for="(item, index) in messageFiles" :key="index" class="attachment-item">
              <template v-if="item.preview">
                <img :src="item.preview" alt="Preview" class="file-preview" />
                <span>{{ item.file.name }}</span>
              </template>
              <template v-else>
                <span>{{ item.file.name }}</span>
              </template>
              <button type="button" class="remove-attachment" @click="removeAttachment(index)">×</button>
            </div>
          </div>
          <div class="composer-row">
            <button
              type="button"
              class="composer-icon-button composer-attach-button"
              title="Прикрепить файл"
              aria-label="Прикрепить файл"
              @click="triggerFileInput"
            >
              <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                <path d="m21.44 11.05-9.19 9.19a6 6 0 0 1-8.49-8.49l9.19-9.19a4 4 0 0 1 5.66 5.66l-9.2 9.19a2 2 0 0 1-2.83-2.83l8.49-8.48" />
              </svg>
            </button>
            <input
              v-model="messageInput"
              type="text"
              placeholder="Введите сообщение..."
              maxlength="5000"
              @keyup.enter="sendMessage"
            />
            <button
              type="button"
              class="composer-send-button"
              title="Отправить"
              aria-label="Отправить сообщение"
              @click="sendMessage"
              :disabled="!messageInput.trim() && !messageFiles.length"
            >
              <span>Отправить</span>
              <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.3" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                <path d="m22 2-7 20-4-9-9-4Z" />
                <path d="M22 2 11 13" />
              </svg>
            </button>
          </div>
        </div>
      </div>

      <div v-else class="chat-header empty">
        <h2>Выберите чат для продолжения</h2>
      </div>
    </section>
    </div>

    <div v-if="messagePendingDelete" class="delete-message-overlay" @click.self="closeDeleteMessageModal">
      <div class="delete-message-modal" role="dialog" aria-modal="true" aria-labelledby="delete-message-title">
        <button
          type="button"
          class="delete-message-close"
          :disabled="!!deletingMessageId"
          aria-label="Закрыть"
          @click="closeDeleteMessageModal"
        >
          ×
        </button>
        <h3 id="delete-message-title">Удалить сообщение?</h3>
        <p>Сообщение исчезнет из этого чата. Если к нему были прикреплены файлы, они тоже будут удалены.</p>
        <div class="delete-message-preview">
          {{ messagePendingDelete.content || 'Сообщение с вложением' }}
        </div>
        <div class="delete-message-actions">
          <button
            type="button"
            class="delete-message-cancel"
            :disabled="!!deletingMessageId"
            @click="closeDeleteMessageModal"
          >
            Отмена
          </button>
          <button
            type="button"
            class="delete-message-confirm"
            :disabled="!!deletingMessageId"
            @click="confirmDeleteMessage"
          >
            {{ deletingMessageId ? 'Удаление...' : 'Удалить' }}
          </button>
        </div>
      </div>
    </div>

    <!-- Image viewer -->
    <div v-if="imageViewerOpen" class="image-viewer-overlay" @click.self="closeImageViewer">
      <div class="image-viewer-box">
        <button type="button" class="image-viewer-close" @click="closeImageViewer">×</button>
        <a
          :href="imageViewerCurrentUrl"
          :download="getAttachmentName(imageViewerCurrentUrl)"
          target="_blank"
          rel="noopener noreferrer"
          class="image-viewer-download"
          aria-label="Скачать изображение"
        >
          <img src="/download.svg" alt="" />
        </a>
        <button
          type="button"
          class="viewer-nav viewer-nav-left"
          @click="prevImage"
          :disabled="imageViewerIndex === 0"
        ><</button>
        <img
          :src="imageViewerCurrentUrl"
          alt="Крупное изображение"
          class="image-viewer-image"
          @click="onViewerClick"
        />
        <button
          type="button"
          class="viewer-nav viewer-nav-right"
          @click="nextImage"
          :disabled="imageViewerIndex >= imageAttachments.length - 1"
        >></button>
        <div class="image-viewer-footer">
          <div class="viewer-counter">
            {{ imageViewerIndex + 1 }} / {{ imageAttachments.length }}
          </div>
        </div>
      </div>
    </div>
</template>

<style scoped>
:global(html),
:global(body) {
  min-height: 100vh;
}

:global(body) {
  margin: 0;
  background-image: url('/1122.png');
  background-size: cover;
  background-position: center;
  background-attachment: fixed;
  color: var(--text);
}

.messenger {
  min-height: 100vh;
  padding: 2.5rem 1.2rem;
  position: relative;
  color: var(--text);
  display: flex;
  justify-content: center;
  align-items: flex-start;
  background: transparent;
}

.messenger::before {
  content: '';
  position: absolute;
  inset: 0;
  background: rgba(15, 23, 42, 0.65);
}

.messenger-wrapper {
  --messenger-bg: rgba(8, 11, 18, 0.72);
  --messenger-panel: rgba(12, 18, 33, 0.94);
  --messenger-panel-strong: rgba(15, 23, 42, 0.98);
  --messenger-control: rgba(29, 41, 60, 0.9);
  --messenger-hover: rgba(51, 65, 85, 0.76);
  --messenger-own: rgba(59, 130, 246, 0.18);
  --messenger-other: rgba(255, 255, 255, 0.07);
  position: relative;
  z-index: 1;
  display: grid;
  grid-template-columns: minmax(300px, 360px) minmax(0, 1fr);
  gap: 1.25rem;
  max-width: none;
  width: 100%;
  height: calc(100vh - 4rem);
  max-height: calc(100vh - 4rem);
  overflow: hidden;
  background: var(--messenger-bg);
  border-radius: 20px;
}

:global([data-theme='light'] .messenger-wrapper) {
  --messenger-bg: rgba(248, 250, 252, 0.78);
  --messenger-panel: rgba(255, 255, 255, 0.96);
  --messenger-panel-strong: rgba(248, 250, 252, 0.98);
  --messenger-control: rgba(241, 245, 249, 0.98);
  --messenger-hover: rgba(226, 232, 240, 0.9);
  --messenger-own: rgba(37, 99, 235, 0.12);
  --messenger-other: rgba(15, 23, 42, 0.045);
}

:global([data-theme='light'] body) {
  background-image: none;
  background-color: var(--bg);
}

/* ========== SIDEBAR ========== */
.sidebar-panel {
  display: flex;
  flex-direction: column;
  width: 100%;
  gap: 1rem;
  min-height: 0;
  padding: 1.15rem;
  background: var(--messenger-panel);
  border: 1px solid var(--border);
  border-radius: 18px;
  box-shadow: var(--shadow);
  backdrop-filter: blur(18px);
}

.sidebar-top {
  display: flex;
  flex-direction: column;
  gap: 1rem;
}

.sidebar-heading {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 0.75rem;
}

.sidebar-label {
  margin: 0;
  text-transform: uppercase;
  letter-spacing: 0.14em;
  font-size: 0.75rem;
  color: var(--text-muted);
}

.sidebar-title {
  margin: 0;
  font-size: 1.5rem;
  font-weight: 700;
  color: var(--text);
}

.sidebar-search input {
  width: 100%;
  padding: 0.95rem 1rem;
  border-radius: 12px;
  border: 1px solid var(--border);
  background: var(--messenger-control);
  color: var(--text);
}

.sidebar-search input::placeholder {
  color: rgba(71, 85, 105, 0.72);
}

/* ========== FILTER BUTTONS ========== */
.filter-buttons {
  display: grid;
  grid-template-columns: repeat(3, minmax(0, 1fr));
  gap: 0.45rem;
  padding: 0.35rem;
  border: 1px solid var(--border);
  border-radius: 14px;
  background: var(--messenger-control);
}

.filter-button {
  width: 100%;
  min-height: 2.55rem;
  padding: 0.7rem 0.55rem;
  border: 1px solid transparent;
  border-radius: 10px;
  background: transparent;
  color: var(--text);
  cursor: pointer;
  transition: all 0.25s ease;
  font-weight: 600;
  font-size: 0.9rem;
  text-align: center;
  line-height: 1.25;
  white-space: normal;
  overflow: visible;
  text-overflow: clip;
  display: flex;
  align-items: center;
  justify-content: center;
}

.filter-button:hover {
  transform: translateY(-1px);
  background: var(--messenger-hover);
  border-color: var(--accent);
}

.filter-button.active {
  background: var(--accent);
  border-color: transparent;
  color: var(--bg);
  box-shadow: 0 4px 12px rgba(102, 126, 234, 0.3);
}

/* ========== CHATS LIST ========== */
.chats-list {
  flex: 1;
  overflow-y: auto;
  display: flex;
  flex-direction: column;
  gap: 0.75rem;
  padding-right: 0.15rem;
}

.chats-list::-webkit-scrollbar,
.messages-container::-webkit-scrollbar {
  width: 10px;
}

.chats-list::-webkit-scrollbar-track,
.messages-container::-webkit-scrollbar-track {
  background: rgba(255, 255, 255, 0.04);
  border-radius: 999px;
}

.chats-list::-webkit-scrollbar-thumb,
.messages-container::-webkit-scrollbar-thumb {
  background: rgba(255, 255, 255, 0.18);
  border-radius: 999px;
}

.chats-list::-webkit-scrollbar-thumb:hover,
.messages-container::-webkit-scrollbar-thumb:hover {
  background: rgba(255, 255, 255, 0.28);
}

.chat-item {
  display: flex;
  gap: 1rem;
  padding: 1rem;
  border-radius: 14px;
  background: var(--messenger-control);
  border: 1px solid transparent;
  cursor: pointer;
  transition: background 0.2s, transform 0.2s, border-color 0.2s;
}

.chat-item:hover {
  background: var(--messenger-hover);
  transform: translateX(2px);
}

.chat-item.active {
  background: rgba(102, 126, 234, 0.18);
  border-color: rgba(148, 163, 184, 0.28);
}

.chat-avatar {
  width: 44px;
  height: 44px;
  border-radius: 50%;
  background: var(--accent);
  color: var(--bg);
  display: flex;
  align-items: center;
  justify-content: center;
  font-weight: bold;
  flex-shrink: 0;
  overflow: hidden;
  transition: transform 0.2s ease, box-shadow 0.2s ease;
}

.chat-avatar img {
  width: 100%;
  height: 100%;
  object-fit: cover;
}

.chat-info {
  flex: 1;
  min-width: 0;
}

.chat-info h3 {
  margin: 0;
  font-size: 0.95rem;
  color: var(--text);
}

.chat-info p {
  margin: 0.25rem 0 0;
  font-size: 0.85rem;
  color: var(--text-muted);
  white-space: nowrap;
  overflow: hidden;
  text-overflow: ellipsis;
}

.no-chats {
  padding: 2rem 1rem;
  text-align: center;
  color: var(--text-muted);
}

/* ========== CHAT VIEW ========== */
.chat-view {
  min-height: 0;
  min-width: 0;
  display: flex;
  flex-direction: column;
  height: 100%;
}

.chat-panel {
  display: flex;
  flex-direction: column;
  flex: 1 1 auto;
  min-height: 0;
  min-width: 0;
  width: 100%;
  border-radius: 18px;
  background: var(--messenger-panel);
  border: 1px solid var(--border);
  box-shadow: var(--shadow);
  backdrop-filter: blur(20px);
  overflow: hidden;
  height: 100%;
}

/* ========== CHAT HEADER ========== */
.chat-header {
  display: flex;
  align-items: center;
  justify-content: flex-start;
  gap: 1rem;
  padding: 1.4rem 1.5rem;
  border-bottom: 1px solid var(--border);
  background: var(--messenger-panel-strong);
}

.chat-header.empty {
  justify-content: center;
  padding: 2.5rem 1.5rem;
}

.chat-header-left {
  display: flex;
  align-items: center;
  gap: 1rem;
  min-width: 0;
  flex: 1;
}

.chat-profile-link {
  width: auto;
  padding: 0;
  border: 0;
  background: transparent;
  color: inherit;
  text-align: left;
  cursor: pointer;
  border-radius: 16px;
}

.chat-profile-link:hover .chat-avatar {
  transform: translateY(-1px);
  box-shadow: 0 8px 20px color-mix(in srgb, var(--accent) 24%, transparent);
}

.chat-profile-link:hover .chat-title {
  color: var(--accent);
}

.chat-profile-link:focus-visible {
  outline: 3px solid color-mix(in srgb, var(--accent) 35%, transparent);
  outline-offset: 4px;
}

.chat-header-left > div:last-child {
  min-width: 0;
}

.chat-title {
  margin: 0;
  font-size: 1.15rem;
  font-weight: 700;
  color: var(--text);
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
  transition: color 0.2s ease;
}

.chat-subtitle {
  margin-top: 0.25rem;
  color: var(--text-muted);
  font-size: 0.95rem;
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
}

.sidebar-toggle-mobile {
  display: none;
  background: transparent;
  border: none;
  cursor: pointer;
  color: var(--text);
  padding: 0;
  width: 40px;
  height: 40px;
  border-radius: 50%;
  align-items: center;
  justify-content: center;
  flex-shrink: 0;
  position: relative;
  z-index: 99999;
  transition: background 0.2s;
}

.sidebar-toggle-mobile:hover {
  background: rgba(255, 255, 255, 0.1);
}

.sidebar-toggle-mobile svg {
  width: 20px;
  height: 20px;
  stroke: currentColor;
}

.back-button {
  display: none;
  background: transparent;
  border: none;
  cursor: pointer;
  color: var(--text);
  padding: 0;
  width: 40px;
  height: 40px;
  border-radius: 50%;
  align-items: center;
  justify-content: center;
  flex-shrink: 0;
  position: relative;
  z-index: 99999;
  transition: background 0.2s;
}

.back-button:hover {
  background: rgba(255, 255, 255, 0.1);
}

.back-button svg {
  width: 20px;
  height: 20px;
  stroke: currentColor;
}

/* ========== MESSAGES ========== */
.messages-container {
  flex: 1 1 auto;
  overflow-y: auto;
  padding: 1rem;
  display: flex;
  flex-direction: column;
  gap: 0.75rem;
  min-height: 0;
  min-width: 0;
}

.message {
  position: relative;
  display: flex;
  flex-direction: column;
  max-width: 70%;
  padding: 1rem 1.1rem;
  border-radius: 16px;
  background: var(--messenger-other);
  color: var(--text);
  border: 1px solid rgba(255, 255, 255, 0.08);
  box-shadow: 0 12px 30px rgba(0, 0, 0, 0.08);
  align-self: flex-start;
}

.message.own {
  padding-right: 3rem;
  background: var(--messenger-own);
  color: var(--text);
  border: 1px solid rgba(59, 130, 246, 0.35);
  box-shadow: 0 12px 30px rgba(59, 130, 246, 0.12);
  align-self: flex-end;
}

.message p {
  margin: 0;
  word-wrap: break-word;
}

.message-delete-button {
  position: absolute;
  top: 0.55rem;
  right: 0.55rem;
  display: grid;
  place-items: center;
  width: 1.85rem;
  height: 1.85rem;
  padding: 0;
  border: 1px solid color-mix(in srgb, var(--border) 70%, transparent);
  border-radius: 50%;
  background: color-mix(in srgb, var(--surface) 72%, transparent);
  color: var(--text-muted);
  cursor: pointer;
  opacity: 0;
  transform: translateY(-2px);
  transition: opacity 0.2s ease, transform 0.2s ease, color 0.2s ease, background 0.2s ease;
}

.message.own:hover .message-delete-button,
.message-delete-button:focus-visible {
  opacity: 1;
  transform: translateY(0);
}

.message-delete-button:hover:not(:disabled) {
  background: color-mix(in srgb, #ef4444 20%, var(--surface));
  color: #fecaca;
}

.message-delete-button:disabled {
  cursor: wait;
  opacity: 0.55;
}

.message .timestamp {
  font-size: 0.75rem;
  margin-top: 0.5rem;
  color: var(--text-muted);
}

/* ========== MESSAGE COMPOSER ========== */
.message-composer {
  display: flex;
  flex-direction: column;
  gap: 0.75rem;
  padding: 1rem 1.25rem 1.2rem;
  border-top: 1px solid var(--border);
  background:
    linear-gradient(180deg, color-mix(in srgb, var(--messenger-panel-strong) 82%, transparent), var(--messenger-panel-strong)),
    color-mix(in srgb, var(--surface) 92%, transparent);
}

.composer-row {
  display: grid;
  grid-template-columns: 3rem minmax(0, 1fr) auto;
  align-items: center;
  gap: 0.65rem;
  padding: 0.45rem;
  border: 1px solid color-mix(in srgb, var(--border) 78%, transparent);
  border-radius: 22px;
  background: color-mix(in srgb, var(--messenger-control) 88%, transparent);
  box-shadow: inset 0 1px 0 rgba(255, 255, 255, 0.04), 0 12px 30px rgba(2, 6, 23, 0.12);
  transition: border-color 0.2s ease, box-shadow 0.2s ease, background 0.2s ease;
}

.composer-row:focus-within {
  border-color: color-mix(in srgb, var(--accent) 70%, var(--border));
  box-shadow: 0 0 0 3px color-mix(in srgb, var(--accent) 16%, transparent), 0 16px 36px rgba(2, 6, 23, 0.18);
}

.composer-row input {
  min-width: 0;
  width: 100%;
  min-height: 2.8rem;
  padding: 0 0.35rem;
  border: 0;
  outline: 0;
  background: transparent;
  color: var(--text);
  font: inherit;
  font-size: 1rem;
}

.composer-row input::placeholder {
  color: color-mix(in srgb, var(--text-muted) 78%, transparent);
}

.composer-icon-button,
.composer-send-button {
  border: 0;
  cursor: pointer;
  transition: transform 0.18s ease, background 0.18s ease, color 0.18s ease, opacity 0.18s ease;
}

.composer-icon-button {
  display: grid;
  place-items: center;
  width: 2.75rem;
  height: 2.75rem;
  border-radius: 16px;
  background: color-mix(in srgb, var(--surface-light) 88%, transparent);
  color: var(--text-muted);
}

.composer-icon-button:hover {
  transform: translateY(-1px);
  background: color-mix(in srgb, var(--accent) 18%, var(--surface-light));
  color: var(--text);
}

.composer-send-button {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  gap: 0.45rem;
  min-width: 9.5rem;
  min-height: 2.8rem;
  padding: 0 1rem 0 1.15rem;
  border-radius: 16px;
  background: var(--accent);
  color: var(--bg);
  font-weight: 800;
  box-shadow: 0 10px 24px color-mix(in srgb, var(--accent) 26%, transparent);
}

.composer-send-button:hover:not(:disabled) {
  transform: translateY(-1px);
  box-shadow: 0 14px 30px color-mix(in srgb, var(--accent) 34%, transparent);
}

.composer-send-button:disabled {
  cursor: not-allowed;
  opacity: 0.52;
  box-shadow: none;
}

.message-composer .attachment-preview {
  display: flex;
  flex-wrap: wrap;
  gap: 0.5rem;
}

.attachment-item {
  display: inline-flex;
  align-items: center;
  gap: 0.5rem;
  max-width: 100%;
  padding: 0.5rem 0.75rem;
  border-radius: 999px;
  background: var(--surface-light);
  color: var(--text);
  font-size: 0.9rem;
}

.attachment-item span {
  min-width: 0;
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
}

.file-preview {
  width: 40px;
  height: 40px;
  object-fit: cover;
  border-radius: 12px;
  border: 1px solid var(--border);
}

.remove-attachment {
  background: transparent;
  border: none;
  color: var(--text-muted);
  font-size: 1.1rem;
  line-height: 1;
  cursor: pointer;
}

/* ========== DELETE MESSAGE MODAL ========== */
.delete-message-overlay {
  position: fixed;
  inset: 0;
  z-index: 10020;
  display: grid;
  place-items: center;
  padding: 1rem;
  background: rgba(2, 6, 23, 0.58);
  backdrop-filter: blur(12px);
  -webkit-backdrop-filter: blur(12px);
}

.delete-message-modal {
  position: relative;
  width: min(100%, 420px);
  padding: 1.5rem;
  border: 1px solid var(--border);
  border-radius: 18px;
  background: var(--surface);
  color: var(--text);
  box-shadow: 0 24px 70px rgba(0, 0, 0, 0.35);
}

.delete-message-close {
  position: absolute;
  top: 0.85rem;
  right: 0.85rem;
  display: grid;
  place-items: center;
  width: 2rem;
  height: 2rem;
  border: 1px solid var(--border);
  border-radius: 50%;
  background: var(--surface-light);
  color: var(--text-muted);
  cursor: pointer;
}

.delete-message-close:hover:not(:disabled) {
  color: var(--text);
  background: var(--surface-strong);
}

.delete-message-modal h3 {
  margin: 0 2.5rem 0.55rem 0;
  font-size: 1.25rem;
}

.delete-message-modal p {
  margin: 0;
  color: var(--text-muted);
  line-height: 1.5;
}

.delete-message-preview {
  max-height: 7rem;
  margin-top: 1rem;
  padding: 0.85rem 1rem;
  overflow: auto;
  border: 1px solid var(--border);
  border-radius: 14px;
  background: var(--surface-light);
  color: var(--text);
  word-break: break-word;
  line-height: 1.45;
}

.delete-message-actions {
  display: flex;
  justify-content: flex-end;
  gap: 0.75rem;
  margin-top: 1.25rem;
}

.delete-message-actions button {
  min-width: 108px;
  min-height: 42px;
  padding: 0.75rem 1rem;
  border-radius: 12px;
  font-weight: 700;
  cursor: pointer;
}

.delete-message-actions button:disabled,
.delete-message-close:disabled {
  cursor: wait;
  opacity: 0.6;
}

.delete-message-cancel {
  border: 1px solid var(--border);
  background: var(--surface-light);
  color: var(--text);
}

.delete-message-confirm {
  border: 1px solid color-mix(in srgb, #ef4444 50%, var(--border));
  background: #ef4444;
  color: #fff;
}

.delete-message-confirm:hover:not(:disabled) {
  background: #dc2626;
}

.message-attachment {
  display: flex;
  flex-direction: column;
  gap: 0.5rem;
  min-width: 0;
  max-width: 100%;
  padding: 0.75rem;
  border-radius: 20px;
  background: var(--surface-light);
}

.attachment-image-button {
  border: none;
  padding: 0;
  background: transparent;
  cursor: pointer;
  display: inline-block;
  max-width: 320px;
}

.attachment-image {
  width: 100%;
  border-radius: 18px;
  object-fit: cover;
  border: 1px solid var(--border);
  box-shadow: 0 20px 35px rgba(15, 23, 42, 0.14);
}

.attachment-file a {
  min-width: 0;
  max-width: 100%;
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
  color: var(--accent);
  text-decoration: none;
  font-weight: 600;
}

/* ========== IMAGE VIEWER ========== */
.image-viewer-overlay {
  position: fixed;
  inset: 0;
  background: rgba(0, 0, 0, 0.45);
  backdrop-filter: blur(12px);
  -webkit-backdrop-filter: blur(12px);
  display: flex;
  justify-content: center;
  align-items: center;
  z-index: 10000;
  padding: 1rem;
}

.image-viewer-box {
  position: relative;
  width: min(90vw, 1000px);
  max-height: 90vh;
  background: var(--surface);
  border-radius: 16px;
  overflow: hidden;
  display: flex;
  flex-direction: column;
  align-items: center;
  box-shadow: var(--shadow);
}

.image-viewer-close {
  position: absolute;
  top: 1rem;
  right: 1rem;
  border: none;
  background: rgba(15, 23, 42, 0.82);
  color: #fff;
  font-size: 1.5rem;
  width: 2.5rem;
  height: 2.5rem;
  border-radius: 50%;
  cursor: pointer;
  box-shadow: 0 10px 30px rgba(15, 23, 42, 0.28);
}

.image-viewer-download {
  position: absolute;
  top: 1rem;
  right: 4.5rem;
  width: 2.5rem;
  height: 2.5rem;
  display: inline-flex;
  align-items: center;
  justify-content: center;
  border-radius: 50%;
  background: rgba(15, 23, 42, 0.82);
  border: 1px solid rgba(255, 255, 255, 0.22);
  text-decoration: none;
  box-shadow: 0 10px 30px rgba(15, 23, 42, 0.28);
}

.image-viewer-close:hover,
.image-viewer-download:hover {
  background: rgba(15, 23, 42, 0.96);
}

.image-viewer-download img {
  width: 18px;
  height: 18px;
}

.image-viewer-image {
  max-width: 100%;
  max-height: calc(90vh - 140px);
  width: auto;
  object-fit: contain;
  margin-top: 3rem;
}

.image-viewer-footer {
  display: flex;
  align-items: center;
  justify-content: center;
  gap: 1rem;
  margin: 1rem 0 0.5rem;
}

.viewer-nav {
  border: 1px solid var(--border);
  background: var(--surface-light);
  color: var(--text);
  width: 44px;
  height: 44px;
  padding: 0;
  border-radius: 50%;
  cursor: pointer;
  display: inline-flex;
  align-items: center;
  justify-content: center;
  font-size: 1.2rem;
  line-height: 1;
  position: absolute;
  top: 50%;
  transform: translateY(-50%);
}

.viewer-nav-left {
  left: 1rem;
}

.viewer-nav-right {
  right: 1rem;
}

.viewer-nav:disabled {
  opacity: 0.4;
  cursor: not-allowed;
}

.viewer-counter {
  color: var(--text);
  font-weight: 600;
}

.attachment-file {
  display: flex;
  align-items: center;
  gap: 0.5rem;
  min-width: 0;
  max-width: 100%;
}

.attachment-icon {
  font-size: 1.2rem;
}

.hidden-input {
  position: absolute;
  left: -9999px;
  top: -9999px;
  width: 1px;
  height: 1px;
  opacity: 0;
  overflow: hidden;
}

/* ========== MOBILE OVERLAY ========== */
.mobile-overlay {
  display: none;
}

/* ========== MOBILE CHATS VIEW ========== */
.filter-header-mobile {
  display: none;
  padding: 1rem;
  background: var(--surface-light);
  border-bottom: 1px solid var(--border);
}

.filter-buttons-mobile {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(0, 1fr));
  gap: 0.5rem;
}

.filter-button-mobile {
  width: 100%;
  min-height: 2.8rem;
  padding: 0.7rem 0.6rem;
  border: 1px solid var(--border);
  border-radius: 12px;
  background: var(--surface-light);
  color: var(--text);
  cursor: pointer;
  transition: all 0.25s ease;
  font-weight: 600;
  font-size: 0.85rem;
  text-align: center;
  line-height: 1.25;
  white-space: normal;
  overflow: visible;
  text-overflow: clip;
  display: flex;
  align-items: center;
  justify-content: center;
}

.filter-button-mobile:hover {
  transform: translateY(-1px);
  background: var(--surface-strong);
}

.filter-button-mobile.active {
  background: var(--accent);
  border-color: transparent;
  color: var(--bg);
  box-shadow: 0 2px 8px rgba(102, 126, 234, 0.3);
}

.mobile-chats-view {
  display: none;
  flex-direction: column;
  min-height: 0;
  border-radius: 32px;
  background: var(--surface);
  border: 1px solid var(--border);
  box-shadow: var(--shadow);
  backdrop-filter: blur(20px);
  overflow: hidden;
  height: 100%;
}

.mobile-search {
  padding: 0.8rem 1rem;
  background: var(--surface-light);
  border-bottom: 1px solid var(--border);
}

.mobile-search input {
  width: 100%;
  padding: 0.85rem 0.9rem;
  border: 1px solid var(--border);
  border-radius: 20px;
  background: var(--bg);
  color: var(--text);
  font-size: 0.9rem;
}

.mobile-search input::placeholder {
  color: rgba(71, 85, 105, 0.72);
}

.mobile-chats-list {
  flex: 1;
  overflow-y: auto;
  display: flex;
  flex-direction: column;
  gap: 0.75rem;
  padding: 0.75rem;
  min-height: 0;
}

.mobile-chat-item {
  display: flex;
  gap: 1rem;
  padding: 1rem;
  border-radius: 20px;
  background: var(--surface-light);
  cursor: pointer;
  transition: background 0.2s, transform 0.2s;
}

.mobile-chat-item:hover {
  background: var(--surface-strong);
  transform: translateX(4px);
}

/* ========== ANIMATIONS ========== */
@keyframes fadeIn {
  from { opacity: 0; }
  to { opacity: 1; }
}

@keyframes slideInFromRight {
  from { transform: translateX(100%); opacity: 0; }
  to { transform: translateX(0); opacity: 1; }
}

/* ========== TABLET (1024px) ========== */
@media (max-width: 1024px) {
  .messenger-wrapper {
    grid-template-columns: 260px minmax(0, 1fr);
    gap: 1rem;
    height: calc(100vh - 5rem);
    max-height: calc(100vh - 5rem);
  }

  .sidebar-panel {
    padding: 1.2rem;
    border-radius: 24px;
  }

  .sidebar-title {
    font-size: 1.3rem;
  }

  .sidebar-search input {
    max-width: 100%;
    padding: 0.9rem 1rem;
    font-size: 0.95rem;
  }

  .filter-buttons {
    gap: 0.6rem;
  }

  .filter-button {
    padding: 0.8rem 0.7rem;
    font-size: 0.85rem;
    border-radius: 14px;
  }

  .chat-item {
    padding: 0.9rem;
    gap: 0.8rem;
  }

  .chat-avatar {
    width: 40px;
    height: 40px;
  }

  .chat-info h3 {
    font-size: 0.9rem;
  }

  .chat-info p {
    font-size: 0.8rem;
  }

  .chat-panel {
    border-radius: 28px;
  }

  .chat-header {
    padding: 1.2rem 1.3rem;
  }

  .chat-title {
    font-size: 1.05rem;
  }

  .chat-subtitle {
    font-size: 0.9rem;
  }

  .message {
    max-width: 75%;
    padding: 0.9rem 1rem;
  }

  .message-composer {
    padding: 0.9rem 1.1rem 1.1rem;
  }

  .composer-row input {
    font-size: 0.95rem;
  }

  .composer-send-button {
    min-width: 8.6rem;
  }
}

/* ========== MOBILE (768px) ========== */
@media (max-width: 768px) {
  .messenger {
    padding: 0;
  }

  .messenger-wrapper {
    grid-template-columns: 1fr;
    gap: 0;
    height: calc(100dvh - 72px);
    max-height: calc(100dvh - 72px);
    border-radius: 0;
  }

  .sidebar-panel {
    position: relative;
    inset: auto;
    width: 100%;
    max-width: none;
    height: 100%;
    border-radius: 0;
    padding: 1rem;
    z-index: 1;
    display: flex;
    box-shadow: none;
    overflow: hidden;
    transform: none;
  }

  .sidebar-panel.is-hidden-mobile {
    display: none;
  }

  .mobile-overlay {
    display: none;
  }

  .chat-view {
    position: relative;
    flex: 1;
    min-height: 0;
    height: 100%;
    display: none;
  }

  .chat-view.has-selected-chat {
    display: flex;
  }

  .mobile-chats-view {
    display: none;
  }

  .chat-panel {
    position: relative;
    inset: auto;
    z-index: 1;
    height: 100%;
    max-height: none;
    border-radius: 0;
    background: var(--messenger-panel);
    animation: slideInFromRight 0.3s ease-out;
  }

  .sidebar-toggle-mobile {
    display: flex;
  }

  .back-button {
    display: flex;
  }

  .filter-button {
    padding: 0.75rem 0.6rem;
    font-size: 0.8rem;
    border-radius: 12px;
  }

  .filter-header-mobile {
    display: none;
  }

  .filter-buttons-mobile {
    grid-template-columns: repeat(2, 1fr);
    gap: 0.5rem;
  }

  .filter-button-mobile {
    padding: 0.7rem 0.6rem;
    font-size: 0.8rem;
    border-radius: 10px;
  }

  .chat-header {
    padding: 1rem 1.1rem;
    gap: 0.8rem;
  }

  .chat-header-left {
    gap: 0.8rem;
    min-width: 0;
  }

  .chat-title {
    font-size: 0.95rem;
  }

  .chat-subtitle {
    font-size: 0.8rem;
  }

  .messages-container {
    padding: 0.8rem;
    gap: 0.6rem;
  }

  .message {
    max-width: 85%;
    padding: 0.8rem 1rem;
    border-radius: 18px;
    font-size: 0.95rem;
  }

  .message.own {
    padding-right: 2.85rem;
  }

  .message-delete-button {
    opacity: 1;
    transform: none;
  }

  .message .timestamp {
    font-size: 0.7rem;
    margin-top: 0.4rem;
  }

  .message-composer {
    padding: 0.8rem 1rem 1rem;
    gap: 0.65rem;
  }

  .composer-row {
    grid-template-columns: 2.65rem minmax(0, 1fr) 2.9rem;
    gap: 0.45rem;
    padding: 0.35rem;
    border-radius: 18px;
  }

  .composer-icon-button,
  .composer-send-button {
    width: 2.55rem;
    height: 2.55rem;
    min-width: 2.55rem;
    min-height: 2.55rem;
    border-radius: 14px;
    padding: 0;
  }

  .composer-send-button span {
    display: none;
  }

  .composer-row input {
    min-height: 2.55rem;
    font-size: 0.9rem;
  }

  .attachment-item {
    padding: 0.45rem 0.65rem;
    font-size: 0.85rem;
    gap: 0.4rem;
  }

  .file-preview {
    width: 36px;
    height: 36px;
  }

  .message-attachment {
    padding: 0.65rem;
    border-radius: 16px;
  }

  .attachment-image {
    max-width: 250px;
    border-radius: 14px;
  }

  .viewer-nav {
    width: 40px;
    height: 40px;
    font-size: 1.1rem;
  }

  .image-viewer-close {
    width: 2.2rem;
    height: 2.2rem;
    font-size: 1.3rem;
    top: 0.8rem;
    right: 0.8rem;
  }

  .image-viewer-download {
    width: 2.2rem;
    height: 2.2rem;
    top: 0.8rem;
    right: 3.4rem;
  }

  .image-viewer-image {
    max-height: calc(80vh - 120px);
    margin-top: 2.5rem;
  }
}

/* ========== SMALL MOBILE (480px) ========== */
@media (max-width: 480px) {
  .messenger-wrapper {
    height: calc(100dvh - 64px);
    max-height: calc(100dvh - 64px);
  }

  .sidebar-panel {
    width: 100%;
    max-width: none;
    padding: 0.85rem;
  }

  .chat-panel {
    height: 100%;
  }

  .back-button {
    display: flex;
  }

  .sidebar-title {
    font-size: 0.95rem;
  }

  .sidebar-search input {
    padding: 0.75rem 0.85rem;
    font-size: 0.85rem;
    max-width: 100%;
    border-radius: 20px;
  }

  .filter-buttons {
    gap: 0.4rem;
  }

  .filter-button {
    padding: 0.7rem 0.5rem;
    font-size: 0.75rem;
    border-radius: 10px;
  }

  .filter-header-mobile {
    display: none;
  }

  .filter-buttons-mobile {
    gap: 0.4rem;
  }

  .filter-button-mobile {
    padding: 0.65rem 0.5rem;
    font-size: 0.75rem;
    border-radius: 8px;
  }

  .chat-item {
    padding: 0.7rem;
    gap: 0.6rem;
    border-radius: 14px;
  }

  .chat-avatar {
    width: 36px;
    height: 36px;
    font-size: 0.85rem;
  }

  .chat-info h3 {
    font-size: 0.8rem;
  }

  .chat-info p {
    font-size: 0.7rem;
  }

  .mobile-search {
    padding: 0.75rem 0.9rem;
  }

  .mobile-search input {
    padding: 0.8rem 0.85rem;
    font-size: 0.85rem;
    border-radius: 18px;
  }

  .mobile-chats-list {
    padding: 0.6rem;
  }

  .mobile-chat-item {
    padding: 0.9rem;
    gap: 0.9rem;
    border-radius: 16px;
  }

  .chat-header {
    padding: 0.9rem 1rem;
    gap: 0.6rem;
  }

  .chat-header-left {
    gap: 0.6rem;
  }

  .chat-title {
    font-size: 0.9rem;
  }

  .chat-subtitle {
    font-size: 0.75rem;
  }

  .messages-container {
    padding: 0.6rem;
    gap: 0.5rem;
  }

  .message {
    max-width: 90%;
    padding: 0.7rem 0.9rem;
    border-radius: 16px;
    font-size: 0.9rem;
  }

  .message.own {
    padding-right: 2.75rem;
  }

  .message .timestamp {
    font-size: 0.65rem;
  }

  .message-composer {
    padding: 0.7rem 0.9rem 0.9rem;
    gap: 0.55rem;
  }

  .composer-row {
    grid-template-columns: 2.45rem minmax(0, 1fr) 2.65rem;
    border-radius: 16px;
  }

  .composer-icon-button,
  .composer-send-button {
    width: 2.35rem;
    height: 2.35rem;
    min-width: 2.35rem;
    min-height: 2.35rem;
    border-radius: 12px;
  }

  .composer-row input {
    min-height: 2.35rem;
    font-size: 0.85rem;
  }

  .attachment-preview {
    gap: 0.4rem;
  }

  .attachment-item {
    padding: 0.4rem 0.6rem;
    font-size: 0.8rem;
    gap: 0.35rem;
    border-radius: 8px;
  }

  .file-preview {
    width: 32px;
    height: 32px;
    border-radius: 8px;
  }

  .message-attachment {
    padding: 0.6rem;
    border-radius: 14px;
  }

  .attachment-image {
    max-width: 200px;
    border-radius: 12px;
  }

  .attachment-image-button {
    max-width: 200px;
  }

  .viewer-nav {
    width: 36px;
    height: 36px;
    font-size: 1rem;
  }

  .viewer-counter {
    font-size: 0.85rem;
  }

  .image-viewer-close {
    width: 2rem;
    height: 2rem;
    font-size: 1.2rem;
  }

  .image-viewer-download {
    width: 2rem;
    height: 2rem;
  }
}

/* ========== VERY SMALL (360px) ========== */
@media (max-width: 360px) {
  .filter-buttons {
    grid-template-columns: 1fr;
  }
}

/* ========== LANDSCAPE ========== */
@media (max-height: 600px) and (orientation: landscape) {
  .messenger-wrapper {
    height: 100vh;
    max-height: 100vh;
  }

  .sidebar-panel {
    padding: 0.8rem;
  }

  .chat-header {
    padding: 0.8rem 1rem;
  }

  .messages-container {
    padding: 0.5rem;
  }

  .message-composer {
    padding: 0.55rem 0.75rem 0.75rem;
  }
}
</style>
