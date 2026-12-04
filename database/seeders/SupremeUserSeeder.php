<?php

namespace Database\Seeders;

use App\Models\SupremeUser;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class SupremeUserSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $admins = [
            [
                'supreme_name'     => 'Super Owner MantaPOS',
                'supreme_email'    => 'owner@mantapos.id',
                'supreme_password' => Hash::make('mantap123'),
                'supreme_id'       => 'SPM-001',
            ],
            [
                'supreme_name'     => 'Adnan Supreme Ops',
                'supreme_email'    => 'adnan.supreme@mantapos.id',
                'supreme_password' => Hash::make('mantap123'),
                'supreme_id'       => 'SPM-002',
            ],
        ];

        foreach ($admins as $admin) {
            SupremeUser::updateOrCreate(
                ['supreme_email' => $admin['supreme_email']],
                $admin
            );
        }
    }
}
