<?php

namespace Database\Seeders;

use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class RoleSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        \App\Models\Role::firstOrCreate(
            ['name' => 'user'],
            ['description' => 'Regular user']
        );

        \App\Models\Role::firstOrCreate(
            ['name' => 'mentor'],
            ['description' => 'Mentor role for teaching']
        );

        \App\Models\Role::firstOrCreate(
            ['name' => 'freelancer'],
            ['description' => 'Freelancer role for work']
        );

        \App\Models\Role::firstOrCreate(
            ['name' => 'moderator'],
            ['description' => 'Moderator role']
        );

        \App\Models\Role::firstOrCreate(
            ['name' => 'admin'],
            ['description' => 'Administrator role']
        );
    }
}
