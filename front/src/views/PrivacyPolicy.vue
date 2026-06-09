<script setup>
import { ref, onMounted } from 'vue'

const themeMode = ref(localStorage.getItem('theme') || 'dark')

const activateTheme = (mode) => {
  document.documentElement.dataset.theme = mode
  localStorage.setItem('theme', mode)
}

onMounted(() => activateTheme(themeMode.value))
</script>

<template>
  <div class="privacy-policy-page">
    <div class="policy-container">
      <div class="policy-header">
        <h1>Политика конфиденциальности</h1>
        <p class="last-updated">Последнее обновление: 1 июня 2026 года</p>
      </div>

      <div class="policy-content">
        <section class="policy-section">
          <h2>1. Введение</h2>
          <p>
            SkillSwap — это платформа для обмена опытом и навыками между профессионалами, менторами и фрилансерами.
            Мы глубоко уважаем вашу конфиденциальность и прилагаем все усилия для защиты ваших персональных данных.
            Эта политика конфиденциальности объясняет, какие данные мы собираем, как их используем и какие права вы имеете.
          </p>
        </section>

        <section class="policy-section">
          <h2>2. Какие данные мы собираем</h2>
          <p>Мы собираем следующие категории персональных данных:</p>
          <ul>
            <li><strong>Информация об учетной записи:</strong> имя, адрес электронной почты, пароль (в зашифрованном виде), аватар профиля</li>
            <li><strong>Информация о профиле:</strong> описание о себе, опыт работы, квалификация, специальности, направления деятельности</li>
            <li><strong>Финансовая информация:</strong> баланс кошелька, история платежей, данные транзакций</li>
            <li><strong>Контент и коммуникация:</strong> сообщения, заявки на роль ментора/фрилансера, жалобы и отзывы</li>
            <li><strong>Технические данные:</strong> IP-адрес, тип браузера, операционная система, данные о посещениях</li>
            <li><strong>Данные о взаимодействии:</strong> статистика использования, история заказов, оценки и отзывы</li>
          </ul>
        </section>

       
        <section class="policy-section">
          <h2>3. Безопасность данных</h2>
          <p>
            Мы принимаем различные меры для защиты ваших персональных данных, включая:
          </p>
          <ul>
            <li>Шифрование данных при передаче (HTTPS)</li>
            <li>Защита паролей с использованием современного хеширования</li>
            <li>Ограничение доступа к персональным данным сотрудникам на основе необходимости</li>
            <li>Регулярные проверки безопасности и обновления системы</li>
            <li>Использование firewalls и систем обнаружения вторжений</li>
          </ul>
          <p>
            Однако, несмотря на наши усилия, ни один метод передачи данных через интернет не является 100% безопасным.
            Мы не можем гарантировать абсолютную безопасность ваших данных.
          </p>
        </section>

        <section class="policy-section">
          <h2>4. Общий доступ к данным</h2>
          <p>
            Мы не продаем ваши персональные данные третьим лицам. Однако, мы можем поделиться вашей информацией в следующих случаях:
          </p>
          <ul>
            <li><strong>Другие пользователи платформы:</strong> ваш профиль (имя, описание, оценки) видны другим пользователям при просмотре вашего профиля или поиске специалистов</li>
            <li><strong>Платежные системы:</strong> данные о платежах передаются платежным системам для обработки транзакций</li>
            <li><strong>Модераторы и администраторы:</strong> для обеспечения безопасности платформы и модерации контента</li>
            <li><strong>По запросу закона:</strong> если требуется раскрытие информации для соблюдения судебного порядка</li>
            <li><strong>Поставщики услуг:</strong> компании, которые помогают нам предоставлять услуги (хостинг, аналитика, поддержка)</li>
          </ul>
        </section>

        <section class="policy-section">
          <h2>5. Ваши права</h2>
          <p>
            В соответствии с применимыми законами о защите данных, вы имеете следующие права:
          </p>
          <ul>
            <li><strong>Право на доступ:</strong> вы можете запросить копию ваших персональных данных</li>
            <li><strong>Право на исправление:</strong> вы можете исправить неточные данные в вашем профиле</li>
            <li><strong>Право на удаление:</strong> вы можете запросить удаление ваших данных (с соблюдением законодательства)</li>
            <li><strong>Право на переносимость:</strong> вы можете запросить передачу ваших данных в другом формате</li>
            <li><strong>Право на отказ:</strong> вы можете отказаться от маркетинговых коммуникаций</li>
            <li><strong>Право на ограничение обработки:</strong> вы можете запросить ограничение обработки ваших данных</li>
          </ul>
          <p>
            Для осуществления любого из этих прав, пожалуйста, свяжитесь с нами по адресу электронной почты, указанному ниже.
          </p>
        </section>

        <section class="policy-section">
          <h2>6. Хранение данных</h2>
          <p>
            Мы храним ваши персональные данные в течение всего времени, пока вы являетесь активным пользователем платформы.
            После удаления учетной записи, мы можем сохранять определенные данные в соответствии с требованиями закона и для целей соответствия.
          </p>
        </section>

        <section class="policy-section">
          <h2>7. Изменения политики конфиденциальности</h2>
          <p>
            Мы можем обновлять эту политику конфиденциальности время от времени в соответствии с изменением законодательства
            или нашей практики. Мы уведомим вас о любых существенных изменениях путем публикации обновленной политики на нашей платформе.
            Ваше дальнейшее использование платформы означает принятие новой политики.
          </p>
        </section>

        <section class="policy-section final-note">
          <p>
            Спасибо за доверие к платформе SkillSwap. Мы стремимся обеспечить вам безопасное и конфиденциальное пространство
            для обмена опытом и развития профессиональных навыков.
          </p>
        </section>
      </div>
    </div>
  </div>
</template>

<style scoped>
.privacy-policy-page {
  min-height: 100vh;
  background: var(--bg);
  color: var(--text);
  padding: 2rem 0;
}

.policy-container {
  max-width: 900px;
  margin: 0 auto;
  padding: 0 1.5rem;
}

.policy-header {
  text-align: center;
  margin-bottom: 3rem;
  padding-bottom: 2rem;
  border-bottom: 2px solid var(--border);
}

.policy-header h1 {
  margin: 0;
  font-size: 2.5rem;
  color: var(--text);
}

.last-updated {
  margin: 0.75rem 0 0;
  color: var(--text-muted);
  font-size: 0.95rem;
}

.policy-content {
  display: grid;
  gap: 2.5rem;
}

.policy-section {
  background: var(--surface);
  padding: 2rem;
  border-radius: 16px;
  border: 1px solid var(--border);
}

.policy-section h2 {
  margin: 0 0 1.25rem;
  font-size: 1.5rem;
  color: var(--text);
  border-bottom: 2px solid var(--accent);
  padding-bottom: 0.75rem;
}

.policy-section p {
  margin: 0 0 1rem;
  color: var(--text-muted);
  line-height: 1.8;
  font-size: 1rem;
}

.policy-section p:last-child {
  margin-bottom: 0;
}

.policy-section ul {
  margin: 0;
  padding-left: 1.5rem;
  color: var(--text-muted);
  line-height: 2;
}

.policy-section li {
  margin-bottom: 0.75rem;
}

.policy-section li strong {
  color: var(--text);
}

.policy-section a {
  color: var(--accent);
  text-decoration: none;
  transition: color 0.2s ease;
}

.policy-section a:hover {
  color: var(--accent);
  text-decoration: underline;
}

.final-note {
  text-align: center;
  background: rgba(217, 223, 231, 0.05);
  border-color: var(--accent);
}

.final-note p {
  color: var(--text);
  font-style: italic;
  font-size: 1.05rem;
}

@media (max-width: 768px) {
  .privacy-policy-page {
    padding: 1rem 0;
  }

  .policy-container {
    padding: 0 1rem;
  }

  .policy-header h1 {
    font-size: 1.75rem;
  }

  .policy-section {
    padding: 1.5rem;
  }

  .policy-section h2 {
    font-size: 1.25rem;
  }
}
</style>
