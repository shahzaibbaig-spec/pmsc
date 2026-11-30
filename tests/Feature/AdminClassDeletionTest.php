<?php
namespace Tests\Feature;
use App\Models\{SchoolClass, Student, User};
use Illuminate\Support\Facades\{DB, Schema};
use Illuminate\Database\Schema\Blueprint;
use Spatie\Permission\Models\Role;

class AdminClassDeletionTest extends ResultCompletionTest
{
    public function test_admin_can_add_edit_and_delete_an_empty_class(): void
    {
        $admin = User::factory()->create();
        Role::findOrCreate('Admin', 'web');
        $admin->assignRole('Admin');
        $this->actingAs($admin)->get(route('admin.classes.index'))->assertOk()->assertSee('Add Class');
        $this->post(route('admin.classes.store'), ['name' => '11', 'section' => 'C'])->assertSessionHasNoErrors()->assertRedirect();
        $class = SchoolClass::where('name', '11')->sole();
        $this->get(route('admin.classes.index'))->assertOk()->assertSee('Delete');
        $this->put(route('admin.classes.update', $class), ['name' => '12', 'section' => 'C'])->assertSessionHasNoErrors();
        Schema::create('class_subject', function (Blueprint $table) { $table->integer('class_id'); $table->integer('subject_id'); });
        DB::table('class_subject')->insert(['class_id' => $class->id, 'subject_id' => 99]);
        $this->delete(route('admin.classes.destroy', $class))->assertSessionHasNoErrors()->assertRedirect(route('admin.classes.index'));
        $this->assertDatabaseMissing('school_classes', ['id' => $class->id]);
        $this->assertSame(0, DB::table('class_subject')->count());
    }

    public function test_linked_and_historical_records_block_class_deletion_and_other_roles_are_denied(): void
    {
        $admin = User::factory()->create();
        Role::findOrCreate('Admin', 'web');
        $admin->assignRole('Admin');
        $class = SchoolClass::create(['name' => '7', 'status' => 'active']);
        $student = Student::create(['student_id' => 'DELETE-S', 'name' => 'Protected pupil', 'class_id' => $class->id, 'status' => 'active']);
        $this->actingAs($admin)->delete(route('admin.classes.destroy', $class))->assertSessionHasErrors('class');
        $this->assertDatabaseHas('school_classes', ['id' => $class->id]);
        $this->assertDatabaseHas('students', ['id' => $student->id]);
        $student->delete();
        $this->delete(route('admin.classes.destroy', $class))->assertSessionHasErrors('class');
        $principal = User::factory()->create();
        Role::findOrCreate('Principal', 'web');
        $principal->assignRole('Principal');
        $this->actingAs($principal)->delete(route('admin.classes.destroy', $class))->assertForbidden();
        $this->post(route('admin.classes.store'), ['name' => '9'])->assertForbidden();
    }
}
