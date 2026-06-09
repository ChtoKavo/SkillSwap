<script setup>
import { ref, onMounted, watch } from 'vue'
import { formatCurrency } from '../utils/formatCurrency'
import { useAuthStore } from '../stores/auth'
import { useNotificationStore } from '../stores/notification'

const authStore = useAuthStore()
const notificationStore = useNotificationStore()

const transactions = ref([])
const loading = ref(false)
const activeTab = ref('topup') // 'topup', 'withdraw', 'history'

const topupAmount = ref('')
const withdrawAmount = ref('')
const paymentMethod = ref('card') // 'card', 'sbp'
const paymentCards = ref([])
const saveCard = ref(false)
const cardNumber = ref('')
const cardHolder = ref('')
const cardExpMonth = ref('')
const cardExpYear = ref('')
const cardCvc = ref('')
const sbpPaymentConfirmed = ref(false)

onMounted(async () => {
  await Promise.all([loadTransactions(), loadPaymentCards()])
})

const loadTransactions = async () => {
  loading.value = true
  try {
    const response = await fetch('/api/transactions', {
      headers: {
        Authorization: `Bearer ${authStore.token}`,
      },
    })

    if (response.ok) {
      transactions.value = await response.json()
    }
  } catch (error) {
    notificationStore.error('Не удалось загрузить транзакции')
  } finally {
    loading.value = false
  }
}

const loadPaymentCards = async () => {
  try {
    const response = await fetch('/api/payment-cards', {
      headers: {
        Authorization: `Bearer ${authStore.token}`,
      },
    })

    if (response.ok) {
      paymentCards.value = await response.json()
    }
  } catch (error) {
    notificationStore.error('Не удалось загрузить сохранённые карты')
  }
}

const onlyDigits = (value) => String(value || '').replace(/\D/g, '')

const formatCardNumber = () => {
  cardNumber.value = onlyDigits(cardNumber.value).slice(0, 16).replace(/(\d{4})(?=\d)/g, '$1 ')
}

const formatCardMonth = () => {
  cardExpMonth.value = onlyDigits(cardExpMonth.value).slice(0, 2)
}

const formatCardYear = () => {
  cardExpYear.value = onlyDigits(cardExpYear.value).slice(0, 4)
}

const formatCardCvc = () => {
  cardCvc.value = onlyDigits(cardCvc.value).slice(0, 4)
}

const validateCard = () => {
  const number = onlyDigits(cardNumber.value)
  const month = Number(cardExpMonth.value)
  const year = Number(cardExpYear.value)
  const cvc = onlyDigits(cardCvc.value)

  if (number.length !== 16) {
    notificationStore.error('Номер карты должен содержать ровно 16 цифр')
    return false
  }

  if (!cardHolder.value.trim()) {
    notificationStore.error('Введите имя держателя карты')
    return false
  }

  if (month < 1 || month > 12) {
    notificationStore.error('Месяц действия карты должен быть от 01 до 12')
    return false
  }

  const now = new Date()
  if (String(year).length !== 4 || year < now.getFullYear()) {
    notificationStore.error('Введите корректный год действия карты')
    return false
  }

  if (year === now.getFullYear() && month < now.getMonth() + 1) {
    notificationStore.error('Срок действия карты истёк')
    return false
  }

  if (cvc.length < 3 || cvc.length > 4) {
    notificationStore.error('CVC должен содержать 3 или 4 цифры')
    return false
  }

  return true
}

const resetCardFields = () => {
  cardNumber.value = ''
  cardHolder.value = ''
  cardExpMonth.value = ''
  cardExpYear.value = ''
  cardCvc.value = ''
  saveCard.value = false
}

const confirmSbpPayment = () => {
  const amount = Number(topupAmount.value)

  if (!Number.isFinite(amount) || amount < 1 || amount > 10000000) {
    notificationStore.error('Сначала введите сумму пополнения')
    return
  }

  sbpPaymentConfirmed.value = true
  notificationStore.success('Оплата через СБП подтверждена')
}

const handleTopup = async () => {
  const amount = Number(topupAmount.value)

  if (!Number.isFinite(amount) || amount < 1 || amount > 10000000) {
    notificationStore.error('Сумма пополнения должна быть от 1 до 10 000 000 ₽')
    return
  }

  if (paymentMethod.value === 'sbp' && !sbpPaymentConfirmed.value) {
    notificationStore.error('Сначала оплатите по QR-коду и нажмите «Я оплатил»')
    return
  }

  if (paymentMethod.value === 'card' && !validateCard()) {
    return
  }

  try {
    const payload = {
      amount: topupAmount.value,
      payment_method: paymentMethod.value,
    }

    if (paymentMethod.value === 'card') {
      payload.card_number = onlyDigits(cardNumber.value)
      payload.card_holder = cardHolder.value.trim()
      payload.card_exp_month = Number(cardExpMonth.value)
      payload.card_exp_year = Number(cardExpYear.value)
      payload.card_cvc = onlyDigits(cardCvc.value)
      payload.save_card = saveCard.value
    }

    const response = await fetch('/api/transactions/topup', {
      method: 'POST',
      headers: {
        'Content-Type': 'application/json',
        Authorization: `Bearer ${authStore.token}`,
      },
      body: JSON.stringify(payload),
    })
    const data = await response.json().catch(() => null)

    if (response.ok) {
      notificationStore.success('Баланс пополнен')
      topupAmount.value = ''
      sbpPaymentConfirmed.value = false
      resetCardFields()
      if (data?.user) {
        authStore.setUser(data.user)
      } else {
        await authStore.loadUser(true)
      }
      await Promise.all([loadTransactions(), loadPaymentCards()])
    } else {
      const message = data?.message || Object.values(data?.errors || {})?.[0]?.[0] || 'Не удалось пополнить баланс'
      notificationStore.error(message)
    }
  } catch (error) {
    notificationStore.error('Ошибка: ' + error.message)
  }
}

watch([paymentMethod, topupAmount], () => {
  sbpPaymentConfirmed.value = false
})

const handleWithdraw = async () => {
  const amount = Number(withdrawAmount.value)

  if (!Number.isFinite(amount) || amount < 1 || amount > 10000000) {
    notificationStore.error('Сумма вывода должна быть от 1 до 10 000 000 ₽')
    return
  }

  try {
    const response = await fetch('/api/transactions/withdraw', {
      method: 'POST',
      headers: {
        'Content-Type': 'application/json',
        Authorization: `Bearer ${authStore.token}`,
      },
      body: JSON.stringify({
        amount: withdrawAmount.value,
      }),
    })

    if (response.ok) {
      notificationStore.success('Запрос на вывод отправлен. Статус изменится через 20 секунд.')
      withdrawAmount.value = ''
      await authStore.loadUser(true)
      await loadTransactions()

      // Автоматическое обновление статуса через 20 секунд
      setTimeout(async () => {
        await authStore.loadUser(true)
        await loadTransactions()
        notificationStore.success('Вывод успешно завершен!')
      }, 20000)
    } else {
      notificationStore.error('Не удалось оформить вывод')
    }
  } catch (error) {
    notificationStore.error('Ошибка: ' + error.message)
  }
}

const getTransactionIcon = (type) => {
  if (type === 'top_up') return '↑'
  if (type === 'withdrawal') return '⬇'
  if (type === 'payment') return '➚'
  return '➚'
}

const transactionStatusLabels = {
  pending: 'В обработке',
  completed: 'Завершено',
  failed: 'Ошибка',
}

const getTransactionStatusLabel = (status) => transactionStatusLabels[status] || status || 'Не указан'
</script>

<template>
  <div class="payments">
    <h1>Платежи и кошелек</h1>

    <div class="tabs">
      <button :class="{ active: activeTab === 'topup' }" @click="activeTab = 'topup'">
        Пополнить
      </button>
      <button :class="{ active: activeTab === 'withdraw' }" @click="activeTab = 'withdraw'">
        Вывести
      </button>
      <button :class="{ active: activeTab === 'history' }" @click="activeTab = 'history'">
        История
      </button>
    </div>

    <div v-if="activeTab === 'topup'" class="payment-section">
      <h2>Пополнить баланс</h2>
      <div class="payment-form">
        <div class="form-group">
          <label for="amount">Сумма (₽)</label>
          <input
            id="amount"
            v-model="topupAmount"
            type="number"
            placeholder="Введите сумму"
            min="1"
            max="10000000"
            step="0.01"
          />
        </div>

        <div class="form-group">
          <label for="method">Способ оплаты</label>
          <select id="method" v-model="paymentMethod">
            <option value="card">Карта</option>
            <option value="sbp">СБП (QR-код)</option>
          </select>
        </div>

        <div v-if="paymentMethod === 'card'" class="card-form">
          <h3>Данные карты</h3>
          <div v-if="paymentCards.length" class="saved-cards">
            <div v-for="card in paymentCards" :key="card.id" class="saved-card">
              {{ card.brand || 'Карта' }} •••• {{ card.last4 }} до {{ String(card.exp_month).padStart(2, '0') }}/{{ card.exp_year }}
            </div>
          </div>
          <div class="form-group">
            <label for="card-number">Номер карты</label>
            <input
              id="card-number"
              v-model="cardNumber"
              type="text"
              inputmode="numeric"
              maxlength="19"
              placeholder="0000 0000 0000 0000"
              @input="formatCardNumber"
            />
          </div>
          <div class="form-group">
            <label for="card-holder">Имя держателя</label>
            <input
              id="card-holder"
              v-model="cardHolder"
              type="text"
              minlength="2"
              maxlength="255"
              placeholder="IVAN IVANOV"
            />
          </div>
          <div class="card-row">
            <div class="form-group">
              <label for="card-month">Месяц</label>
              <input
                id="card-month"
                v-model="cardExpMonth"
                type="text"
                inputmode="numeric"
                maxlength="2"
                placeholder="MM"
                @input="formatCardMonth"
              />
            </div>
            <div class="form-group">
              <label for="card-year">Год</label>
              <input
                id="card-year"
                v-model="cardExpYear"
                type="text"
                inputmode="numeric"
                maxlength="4"
                placeholder="YYYY"
                @input="formatCardYear"
              />
            </div>
            <div class="form-group">
              <label for="card-cvc">CVC</label>
              <input
                id="card-cvc"
                v-model="cardCvc"
                type="password"
                inputmode="numeric"
                maxlength="4"
                placeholder="123"
                @input="formatCardCvc"
              />
            </div>
          </div>
          <label class="save-card-option">
            <input v-model="saveCard" type="checkbox" />
            <span class="save-card-option__box" aria-hidden="true"></span>
            <span class="save-card-option__label">Сохранить карту для следующих платежей</span>
          </label>
          <p class="card-note">Мы сохраняем только последние 4 цифры, бренд и срок действия карты. Полный номер и CVC не сохраняются.</p>
        </div>

        <button @click="handleTopup" class="btn-submit">Пополнить</button>
      </div>

      <div v-if="paymentMethod === 'sbp'" class="qr-section">
        <h3>QR-код СБП</h3>
        <div class="qr-code-placeholder">
          <img src="/qrcod_f6ky.png" alt="QR-код для оплаты через СБП" />
        </div>
        <button
          class="btn-paid"
          :class="{ confirmed: sbpPaymentConfirmed }"
          @click="confirmSbpPayment"
        >
          {{ sbpPaymentConfirmed ? 'Оплата подтверждена' : 'Я оплатил' }}
        </button>
      </div>
    </div>

    <div v-if="activeTab === 'withdraw'" class="payment-section">
      <h2>Вывести средства</h2>
      <div class="payment-form">
        <div class="form-group">
          <label for="withdraw-amount">Сумма вывода (₽)</label>
          <input
            id="withdraw-amount"
            v-model="withdrawAmount"
            type="number"
            placeholder="Введите сумму"
            min="1"
            max="10000000"
            step="0.01"
          />
        </div>

        <div class="commission-info" v-if="withdrawAmount">
          <div class="commission-row">
            <span>Сумма вывода:</span>
            <strong>{{ $formatCurrency(Number(withdrawAmount)) }}</strong>
          </div>
          <div class="commission-row">
            <span>Комиссия (10%):</span>
            <strong style="color: var(--text-muted);">-{{ $formatCurrency(Number(withdrawAmount) * 0.1) }}</strong>
          </div>
          <div class="commission-row net-amount">
            <span>Вы получите:</span>
            <strong>{{ $formatCurrency(Number(withdrawAmount) * 0.9) }}</strong>
          </div>
        </div>
        <div v-else class="commission-info">
          <p>Комиссия платформы: 10%</p>
        </div>

        <button @click="handleWithdraw" class="btn-submit" :disabled="!withdrawAmount || Number(withdrawAmount) <= 0">Запросить вывод</button>
      </div>
    </div>

    <div v-if="activeTab === 'history'" class="payment-section">
      <h2>История транзакций</h2>

      <div v-if="loading" class="loading">Загрузка...</div>

      <div v-else class="transactions-table">
        <table>
          <thead>
            <tr>
              <th>Тип</th>
              <th>Сумма</th>
            
              <th>Статус</th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="trans in transactions" :key="trans.id">
              <td>
                <span class="type-icon">{{ getTransactionIcon(trans.type) }}</span>
              </td>
              <td>{{ $formatCurrency(trans.amount) }}</td>

              <td :class="'status-' + trans.status">{{ getTransactionStatusLabel(trans.status) }}</td>
            </tr>
          </tbody>
        </table>

        <div v-if="transactions.length === 0" class="no-transactions">
          Транзакций пока нет
        </div>
      </div>
    </div>
  </div>
</template>

<style scoped>
.payments {
  max-width: 800px;
  color: var(--text);
}

.payments h1 {
  margin-bottom: 2rem;
  color: var(--text);
}

.tabs {
  display: flex;
  gap: 0.5rem;
  margin-bottom: 2rem;
  border-bottom: 2px solid rgba(148, 163, 184, 0.18);
}

.tabs button {
  padding: 0.75rem 1.5rem;
  border: none;
  background: transparent;
  cursor: pointer;
  font-size: 1rem;
  color: var(--text-muted);
  border-bottom: 3px solid transparent;
  transition: all 0.3s;
}

.tabs button.active {
  color: var(--accent);
  border-bottom-color: var(--accent);
}

.payment-section {
  background: var(--surface);
  padding: 2rem;
  border-radius: 20px;
  box-shadow: var(--shadow);
  border: 1px solid rgba(148, 163, 184, 0.15);
}

.payment-section h2 {
  margin: 0 0 1.5rem;
  color: var(--text);
  font-size: 1.2rem;
}

.payment-form {
  margin-bottom: 2rem;
}

.form-group {
  margin-bottom: 1rem;
}

.form-group label {
  display: block;
  margin-bottom: 0.5rem;
  color: var(--text-muted);
  font-weight: 600;
}

.form-group input,
.form-group select {
  width: 100%;
  padding: 0.95rem 1rem;
  border: 1px solid var(--border);
  border-radius: 14px;
  font-size: 1rem;
  background: var(--surface-light);
  color: var(--text);
}

.form-group input:focus,
.form-group select:focus {
  outline: none;
  box-shadow: 0 0 0 3px rgba(226, 232, 240, 0.12);
  border-color: rgba(226, 232, 240, 0.35);
}

.commission-info {
  background: rgba(255, 255, 255, 0.04);
  padding: 1rem;
  border-radius: 14px;
  margin-bottom: 1rem;
}

.commission-info p {
  margin: 0.5rem 0;
  color: var(--text-muted);
  font-size: 0.95rem;
}

.commission-row {
  display: flex;
  justify-content: space-between;
  align-items: center;
  padding: 0.5rem 0;
  border-bottom: 1px solid rgba(148, 163, 184, 0.15);
  color: var(--text-muted);
  font-size: 0.95rem;
}

.commission-row:last-child {
  border-bottom: none;
}

.commission-row.net-amount {
  padding-top: 0.75rem;
  margin-top: 0.5rem;
  border-top: 1px solid rgba(148, 163, 184, 0.15);
  border-bottom: none;
  font-weight: 600;
  color: var(--accent);
  font-size: 1rem;
}

.net-amount {
  font-weight: 600;
  color: var(--accent);
}

.card-form {
  padding: 1rem;
  margin-bottom: 1rem;
  border: 1px solid var(--border);
  border-radius: 18px;
  background: rgba(255, 255, 255, 0.04);
}

.card-form h3 {
  margin: 0 0 1rem;
  font-size: 1rem;
  color: var(--text);
}

.card-row {
  display: grid;
  grid-template-columns: repeat(3, minmax(0, 1fr));
  gap: 0.75rem;
}

.saved-cards {
  display: grid;
  gap: 0.5rem;
  margin-bottom: 1rem;
}

.saved-card {
  padding: 0.75rem 0.9rem;
  border-radius: 12px;
  border: 1px solid var(--border);
  background: var(--surface-light);
  color: var(--text-muted);
  font-weight: 600;
}

.save-card-option {
  display: inline-flex;
  align-items: center;
  gap: 0.6rem;
  margin: 0.25rem 0 0.75rem;
  color: var(--text);
  font-weight: 600;
  cursor: pointer;
  user-select: none;
}

.save-card-option input {
  position: absolute;
  width: 1px;
  height: 1px;
  opacity: 0;
  pointer-events: none;
}

.save-card-option__box {
  position: relative;
  display: inline-grid;
  place-items: center;
  width: 1.15rem;
  height: 1.15rem;
  flex: 0 0 1.15rem;
  border: 1px solid rgba(148, 163, 184, 0.55);
  border-radius: 5px;
  background: var(--surface-light);
  transition: background 0.2s ease, border-color 0.2s ease, box-shadow 0.2s ease;
}

.save-card-option__box::after {
  content: "";
  width: 0.55rem;
  height: 0.32rem;
  border-left: 2px solid var(--bg);
  border-bottom: 2px solid var(--bg);
  opacity: 0;
  transform: translateY(-1px) rotate(-45deg);
  transition: opacity 0.2s ease;
}

.save-card-option input:checked + .save-card-option__box {
  border-color: transparent;
  background: var(--accent);
}

.save-card-option input:checked + .save-card-option__box::after {
  opacity: 1;
}

.save-card-option input:focus-visible + .save-card-option__box {
  box-shadow: 0 0 0 3px rgba(226, 232, 240, 0.16);
}

.save-card-option__label {
  line-height: 1.35;
}

.card-note {
  margin: 0;
  color: var(--text-muted);
  font-size: 0.85rem;
  line-height: 1.45;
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
  transition: transform 0.2s;
}

.btn-submit:hover {
  transform: translateY(-2px);
}

.qr-section {
  background: rgba(255, 255, 255, 0.04);
  padding: 2rem;
  border-radius: 20px;
  text-align: center;
}

.qr-section h3 {
  margin: 0 0 1rem;
  color: var(--text);
}

.qr-code-placeholder {
  width: 200px;
  height: 200px;
  background: #fff;
  border: 2px solid rgba(148, 163, 184, 0.18);
  border-radius: 18px;
  margin: 0 auto 1rem;
  display: flex;
  align-items: center;
  justify-content: center;
  overflow: hidden;
}

.qr-code-placeholder img {
  width: 100%;
  height: 100%;
  object-fit: contain;
}

.btn-paid {
  padding: 0.85rem 2rem;
  background: var(--surface-light);
  color: var(--text);
  border: none;
  border-radius: 14px;
  cursor: pointer;
  font-weight: 600;
  transition: transform 0.2s;
}

.btn-paid:hover {
  transform: translateY(-2px);
}

.btn-paid.confirmed {
  background: #22c55e;
  color: #fff;
}

.loading {
  text-align: center;
  padding: 2rem;
  color: var(--text-muted);
}

.transactions-table {
  overflow-x: auto;
}

table {
  width: 100%;
  border-collapse: collapse;
}

thead {
  background: rgba(255, 255, 255, 0.04);
}

th {
  padding: 1rem;
  text-align: left;
  color: var(--text-muted);
  font-weight: 600;
  border-bottom: 1px solid rgba(148, 163, 184, 0.18);
}

td {
  padding: 1rem;
  border-bottom: 1px solid rgba(148, 163, 184, 0.18);
  color: var(--text);
}

.type-icon {
  margin-right: 0.5rem;
}

.status-pending {
  color: #f59e0b;
}

.status-completed {
  color: #22c55e;
}

.status-failed {
  color: #ef4444;
}

.no-transactions {
  text-align: center;
  padding: 2rem;
  color: var(--text-muted);
}

@media (max-width: 640px) {
  .card-row {
    grid-template-columns: 1fr;
  }
}
</style>
