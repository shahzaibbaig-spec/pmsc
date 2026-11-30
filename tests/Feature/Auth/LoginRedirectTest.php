<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class LoginRedirectTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // Run only against the disposable fixture, never the school's database.
        $this->assertSame('sqlite', config('database.default'));
        $this->assertSame(':memory:', config('database.connections.sqlite.database'));
        foreach ([
            '0001_01_01_000000_create_users_table.php',
            '2026_03_05_093953_create_permission_tables.php',
        ] as $migration) {
            (require database_path('migrations/'.$migration))->up();
        }
        Schema::table('users', function (Blueprint $table) {
            $table->boolean('must_change_password')->default(false);
        });
    }

    public static function savedDestinations(): array
    {
        return [
            'mobile removed page' => ['Teacher', '/teacher/old-dashboard', 'teacher.dashboard', true],
            'mobile deleted record' => ['Teacher', '/teacher/marks/entries/999999/edit', 'teacher.dashboard', true],
            'mobile another account' => ['Student', '/principal/dashboard', 'student.dashboard', true],
            'desktop stale destination' => ['Admin', '/admin/old-dashboard', 'admin.dashboard', false],
            'old host' => ['Principal', 'https://old-host.example/dashboard', 'principal.dashboard', true],
            'saved logout page' => ['Warden', '/logout', 'warden.dashboard', true],
        ];
    }

    #[DataProvider('savedDestinations')]
    public function test_login_discards_saved_destinations_and_uses_the_current_roles_dashboard(
        string $role,
        string $savedUrl,
        string $dashboard,
        bool $mobile,
    ): void {
        Role::create(['name' => $role, 'guard_name' => 'web']);
        $user = User::factory()->create();
        $user->assignRole($role);

        $this->withHeader('User-Agent', $mobile ? 'Mozilla/5.0 (iPhone; CPU iPhone OS 18_0 like Mac OS X)' : 'Mozilla/5.0')
            ->withSession(['url.intended' => $savedUrl])
            ->post('/login', ['email' => $user->email, 'password' => 'password'])
            ->assertRedirect(route('dashboard'))
            ->assertSessionMissing('url.intended');

        $this->assertAuthenticatedAs($user);
        $this->get('/dashboard')->assertRedirect(route($dashboard));
    }

    public function test_required_password_change_still_takes_precedence(): void
    {
        Role::create(['name' => 'Teacher', 'guard_name' => 'web']);
        $user = User::factory()->create(['must_change_password' => true]);
        $user->assignRole('Teacher');

        $this->withSession(['url.intended' => '/teacher/old-dashboard'])
            ->post('/login', ['email' => $user->email, 'password' => 'password'])
            ->assertRedirect(route('profile.edit'))
            ->assertSessionHas('force_password_change')
            ->assertSessionMissing('url.intended');

        $this->assertAuthenticatedAs($user);
    }
}
