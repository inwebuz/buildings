<?php

namespace Database\Seeders;

use App\Enums\StaffRole;
use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Role;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        foreach (StaffRole::cases() as $role) {
            Role::findOrCreate($role->value, 'web');
        }

        if (app()->environment('local', 'testing')) {
            $this->call([DemoSeeder::class, DemoSalesSeeder::class]);
        }
    }
}
