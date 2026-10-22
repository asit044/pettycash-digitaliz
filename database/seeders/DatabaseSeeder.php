<?php

namespace Database\Seeders;

use App\Models\BudgetCode;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database.
     *
     * Uses plain inserts (no factories) so it also runs on a production
     * server installed with `composer install --no-dev`, where Faker is
     * absent. Safe to re-run: existing rows are left untouched.
     */
    public function run(): void
    {
        foreach ([
            ['Admin Digitaliz', 'admin@digitaliz.id', 'admin', '6281234567801'],
            ['Finance Digitaliz', 'finance@digitaliz.id', 'finance', '6281234567802'],
            ['Hengki (Head of Digitaliz)', 'hengki@digitaliz.id', 'head', '6281234567803'],
        ] as [$name, $email, $role, $phone]) {
            User::query()->firstOrCreate(['email' => $email], [
                'name' => $name,
                'role' => $role,
                'phone' => $phone,
                'password' => 'password',
                'email_verified_at' => now(),
            ]);
        }

        foreach ([
            ['OPR-001', 'Operasional & Umum'],
            ['MKT-001', 'Marketing'],
            ['ICT-001', 'ICT & Perangkat'],
            ['HRD-001', 'HR & Pengembangan'],
            ['LOG-001', 'Logistik & Transport'],
        ] as [$code, $description]) {
            BudgetCode::query()->firstOrCreate(['code' => $code], ['description' => $description, 'is_active' => true]);
        }

        Setting::get('signer_name') ?? Setting::set('signer_name', 'Hengki');
        Setting::get('signer_title') ?? Setting::set('signer_title', 'Head of Digitaliz');
        Setting::get('company_name') ?? Setting::set('company_name', 'Digitaliz');
    }
}
