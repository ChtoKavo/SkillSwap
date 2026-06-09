<?php

namespace Database\Seeders;

use App\Models\MentorApplication;
use App\Models\OrderA;
use App\Models\Role;
use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class OrderASeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $userRole = Role::where('name', 'user')->first();
        $mentorRole = Role::where('name', 'mentor')->first();

        // Create mentors for marketing/consulting
        $marketingMentors = [
            ['name' => 'Digital маркетинг ментор', 'categories' => ['Digital Marketing', 'SMM', 'Content Marketing']],
            ['name' => 'SEO/SEM ментор', 'categories' => ['SEO', 'SEM', 'Google Ads']],
            ['name' => 'Брендинг и стратегия', 'categories' => ['Branding', 'Strategy', 'Positioning']],
            ['name' => 'Аналитика и метрики', 'categories' => ['Analytics', 'Data Analysis', 'KPI']],
        ];

        foreach ($marketingMentors as $index => $mentorData) {
            $mentor = User::firstOrCreate(
                ['email' => "marketing_mentor_" . ($index + 1) . "@example.com"],
                [
                    'name' => $mentorData['name'],
                    'password' => Hash::make('password'),
                    'about' => "Профессиональный ментор в области маркетинга и консалтинга. Помогаю компаниям расти и развиваться.",
                    'balance' => rand(2000, 5000),
                    'verified_age' => true,
                    'kyc_status' => 'approved',
                ]
            );
            
            // Assign mentor role
            if ($mentor->roles()->doesntExist()) {
                $mentor->roles()->attach($mentorRole);
            }

            // Create mentor application with categories
            MentorApplication::firstOrCreate(
                ['user_id' => $mentor->id],
                [
                    'diploma_photo' => 'diploma_marketing_' . ($index + 1) . '.jpg',
                    'categories' => $mentorData['categories'],
                    'experience_description' => "Более 10 лет опыта в " . implode(', ', $mentorData['categories']) . ". Провел свыше 100 консультаций и обучений.",
                    'status' => 'approved',
                ]
            );
        }

        // Create clients for OrderA
        $clients = [];
        for ($i = 1; $i <= 8; $i++) {
            $user = User::firstOrCreate(
                ['email' => "order_a_client_{$i}@example.com"],
                [
                    'name' => "Заказчик OrderA {$i}",
                    'password' => Hash::make('password'),
                    'balance' => rand(200, 2000),
                    'verified_age' => true,
                    'kyc_status' => 'approved',
                ]
            );
            
            // Assign user role
            if ($user->roles()->doesntExist()) {
                $user->roles()->attach($userRole);
            }
            
            $clients[] = $user;
        }

        // Order A titles and descriptions
        $orderATitles = [
            ['title' => 'Аналитика продаж за квартал', 'description' => 'Требуется подробная аналитика продаж с графиками и прогнозами', 'direction' => 'analytics'],
            ['title' => 'Стратегия маркетинга', 'description' => 'Разработка комплексной стратегии маркетинга для онлайн-магазина', 'direction' => 'marketing'],
            ['title' => 'SEO аудит сайта', 'description' => 'Полный SEO аудит с рекомендациями по оптимизации', 'direction' => 'seo'],
            ['title' => 'Социальные сети контент', 'description' => 'Создание и размещение контента в социальные сети', 'direction' => 'social-media'],
            ['title' => 'Email-маркетинг кампания', 'description' => 'Подготовка и рассылка email-маркетинг кампании', 'direction' => 'email-marketing'],
            ['title' => 'Брендинг и позиционирование', 'description' => 'Разработка полного брендинга и позиционирования компании', 'direction' => 'branding'],
            ['title' => 'Консалтинг по бизнес-процессам', 'description' => 'Консультация и оптимизация бизнес-процессов', 'direction' => 'consulting'],
            ['title' => 'Создание PR стратегии', 'description' => 'Разработка и реализация PR стратегии', 'direction' => 'pr'],
            ['title' => 'Контент маркетинг', 'description' => 'Создание и распространение качественного контента', 'direction' => 'content-marketing'],
            ['title' => 'Исследование рынка', 'description' => 'Глубокое исследование целевого рынка и конкурентов', 'direction' => 'market-research'],
            ['title' => 'Маркетинг-аналитика', 'description' => 'Анализ маркетинговых метрик и ROI', 'direction' => 'analytics'],
            ['title' => 'Оптимизация conversion rate', 'description' => 'Улучшение процента конверсии на сайте', 'direction' => 'marketing'],
            ['title' => 'Event маркетинг', 'description' => 'Организация и маркетинг мероприятий', 'direction' => 'events'],
            ['title' => 'Customer retention стратегия', 'description' => 'Разработка стратегии удержания клиентов', 'direction' => 'consulting'],
            ['title' => 'Influencer маркетинг', 'description' => 'Поиск и работа с инфлюенсерами', 'direction' => 'social-media'],
            ['title' => 'Разработка позиционирования', 'description' => 'Стратегическое позиционирование на рынке', 'direction' => 'branding'],
            ['title' => 'Маркетинг для стартапов', 'description' => 'Полный маркетинговый план для стартапа', 'direction' => 'consulting'],
            ['title' => 'Реклама и промоция', 'description' => 'Планирование и проведение рекламных кампаний', 'direction' => 'marketing'],
            ['title' => 'Digital маркетинг', 'description' => 'Комплексная цифровая маркетинг стратегия', 'direction' => 'marketing'],
            ['title' => 'Лояльность клиентов программа', 'description' => 'Разработка программы лояльности для клиентов', 'direction' => 'consulting'],
        ];

        $orderStatuses = ['open', 'in_progress', 'completed', 'cancelled'];
        $clientIndex = 0;

        foreach ($orderATitles as $orderData) {
            $client = $clients[$clientIndex % count($clients)];
            $status = $orderStatuses[array_rand($orderStatuses)];

            OrderA::firstOrCreate(
                [
                    'title' => $orderData['title'],
                    'client_id' => $client->id,
                ],
                [
                    'description' => $orderData['description'],
                    'direction' => $orderData['direction'],
                    'budget' => rand(200, 2000),
                    'deadline' => now()->addDays(rand(10, 45)),
                    'status' => $status,
                    'attachments' => json_encode([]),
                ]
            );

            $clientIndex++;
        }

        // Create additional OrderA requests for variety
        for ($i = 0; $i < 10; $i++) {
            $client = $clients[array_rand($clients)];
            $orderData = $orderATitles[array_rand($orderATitles)];
            $status = $orderStatuses[array_rand($orderStatuses)];

            OrderA::firstOrCreate(
                [
                    'title' => $orderData['title'] . ' (Вариант ' . ($i + 1) . ')',
                    'client_id' => $client->id,
                ],
                [
                    'description' => $orderData['description'] . ' - срочный заказ',
                    'direction' => $orderData['direction'],
                    'budget' => rand(300, 1500),
                    'deadline' => now()->addDays(rand(5, 30)),
                    'status' => $status,
                    'attachments' => json_encode([]),
                ]
            );
        }
    }
}
