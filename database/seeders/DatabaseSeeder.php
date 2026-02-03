<?php

namespace Database\Seeders;

use App\Models\Profile;
use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        // User::factory(10)->create();

        // User::factory()->create([
        //     'name' => 'Test User',
        //     'email' => 'test@example.com',
        // ]);

        $admin = User::create([
            'full_name' => 'Admin',
            'email' => 'admin@gmail.com',
            'email_verified_at' => now(),
            'password' => bcrypt('12345678'),
            'role' => 'ADMIN',
            'status' => 'Active',
        ]);

        Profile::create([
            'user_id' => $admin->id,
        ]);

        $user_one = User::create([
            'full_name' => 'User one',
            'email' => 'user.one@gmail.com',
            'email_verified_at' => now(),
            'password' => bcrypt('12345678'),
            'role' => 'USER',
            'status' => 'Active',
        ]);

        Profile::create([
            'user_id' => $user_one->id,
        ]);

        $user_two = User::create([
            'full_name' => 'User two',
            'email' => 'user.two@gmail.com',
            'email_verified_at' => now(),
            'password' => bcrypt('12345678'),
            'role' => 'USER',
            'status' => 'Active',
        ]);

        Profile::create([
            'user_id' => $user_two->id,
        ]);
    }
}
