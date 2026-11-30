<?php
namespace Tests\Feature;

use App\Models\{TeacherAssignment, SchoolClass};
use App\Services\TeacherAssignmentService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class TeacherSubjectChangesTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame(':memory:', config('database.connections.sqlite.database'));
        foreach (['school_classes', 'teachers', 'users', 'subjects'] as $name) {
            Schema::create($name, function (Blueprint $table) { $table->id(); $table->string('name')->nullable(); $table->integer('user_id')->nullable(); });
        }
        Schema::create('teacher_assignments', function (Blueprint $table) {
            $table->id();
            foreach (['teacher_id', 'class_id', 'subject_id'] as $key) $table->integer($key)->nullable();
            $table->string('session'); $table->boolean('is_class_teacher')->default(false);
            $table->timestamps(); $table->softDeletes();
        });
        SchoolClass::query()->insert([['id' => 1], ['id' => 2]]);
    }

    private function assignment(int $teacher, int $class = 1, ?int $subject = 1, string $session = '2026-2027', bool $duty = false): TeacherAssignment
    {
        return TeacherAssignment::create(['teacher_id' => $teacher, 'class_id' => $class,
            'subject_id' => $subject, 'session' => $session, 'is_class_teacher' => $duty]);
    }

    public function test_teacher_panel_renders_touch_friendly_bulk_controls(): void
    {
        $teacher = new \App\Models\Teacher(['teacher_id' => 'T-1']);
        $teacher->id = 2;
        $teacher->setRelation('user', new \App\Models\User(['name' => 'Teacher Two']));
        $html = view('principal.teacher-assignments.partials.teacher-panel', [
            'teacher' => $teacher, 'summary' => ['sessions' => collect()], 'selectedSession' => '2026-2027',
            'classes' => SchoolClass::all(), 'subjects' => collect([new \App\Models\Subject(['name' => 'Math'])]),
        ])->render();
        $this->assertStringContainsString('Add selected subjects', $html);
        $this->assertStringContainsString('Remove selected subjects', $html);
        $this->assertStringContainsString('type="checkbox"', $html);
        $this->assertStringNotContainsString('Replace Session Assignments', $html);
    }

    public function test_controller_rechecks_tampered_confirmation_and_accepts_reviewed_transfer(): void
    {
        \Illuminate\Support\Facades\DB::table('teachers')->insert([['id' => 1], ['id' => 2]]);
        \Illuminate\Support\Facades\DB::table('subjects')->insert([['id' => 1], ['id' => 2]]);
        $old = $this->assignment(1);
        $user = new \App\Models\User;
        $user->id = 9;
        $controller = app(\App\Http\Controllers\Principal\TeacherAssignmentController::class);
        $service = app(TeacherAssignmentService::class);
        $payload = ['session' => '2026-2027', 'class_ids' => ['1'], 'subject_ids' => ['1', '2'], 'operation' => 'add'];
        $submit = function (array $data) use ($user, $controller, $service) {
            $request = \Illuminate\Http\Request::create('/subjects', 'POST', $data);
            $request->setUserResolver(fn () => $user);
            return $controller->changeSubjects($request, 2, $service);
        };
        $preview = $submit($payload);
        $this->assertInstanceOf(\Illuminate\Contracts\View\View::class, $preview);
        $token = $preview->getData()['token'];
        $this->assertInstanceOf(\Illuminate\Contracts\View\View::class, $submit($payload + ['decision' => 'transfer', 'review_token' => 'altered']));
        $this->assertSame(1, TeacherAssignment::count());
        $response = $submit($payload + ['decision' => 'transfer', 'review_token' => $token]);
        $this->assertInstanceOf(\Illuminate\Http\RedirectResponse::class, $response);
        $this->assertSame(2, TeacherAssignment::where('teacher_id', 2)->count());
        $this->assertNotNull($old->fresh()->deleted_at);
    }

    public function test_transfer_requires_review_and_is_atomic_and_scoped(): void
    {
        $old = $this->assignment(1);
        $otherClass = $this->assignment(1, 2);
        $otherSession = $this->assignment(1, 1, 1, '2025-2026');
        $duty = $this->assignment(1, 1, null, '2026-2027', true);
        $service = app(TeacherAssignmentService::class);
        $result = $service->changeSubjects(2, '2026-2027', [1], [1, 2], 'add');
        $this->assertCount(1, $result['conflicts']);
        $this->assertSame(4, TeacherAssignment::count());
        // Even a transfer choice cannot bypass the reviewed assignment IDs.
        $this->assertArrayHasKey('conflicts', $service->changeSubjects(2, '2026-2027', [1], [1, 2], 'add', 'transfer'));
        $result = $service->changeSubjects(2, '2026-2027', [1], [1, 2], 'add', 'transfer', [$old->id]);
        $this->assertSame(['created' => 2, 'removed' => 1], $result);
        $this->assertNotNull($old->fresh()->deleted_at);
        foreach ([$otherClass, $otherSession, $duty] as $row) $this->assertNull($row->fresh()->deleted_at);
        $this->assertSame(0, $service->changeSubjects(2, '2026-2027', [1], [1, 2], 'add')['created']);
    }

    public function test_keep_and_stale_review_and_bulk_removal(): void
    {
        $old = $this->assignment(1);
        $extra = $this->assignment(3);
        $service = app(TeacherAssignmentService::class);
        $this->assertArrayHasKey('conflicts', $service->changeSubjects(2, '2026-2027', [1], [1], 'add', 'transfer', [$old->id]));
        $result = $service->changeSubjects(2, '2026-2027', [1], [1, 2], 'add', 'keep', [$old->id, $extra->id]);
        $this->assertSame(['created' => 2, 'removed' => 0], $result);
        $this->assertNull($old->fresh()->deleted_at);
        $result = $service->changeSubjects(2, '2026-2027', [1], [1, 2], 'remove');
        $this->assertSame(2, $result['removed']);
        $this->assertSame(2, TeacherAssignment::count());
    }
}
