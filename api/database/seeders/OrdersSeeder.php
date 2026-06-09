<?php

namespace Database\Seeders;

use App\Models\MentorApplication;
use App\Models\Order;
use App\Models\Role;
use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class OrdersSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $roles = [
            Role::where('name', 'user')->first(),
            Role::where('name', 'mentor')->first(),
            Role::where('name', 'freelancer')->first(),
            Role::where('name', 'moderator')->first(),
        ];

        // Create clients (regular users)
        $clients = [];
        for ($i = 1; $i <= 5; $i++) {
            $user = User::firstOrCreate(
                ['email' => "client{$i}@example.com"],
                [
                    'name' => "Клиент {$i}",
                    'password' => Hash::make('password'),
                    'balance' => rand(100, 1000),
                    'verified_age' => true,
                    'kyc_status' => 'approved',
                ]
            );
            
            // Assign user role
            if ($user->roles()->doesntExist()) {
                $user->roles()->attach($roles[0]);
            }
            
            $clients[] = $user;
        }

        // Create freelancers
        $freelancers = [];
        for ($i = 1; $i <= 5; $i++) {
            $user = User::firstOrCreate(
                ['email' => "freelancer{$i}@example.com"],
                [
                    'name' => "Фрилансер {$i}",
                    'password' => Hash::make('password'),
                    'balance' => rand(500, 2000),
                    'verified_age' => true,
                    'kyc_status' => 'approved',
                ]
            );
            
            // Assign freelancer role
            if ($user->roles()->doesntExist()) {
                $user->roles()->attach($roles[2]);
            }
            
            $freelancers[] = $user;
        }

        // Create mentors
        $mentors = [];
        $mentorCategories = [
            ['Frontend разработка', 'React', 'Vue'],
            ['Backend разработка', 'Laravel', 'Node.js'],
            ['Мобильная разработка', 'iOS', 'Android'],
        ];

        for ($i = 1; $i <= 3; $i++) {
            $user = User::firstOrCreate(
                ['email' => "mentor{$i}@example.com"],
                [
                    'name' => "Ментор {$i}",
                    'password' => Hash::make('password'),
                    'about' => "Опытный ментор в области программирования. Помогаю начинающим разработчикам достичь своих целей.",
                    'balance' => rand(1000, 3000),
                    'verified_age' => true,
                    'kyc_status' => 'approved',
                ]
            );
            
            // Assign mentor role
            if ($user->roles()->doesntExist()) {
                $user->roles()->attach($roles[1]);
            }

            // Create mentor application with categories
            MentorApplication::firstOrCreate(
                ['user_id' => $user->id],
                [
                    'diploma_photo' => 'diploma_' . $i . '.jpg',
                    'categories' => $mentorCategories[$i - 1],
                    'experience_description' => "Более 5 лет опыта в {$mentorCategories[$i - 1][0]}. Подготовил более 50 студентов.",
                    'status' => 'approved',
                ]
            );
            
            $mentors[] = $user;
        }

        // Create moderator
        $moderator = User::firstOrCreate(
            ['email' => 'moderator@example.com'],
            [
                'name' => 'Модератор',
                'password' => Hash::make('password'),
                'balance' => 0,
                'verified_age' => true,
                'kyc_status' => 'approved',
            ]
        );
        
        if ($moderator->roles()->doesntExist()) {
            $moderator->roles()->attach($roles[3]);
        }

        // Create orders between clients and freelancers
        $orderStatuses = ['open', 'in_progress', 'completed', 'cancelled'];
        $directions = ['web-development', 'mobile-development', 'design', 'writing', 'translation', 'analytics'];

        $clientIndex = 0;
        $freelancerIndex = 0;
        
        for ($i = 0; $i < 15; $i++) {
            $client = $clients[$clientIndex % count($clients)];
            $freelancer = $freelancers[$freelancerIndex % count($freelancers)];
            $status = $orderStatuses[array_rand($orderStatuses)];
            $direction = $directions[array_rand($directions)];

            Order::firstOrCreate(
                [
                    'title' => "Заказ {$i}: " . match ($direction) {
                        'web-development' => 'Разработка веб-сайта',
                        'mobile-development' => 'Разработка мобильного приложения',
                        'design' => 'Дизайн логотипа',
                        'writing' => 'Написание статьи',
                        'translation' => 'Перевод документа',
                        'analytics' => 'Аналитика данных',
                        default => 'Профессиональная услуга',
                    },
                ],
                [
                    'client_id' => $client->id,
                    'freelancer_id' => $freelancer->id,
                    'description' => "Описание заказа {$i}: Требуется профессионал для выполнения задачи в области {$direction}",
                    'direction' => $direction,
                    'budget' => rand(50, 500),
                    'deadline' => now()->addDays(rand(7, 30)),
                    'status' => $status,
                    'attachments' => json_encode([]),
                ]
            );

            $clientIndex++;
            $freelancerIndex++;
        }
    }
}
