<?php

namespace Database\Seeders;

use App\Models\MentorApplication;
use App\Models\Role;
use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class FreelancerOrdersSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $freelancerRole = Role::where('name', 'freelancer')->first();
        $userRole = Role::where('name', 'user')->first();
        $mentorRole = Role::where('name', 'mentor')->first();

        // Create additional freelancers with specializations
        $specializations = [
            ['name' => 'Frontend разработчик', 'category' => 'web-development', 'categories' => ['Frontend', 'React', 'Vue', 'Angular']],
            ['name' => 'Backend разработчик', 'category' => 'web-development', 'categories' => ['Backend', 'Laravel', 'Node.js', 'Python']],
            ['name' => 'iOS разработчик', 'category' => 'mobile-development', 'categories' => ['iOS', 'Swift', 'Objective-C']],
            ['name' => 'Android разработчик', 'category' => 'mobile-development', 'categories' => ['Android', 'Kotlin', 'Java']],
            ['name' => 'UI/UX дизайнер', 'category' => 'design', 'categories' => ['UI/UX Design', 'Figma', 'Adobe XD']],
            ['name' => 'Графический дизайнер', 'category' => 'design', 'categories' => ['Graphic Design', 'Adobe Creative', 'Branding']],
            ['name' => 'Copywriter', 'category' => 'writing', 'categories' => ['Copywriting', 'Content Writing', 'Marketing']],
            ['name' => 'SEO специалист', 'category' => 'analytics', 'categories' => ['SEO', 'Analytics', 'Marketing Strategy']],
            ['name' => 'Переводчик (RU-EN)', 'category' => 'translation', 'categories' => ['Перевод', 'English', 'Russian']],
            ['name' => 'Видеограф', 'category' => 'video', 'categories' => ['Видеоматериалы', 'Монтаж', 'Создание контента']],
        ];

        $freelancers = [];
        foreach ($specializations as $index => $spec) {
            $freelancer = User::firstOrCreate(
                ['email' => "spec_freelancer_" . str_replace(' ', '_', strtolower($spec['name'])) . "@example.com"],
                [
                    'name' => $spec['name'],
                    'password' => Hash::make('password'),
                    'about' => "Специалист в области {$spec['category']}. Опытный профессионал с портфолио.",
                    'balance' => rand(1000, 5000),
                    'verified_age' => true,
                    'kyc_status' => 'approved',
                ]
            );
            
            // Assign freelancer role
            if ($freelancer->roles()->doesntExist()) {
                $freelancer->roles()->attach($freelancerRole);
            }

            // Also assign mentor role for additional visibility
            if ($mentorRole && !$freelancer->roles()->where('role_id', $mentorRole->id)->exists()) {
                $freelancer->roles()->attach($mentorRole);
            }

            // Create mentor application for the freelancer
            MentorApplication::firstOrCreate(
                ['user_id' => $freelancer->id],
                [
                    'diploma_photo' => 'diploma_freelancer_' . $index . '.jpg',
                    'categories' => $spec['categories'],
                    'experience_description' => "Более 7 лет профессионального опыта в {$spec['name']}. Готов обучать и делиться знаниями.",
                    'status' => 'approved',
                ]
            );
            
            $freelancers[$spec['category']][] = $freelancer;
        }

        // Create clients with different needs
        $clients = [];
        for ($i = 1; $i <= 10; $i++) {
            $client = User::firstOrCreate(
                ['email' => "freelance_client_{$i}@example.com"],
                [
                    'name' => "Клиент для фриланса {$i}",
                    'password' => Hash::make('password'),
                    'balance' => rand(200, 1500),
                    'verified_age' => true,
                    'kyc_status' => 'approved',
                ]
            );
            
            // Assign user role
            if ($client->roles()->doesntExist()) {
                $client->roles()->attach($userRole);
            }
            
            $clients[] = $client;
        }

        // Create freelance orders
        $orderTitles = [
            'web-development' => [
                'Создание лендинга на React',
                'Разработка REST API на Laravel',
                'Интеграция платежной системы',
                'Оптимизация производительности сайта',
            ],
            'mobile-development' => [
                'Разработка приложения для iOS',
                'Создание Android приложения',
                'Кроссплатформенное приложение на Flutter',
                'Интеграция push-уведомлений',
            ],
            'design' => [
                'Дизайн веб-интерфейса',
                'Создание фирменного стиля',
                'Дизайн мобильного приложения',
                'Создание иллюстраций',
            ],
            'writing' => [
                'Написание статей для блога',
                'Копирайтинг для сайта',
                'Техническая документация',
                'SEO-оптимизированный контент',
            ],
            'translation' => [
                'Перевод документации на английский',
                'Локализация приложения',
                'Перевод видеоконтента',
                'Техническое редактирование',
            ],
            'video' => [
                'Производство видеоролика',
                'Монтаж видео',
                'Создание интро для канала',
                'Съемка промо-видео',
            ],
        ];

        $orderStatuses = ['open', 'in_progress', 'completed'];
        $categoryIndex = 0;
        $clientIndex = 0;

        foreach ($orderTitles as $category => $titles) {
            foreach ($titles as $titleIndex => $title) {
                for ($i = 0; $i < 3; $i++) {
                    $client = $clients[$clientIndex % count($clients)];
                    $possibleFreelancers = $freelancers[$category] ?? [];
                    
                    if (!empty($possibleFreelancers)) {
                        $freelancer = $possibleFreelancers[array_rand($possibleFreelancers)];
                        $status = $orderStatuses[array_rand($orderStatuses)];

                        $orderModel = \App\Models\Order::class;
                        
                        $orderModel::firstOrCreate(
                            [
                                'title' => $title,
                                'client_id' => $client->id,
                            ],
                            [
                                'freelancer_id' => $freelancer->id,
                                'description' => "Требуется квалифицированный специалист для выполнения: {$title}. Готов к долгосрочному сотрудничеству.",
                                'direction' => $category,
                                'budget' => rand(100, 1500),
                                'deadline' => now()->addDays(rand(5, 60)),
                                'status' => $status,
                                'attachments' => json_encode([]),
                            ]
                        );
                    }

                    $clientIndex++;
                }
            }
        }
    }
}
