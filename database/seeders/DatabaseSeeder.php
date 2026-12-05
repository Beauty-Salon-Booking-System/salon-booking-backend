<?php

namespace Database\Seeders;

use App\Models\Customer;
use App\Models\Service;
use App\Models\Stylist;
use App\Models\User;
use App\Models\WorkingHour;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        // Admin
        User::create([
            'full_name' => 'Admin',
            'email' => 'admin@salon.test',
            'phone' => '012000001',
            'password' => 'password',
            'role' => 'admin',
            'is_active' => true,
        ]);

        // Receptionist
        User::create([
            'full_name' => 'Receptionist',
            'email' => 'receptionist@salon.test',
            'phone' => '012000002',
            'password' => 'password',
            'role' => 'receptionist',
            'is_active' => true,
        ]);

        // Sample Services
        $haircut = Service::create([
            'service_name' => 'Haircut',
            'description' => 'Cut and style',
            'duration' => 60,
            'price' => 15.00,
            'is_active' => true,
        ]);

        $coloring = Service::create([
            'service_name' => 'Hair Coloring',
            'description' => 'Full hair color treatment',
            'duration' => 120,
            'price' => 45.00,
            'is_active' => true,
        ]);

        // Sample Stylist
        $stylistUser = User::create([
            'full_name' => 'Lyna',
            'email' => 'lyna@salon.test',
            'phone' => '012888999',
            'password' => 'password',
            'role' => 'stylist',
            'is_active' => true,
        ]);

        $stylist = Stylist::create([
            'user_id' => $stylistUser->user_id,
            'full_name' => 'Lyna',
            'phone' => '012888999',
            'email' => 'lyna@salon.test',
            'skills' => 'Haircut, Coloring',
            'bio' => '5 years experience',
            'is_active' => true,
        ]);

        $stylist->services()->attach([$haircut->service_id, $coloring->service_id]);

        // Working Hours (Sunday = off, Mon-Sat = 09:00 - 17:00)
        for ($day = 0; $day <= 6; $day++) {
            WorkingHour::create([
                'stylist_id' => $stylist->stylist_id,
                'day_of_week' => $day,
                'start_time' => $day === 0 ? '00:00' : '09:00',
                'end_time' => $day === 0 ? '00:00' : '17:00',
                'is_day_off' => $day === 0,
            ]);
        }

        // Sample Customer
        $custUser = User::create([
            'full_name' => 'Sok Dara',
            'email' => 'dara@example.com',
            'phone' => '012345678',
            'password' => 'password',
            'role' => 'customer',
            'is_active' => true,
        ]);

        Customer::create([
            'user_id' => $custUser->user_id,
            'full_name' => 'Sok Dara',
            'phone' => '012345678',
            'email' => 'dara@example.com',
            'address' => 'Phnom Penh',
        ]);
    }
}
