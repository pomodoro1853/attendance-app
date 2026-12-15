<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        // 勤怠はユーザーに付けるので、ユーザーを先に作る
        $this->call([
            UserSeeder::class,
            AttendanceSeeder::class,
        ]);
    }
}
