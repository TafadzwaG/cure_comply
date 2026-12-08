<?php

namespace Tests\Feature;

use App\Enums\UserStatus;
use App\Models\Course;
use App\Models\CourseAssignment;
use App\Models\Department;
use App\Models\EmployeeProfile;
use App\Models\Tenant;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class CourseAssignmentFlowTest extends TestCase
{
    use RefreshDatabase;

    public function test_company_admin_assignment_uses_employee_tenant(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);

        $tenant = Tenant::factory()->create();
        $admin = User::factory()->forTenant($tenant)->create();
        $admin->assignRole('company_admin');
        $employee = User::factory()->forTenant($tenant)->create();
        $employee->assignRole('employee');
        $course = Course::factory()->create();

        $this->completeProfile($admin, $tenant);
        $this->completeProfile($employee, $tenant);

        $response = $this->actingAs($admin)->post(route('assignments.store'), [
            'course_id' => $course->id,
            'assigned_to_user_id' => $employee->id,
            'due_date' => now()->addWeek()->toDateString(),
        ]);

        $assignment = CourseAssignment::query()->firstOrFail();

        $response->assertRedirect(route('assignments.index'));
        $this->assertSame($tenant->id, $assignment->tenant_id);
        $this->assertSame($employee->id, $assignment->assigned_to_user_id);
        $this->assertSame($admin->id, $assignment->assigned_by);
    }

    public function test_super_admin_assignment_uses_selected_employee_tenant(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);

        $tenant = Tenant::factory()->create();
        $superAdmin = User::factory()->create();
        $superAdmin->assignRole('super_admin');
        $employee = User::factory()->forTenant($tenant)->create();
        $employee->assignRole('employee');
        $course = Course::factory()->create();

        $this->completeProfile($employee, $tenant);

        $response = $this->actingAs($superAdmin)->post(route('assignments.store'), [
            'tenant_id' => $tenant->id,
            'course_id' => $course->id,
            'assigned_to_user_id' => $employee->id,
            'due_date' => now()->addWeek()->toDateString(),
        ]);

        $assignment = CourseAssignment::query()->firstOrFail();

        $response->assertRedirect(route('assignments.index'));
        $this->assertSame($tenant->id, $assignment->tenant_id);
        $this->assertSame($employee->id, $assignment->assigned_to_user_id);
        $this->assertSame($superAdmin->id, $assignment->assigned_by);
    }

    public function test_company_admin_cannot_assign_employee_from_another_tenant(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);

        $tenant = Tenant::factory()->create();
        $otherTenant = Tenant::factory()->create();
        $admin = User::factory()->forTenant($tenant)->create();
        $admin->assignRole('company_admin');
        $otherEmployee = User::factory()->forTenant($otherTenant)->create();
        $otherEmployee->assignRole('employee');
        $course = Course::factory()->create();

        $this->completeProfile($admin, $tenant);
        $this->completeProfile($otherEmployee, $otherTenant);

        $response = $this->actingAs($admin)->post(route('assignments.store'), [
            'course_id' => $course->id,
            'assigned_to_user_id' => $otherEmployee->id,
            'due_date' => now()->addWeek()->toDateString(),
        ]);

        $response->assertSessionHasErrors('assigned_to_user_id');
        $this->assertDatabaseCount('course_assignments', 0);
    }

    public function test_company_admin_can_bulk_assign_employees_and_departments(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);

        $tenant = Tenant::factory()->create();
        $admin = $this->member($tenant, 'company_admin');
        $department = Department::factory()->create(['tenant_id' => $tenant->id]);
        $first = $this->member($tenant);
        $second = $this->member($tenant);
        $inDepartment = $this->member($tenant, 'employee', $department);
        $alsoPicked = $this->member($tenant, 'employee', $department);
        $inactive = $this->member($tenant, 'employee', $department);
        $inactive->update(['status' => UserStatus::Inactive]);
        $course = Course::factory()->create();

        $response = $this->actingAs($admin)->post(route('assignments.store'), [
            'course_id' => $course->id,
            'assigned_to_user_ids' => [$first->id, $second->id, $alsoPicked->id],
            'department_ids' => [$department->id],
            'due_date' => now()->addWeek()->toDateString(),
        ]);

        $response->assertRedirect(route('assignments.index'));
        $response->assertSessionHas('success', 'Training assigned to 4 employees.');
        $this->assertEqualsCanonicalizing(
            [$first->id, $second->id, $inDepartment->id, $alsoPicked->id],
            CourseAssignment::query()->pluck('assigned_to_user_id')->all(),
        );
        $this->assertSame(4, CourseAssignment::query()->where('tenant_id', $tenant->id)->where('assigned_by', $admin->id)->count());
    }

    public function test_bulk_assignment_skips_employees_who_already_have_the_course_open(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);

        $tenant = Tenant::factory()->create();
        $admin = $this->member($tenant, 'company_admin');
        $assigned = $this->member($tenant);
        $fresh = $this->member($tenant);
        $course = Course::factory()->create();

        $payload = ['course_id' => $course->id, 'assigned_to_user_ids' => [$assigned->id]];
        $this->actingAs($admin)->post(route('assignments.store'), $payload)->assertSessionHasNoErrors();

        $this->actingAs($admin)
            ->post(route('assignments.store'), $payload)
            ->assertSessionHasErrors(['assigned_to_user_ids' => 'This employee already has this course assigned.']);

        $this->actingAs($admin)
            ->post(route('assignments.store'), ['course_id' => $course->id, 'assigned_to_user_ids' => [$assigned->id, $fresh->id]])
            ->assertSessionHas('success', 'Training assigned to 1 employee. 1 already had this course and was skipped.');

        $this->assertSame(2, CourseAssignment::query()->count());
    }

    public function test_company_admin_cannot_bulk_assign_another_tenants_department(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);

        $tenant = Tenant::factory()->create();
        $otherTenant = Tenant::factory()->create();
        $admin = $this->member($tenant, 'company_admin');
        $own = $this->member($tenant);
        $otherDepartment = Department::factory()->create(['tenant_id' => $otherTenant->id]);
        $this->member($otherTenant, 'employee', $otherDepartment);
        $course = Course::factory()->create();

        $this->actingAs($admin)
            ->post(route('assignments.store'), [
                'course_id' => $course->id,
                'assigned_to_user_ids' => [$own->id],
                'department_ids' => [$otherDepartment->id],
            ])
            ->assertSessionHasErrors('assigned_to_user_ids');

        $this->assertDatabaseCount('course_assignments', 0);
    }

    public function test_assignment_needs_an_employee_or_department(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);

        $tenant = Tenant::factory()->create();
        $admin = $this->member($tenant, 'company_admin');
        $course = Course::factory()->create();

        $this->actingAs($admin)
            ->post(route('assignments.store'), ['course_id' => $course->id, 'assigned_to_user_ids' => []])
            ->assertSessionHasErrors(['assigned_to_user_ids' => 'Select at least one employee or department.']);
    }

    public function test_learners_see_how_many_assigned_courses_they_have_not_finished(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);

        $tenant = Tenant::factory()->create();
        $employee = $this->member($tenant);
        $someoneElse = $this->member($tenant);

        foreach (['assigned', 'in_progress', 'completed'] as $status) {
            CourseAssignment::query()->create([
                'tenant_id' => $tenant->id,
                'course_id' => Course::factory()->create()->id,
                'assigned_to_user_id' => $employee->id,
                'status' => $status,
                'assigned_at' => now(),
            ]);
        }

        CourseAssignment::query()->create([
            'tenant_id' => $tenant->id,
            'course_id' => Course::factory()->create()->id,
            'assigned_to_user_id' => $someoneElse->id,
            'status' => 'assigned',
            'assigned_at' => now(),
        ]);

        $this->actingAs($employee)
            ->get(route('apps'))
            ->assertInertia(fn (Assert $page) => $page->where('open_course_assignments', 2));
    }

    protected function member(Tenant $tenant, string $role = 'employee', ?Department $department = null): User
    {
        $user = User::factory()->forTenant($tenant)->create();
        $user->assignRole($role);
        $this->completeProfile($user, $tenant, $department);

        return $user;
    }

    protected function completeProfile(User $user, Tenant $tenant, ?Department $department = null): void
    {
        EmployeeProfile::factory()->create([
            'tenant_id' => $tenant->id,
            'user_id' => $user->id,
            'department_id' => $department?->id,
            'job_title' => 'Compliance Lead',
            'branch' => 'Harare',
            'phone' => '+263771000000',
        ]);
    }
}
