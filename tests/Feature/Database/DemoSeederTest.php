<?php

namespace Tests\Feature\Database;

use App\Models\User;
use Database\Seeders\DemoDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use RuntimeException;
use Tests\TestCase;

class DemoSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_seeder_creates_working_demo_accounts_for_all_four_roles_and_is_idempotent(): void
    {
        config(['clinicconnect.seed_demo_password' => 'Demo#Seed12345']);
        $this->seed(DemoDataSeeder::class);
        $this->seed(DemoDataSeeder::class);   // second run must not duplicate

        $this->assertSame(4, User::count());
        $roles = User::pluck('role')->all();
        sort($roles);   // ENUM columns sort by definition order in MySQL, so sort in PHP
        $this->assertSame(['admin', 'doctor', 'patient', 'receptionist'], $roles);

        $this->post(route('login.patient'), ['email' => 'patient@example.test', 'password' => 'Demo#Seed12345'])->assertRedirect(route('dashboard'));
        $this->post(route('logout'));
        $this->post(route('login.doctor'), ['staff_id' => 'DOC-000001', 'clinic_id' => 'CLN-000001', 'password' => 'Demo#Seed12345'])->assertRedirect(route('dashboard'));
        $this->post(route('logout'));
        $this->post(route('login.receptionist'), ['staff_id' => 'REC-000001', 'clinic_id' => 'CLN-000001', 'password' => 'Demo#Seed12345'])->assertRedirect(route('dashboard'));
        $this->post(route('logout'));
        $this->post(route('login.admin'), ['email' => 'admin@example.test', 'password' => 'Demo#Seed12345'])->assertRedirect(route('dashboard'));
    }

    public function test_seeder_refuses_to_run_in_production(): void
    {
        $this->app['env'] = 'production';

        $this->expectException(RuntimeException::class);
        (new DemoDataSeeder)->run();
    }
}
