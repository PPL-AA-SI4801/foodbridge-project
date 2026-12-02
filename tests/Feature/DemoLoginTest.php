<?php

namespace Tests\Feature;

use App\Enums\AccountStatus;
use App\Enums\Role;
use App\Http\Controllers\Auth\DemoLoginController;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\DemoUserSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Tests\TestCase;

#[RequiresPhpExtension('pdo_sqlite')]
class DemoLoginTest extends TestCase
{
    use RefreshDatabase;

    public function test_login_page_does_not_show_the_demo_account_panel(): void
    {
        $this->seed(DemoUserSeeder::class);

        $response = $this->get(route('login'));

        $response
            ->assertOk()
            ->assertSee('Alamat Email')
            ->assertSee('Kata Sandi')
            ->assertDontSee('Akses cepat akun testing')
            ->assertDontSee('donor@foodbridge.test')
            ->assertDontSee('penerima@foodbridge.test')
            ->assertDontSee('login.demo', false);
    }

    public function test_normal_login_still_authenticates_a_seeded_account(): void
    {
        $this->seed(DemoUserSeeder::class);
        $donor = User::query()->where('email', 'donor@foodbridge.test')->firstOrFail();

        $response = $this->post(route('login'), [
            'email' => $donor->email,
            'password' => 'password',
        ]);

        $response->assertRedirect(route('dashboard.donor'));
        $this->assertAuthenticatedAs($donor);
    }

    public function test_database_seeder_restores_demo_accounts_without_removing_other_users(): void
    {
        $customUser = User::factory()->create([
            'email' => 'pengguna.asli@example.test',
            'role' => Role::Penerima,
            'status_akun' => AccountStatus::Aktif,
        ]);

        $this->seed(DatabaseSeeder::class);
        $this->seed(DatabaseSeeder::class);

        $this->assertDatabaseHas('users', ['id' => $customUser->id, 'email' => $customUser->email]);
        $this->assertDatabaseHas('users', ['email' => 'donor@foodbridge.test']);
        $this->assertDatabaseHas('users', ['email' => 'penerima@foodbridge.test']);
        $this->assertDatabaseHas('users', ['email' => 'admin@foodbridge.test']);
        $this->assertSame(1, User::query()->where('email', 'donor@foodbridge.test')->count());
    }

    public function test_opening_login_page_does_not_create_demo_accounts(): void
    {
        $this->seed(DemoUserSeeder::class);
        $userCount = User::query()->count();

        $this->get(route('login'))->assertOk();

        $this->assertSame($userCount, User::query()->count());
    }

    public function test_demo_login_authenticates_a_seeded_recipient(): void
    {
        $this->seed(DemoUserSeeder::class);
        $recipient = User::query()->where('email', 'penerima@foodbridge.test')->firstOrFail();

        $response = $this->post(route('login.demo'), ['email' => $recipient->email]);

        $response->assertRedirect(route('dashboard.recipient'));
        $this->assertAuthenticatedAs($recipient);
    }

    public function test_demo_login_rejects_an_inactive_seeded_account(): void
    {
        $this->seed(DemoUserSeeder::class);

        $this->post(route('login.demo'), ['email' => 'donor-pending@foodbridge.test'])
            ->assertSessionHasErrors('email');

        $this->assertGuest();
    }

    public function test_demo_login_controller_is_disabled_outside_local_and_testing_environments(): void
    {
        $this->app['env'] = 'production';

        $this->expectException(NotFoundHttpException::class);

        (new DemoLoginController)->store(Request::create('/login/demo', 'POST', [
            'email' => 'donor@foodbridge.test',
        ]));
    }
}
