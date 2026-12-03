<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Support\Facades\Http;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class LessonPlannerTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:',
            'app.key' => 'base64:'.base64_encode(str_repeat('t', 32))]);
        foreach (['0001_01_01_000000_create_users_table.php', '2026_03_05_093953_create_permission_tables.php',
            '2026_03_05_220000_create_notifications_table.php'] as $file) {
            (require database_path('migrations/'.$file))->up();
        }
        Http::preventStrayRequests();
    }

    private function loginAs(string $role): User
    {
        Role::findOrCreate($role, 'web');
        $user = User::factory()->create();
        $user->assignRole($role);
        $this->actingAs($user);
        return $user;
    }

    public function test_guests_require_login_on_all_endpoints(): void
    {
        $this->get('/ai-lesson-planner')->assertRedirect(route('login'));
        foreach (['generate', 'generate-quiz'] as $action) {
            $this->post('/ai-lesson-planner/'.$action)->assertRedirect(route('login'));
        }
    }

    public function test_teachers_and_principal_can_open_the_planner(): void
    {
        foreach (['Teacher', 'Principal'] as $role) {
            $this->loginAs($role);
            $this->get('/ai-lesson-planner')->assertOk()->assertSee('Back to dashboard')->assertSee('AI Lesson')
                ->assertSee('id="main-sidebar"', false)->assertSee('Open navigation')
                ->assertSee('Lesson settings')->assertSee('Lesson preview')
                ->assertSee('planner-ui.css')->assertDontSee('href="'.asset('vendor/lesson-planner/planner.css').'"', false);
        }
    }

    public function test_other_roles_cannot_open_or_generate(): void
    {
        foreach (['Student', 'Admin', 'Accountant'] as $role) {
            $this->loginAs($role);
            $this->get('/ai-lesson-planner')->assertForbidden();
            foreach (['generate', 'generate-quiz'] as $action) {
                $this->postJson('/ai-lesson-planner/'.$action, [])->assertForbidden();
            }
        }
        Http::assertNothingSent();
    }

    public function test_generation_validates_and_returns_a_lesson_and_quiz(): void
    {
        $this->loginAs('Teacher');
        config(['services.gemini.api_key' => 'test-key']);
        Http::fake(['generativelanguage.googleapis.com/*' => Http::response([
            'candidates' => [['content' => ['parts' => [['text' => '<table><tr><td>Lesson</td></tr></table>']]]]],
        ])]);
        $this->postJson('/ai-lesson-planner/generate', ['plan_type' => 'single'])->assertUnprocessable();
        $this->postJson('/ai-lesson-planner/generate', $this->lesson())->assertOk()->assertJsonStructure(['lesson_plan']);
        $this->postJson('/ai-lesson-planner/generate-quiz', ['lesson_plan' => 'Lesson', 'quiz_type' => 'Mixed'])
            ->assertOk()->assertJsonStructure(['quiz']);
        Http::assertSent(fn ($request) => $request->hasHeader('x-goog-api-key', 'test-key') && !str_contains($request->url(), 'test-key'));
    }

    public function test_missing_key_and_provider_errors_do_not_expose_secrets(): void
    {
        $this->loginAs('Principal');
        config(['services.gemini.api_key' => '']);
        $this->postJson('/ai-lesson-planner/generate', $this->lesson())->assertStatus(500)->assertDontSee('RuntimeException');
        Http::assertNothingSent();
        config(['services.gemini.api_key' => 'test-secret']);
        Http::fake(['*' => Http::response(['error' => ['message' => 'test-secret']], 403)]);
        $this->postJson('/ai-lesson-planner/generate', $this->lesson())->assertStatus(500)->assertDontSee('test-secret');
    }

    public function test_pbl_and_custom_inputs_are_validated_and_sent(): void
    {
        $this->loginAs('Teacher');
        config(['services.gemini.api_key' => 'test-key']);
        Http::fake(['*' => Http::response(['candidates' => [['content' => ['parts' => [['text' => 'Plan']]]]]])]);
        $base = ['grade' => 'Class 5', 'duration' => '40 minutes', 'language' => 'Urdu'];
        $this->postJson('/ai-lesson-planner/generate', $base + ['plan_type' => 'pbl'])->assertUnprocessable();
        $this->postJson('/ai-lesson-planner/generate', $base + ['plan_type' => 'custom'])->assertUnprocessable();
        $this->postJson('/ai-lesson-planner/generate', $base + ['plan_type' => 'pbl',
            'pbl_subjects' => ['Science', 'Math'], 'pbl_theme' => 'Gardening'])->assertOk();
        $this->postJson('/ai-lesson-planner/generate', $base + ['plan_type' => 'custom',
            'custom_files' => [['name' => 'notes.txt', 'type' => 'text', 'content' => 'Teach fractions']]])->assertOk();
        $this->postJson('/ai-lesson-planner/generate', $base + ['plan_type' => 'custom',
            'custom_files' => [['name' => 'unsafe.svg', 'type' => 'image', 'mime_type' => 'image/svg+xml', 'content' => 'bad']]])
            ->assertUnprocessable();
        Http::assertSentCount(2);
    }

    public function test_teacher_password_change_requirement_applies(): void
    {
        $user = $this->loginAs('Teacher');
        $user->must_change_password = true;
        $this->get('/ai-lesson-planner')->assertRedirect(route('profile.edit'));
        $this->postJson('/ai-lesson-planner/generate', $this->lesson())->assertRedirect(route('profile.edit'));
        Http::assertNothingSent();
    }

    private function lesson(): array
    {
        return ['plan_type' => 'single', 'grade' => 'Class 5', 'subject' => 'Science', 'topic' => 'Cells',
            'duration' => '40 minutes', 'language' => 'English'];
    }
}
