<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database with fictional data only.
     */
    public function run(): void
    {
        User::factory()
            ->withProfile(['first_name' => 'Test', 'last_name' => 'User'])
            ->create([
                'email' => 'test@example.com',
            ]);
    }
}
