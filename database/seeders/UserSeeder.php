<?php

namespace Database\Seeders;

use App\Models\Barangay;
use App\Models\Role;
use App\Models\User;
use Illuminate\Database\Seeder;

class UserSeeder extends Seeder
{
    public function run(): void
    {
        $accounts = [
            ['Admin_01', ['Rosa', 'L', 'Mendez'], Role::ADMIN, User::STATUS_ACTIVE, 'admin'],
            ['Agritech_02', ['Daniel', 'B', 'Fagyan'], Role::AGRITECH, User::STATUS_ACTIVE, 'agritech'],
            ['Encoder_03', ['Liza', 'C', 'Ngalob'], Role::ENCODER, User::STATUS_ACTIVE, 'encoder'],
            ['Encoder_04', ['Mark', null, 'Palangdan'], null, User::STATUS_INACTIVE, 'encoder'],
            // The other offices in the process (panel, Dec 4): one account each, sample names.
            ['DA_01', ['Grace', 'T', 'Bangsoy'], Role::DA, User::STATUS_ACTIVE, 'da'],
            ['APCO_01', ['Victor', 'A', 'Dulawan'], Role::APCO, User::STATUS_ACTIVE, 'apco'],
            ['LGU_01', ['Helen', 'P', 'Kiwang'], Role::LGU, User::STATUS_ACTIVE, 'lgu'],
            ['Brgy_Samoki_01', ['Joseph', 'M', 'Lacwasan'], Role::BARANGAY, User::STATUS_ACTIVE, 'barangay'],
        ];
        $samoki = Barangay::where('name', 'Samoki')->value('id');

        foreach ($accounts as [$username, [$first, $middle, $last], $role, $status, $avatar]) {
            User::updateOrCreate(['username' => $username], [
                'name' => User::fullName($first, $middle, $last),   // seeders run without model events
                'first_name' => $first,
                'middle_initial' => $middle,
                'last_name' => $last,
                'password' => config('agapay.seed_password'),
                'role_id' => $role ? Role::where('slug', $role)->value('id') : null,
                'barangay_id' => $role === Role::BARANGAY ? $samoki : null,
                'status' => $status,
                'avatar' => $avatar,
            ]);
        }
    }
}
