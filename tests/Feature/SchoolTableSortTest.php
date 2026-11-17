<?php

namespace Tests\Feature;

use App\Models\AcademicYear;
use App\Models\HomeroomAssignment;
use App\Models\Rombel;
use App\Models\Student;
use App\Models\StudentPlacement;
use App\Models\Subject;
use App\Models\Teacher;
use App\Models\TeacherSubject;
use App\Models\User;
use App\Models\YearClass;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class SchoolTableSortTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);
    }

    private function admin(): User
    {
        $admin = User::factory()->create(['name' => 'Administrator', 'email' => 'admin@example.test']);
        $admin->assignRole('Super Admin');

        return $admin;
    }

    public function test_users_sort_by_email_before_pagination_without_losing_search(): void
    {
        $admin = $this->admin();
        $first = User::factory()->create(['name' => 'Sort Zulu', 'email' => 'a@example.test']);
        $second = User::factory()->create(['name' => 'Sort Alpha', 'email' => 'z@example.test']);
        User::factory()->create(['name' => 'Unrelated', 'email' => 'b@example.test']);

        $this->actingAs($admin)->get('/users?search=Sort&users_sort=email&users_direction=asc&per_page=1&page=2')
            ->assertInertia(fn (Assert $page) => $page
                ->component('users/index')
                ->where('users.total', 2)
                ->where('users.current_page', 2)
                ->where('users.data.0.id', $second->id)
                ->where('tableSorts.users', ['key' => 'email', 'direction' => 'asc']));

        $this->get('/users?search=Sort&users_sort=email&users_direction=asc&per_page=1')
            ->assertInertia(fn (Assert $page) => $page->where('users.data.0.id', $first->id));
    }

    public function test_teacher_account_sort_uses_related_email_rather_than_teacher_name(): void
    {
        $admin = $this->admin();
        $firstAccount = User::factory()->create(['email' => 'a-teacher@example.test']);
        $lastAccount = User::factory()->create(['email' => 'z-teacher@example.test']);
        $last = Teacher::factory()->create(['full_name' => 'Alpha', 'user_id' => $lastAccount->id]);
        $first = Teacher::factory()->create(['full_name' => 'Zulu', 'user_id' => $firstAccount->id]);

        $this->actingAs($admin)->get('/teachers?teachers_sort=account&teachers_direction=asc&per_page=1')
            ->assertInertia(fn (Assert $page) => $page
                ->where('teachers.data.0.id', $first->id)
                ->where('tableSorts.teachers', ['key' => 'account', 'direction' => 'asc']));

        $this->get('/teachers?teachers_sort=account&teachers_direction=desc&per_page=1')
            ->assertInertia(fn (Assert $page) => $page->where('teachers.data.0.id', $last->id));
    }

    /** @return array<string, array{string}> */
    public static function studentPages(): array
    {
        return ['master' => ['/students'], 'cards' => ['/students/cards']];
    }

    #[DataProvider('studentPages')]
    public function test_student_pages_sort_numeric_cohorts_before_pagination(string $path): void
    {
        $admin = $this->admin();
        $oldest = Student::factory()->create(['full_name' => 'Zulu', 'tahun_angkatan' => 2024]);
        $newest = Student::factory()->create(['full_name' => 'Alpha', 'tahun_angkatan' => 2026]);
        Student::factory()->create(['full_name' => 'Middle', 'tahun_angkatan' => 2025]);

        $this->actingAs($admin)->get($path.'?students_sort=cohort&students_direction=asc&per_page=1')
            ->assertInertia(fn (Assert $page) => $page
                ->where('students.data.0.id', $oldest->id)
                ->where('tableSorts.students', ['key' => 'cohort', 'direction' => 'asc']));

        $this->get($path.'?students_sort=cohort&students_direction=desc&per_page=1')
            ->assertInertia(fn (Assert $page) => $page->where('students.data.0.id', $newest->id));
    }

    public function test_students_can_sort_by_related_account_email(): void
    {
        $admin = $this->admin();
        $account = User::factory()->create(['email' => 'z-student@example.test']);
        $otherAccount = User::factory()->create(['email' => 'a-student@example.test']);
        $expected = Student::factory()->create(['full_name' => 'Alpha', 'user_id' => $account->id]);
        Student::factory()->create(['full_name' => 'Zulu', 'user_id' => $otherAccount->id]);

        $this->actingAs($admin)->get('/students?students_sort=account&students_direction=desc&per_page=1')
            ->assertInertia(fn (Assert $page) => $page->where('students.data.0.id', $expected->id));
    }

    public function test_subject_numeric_sort_uses_primary_key_to_break_ties_across_pages(): void
    {
        $admin = $this->admin();
        Subject::factory()->create(['name' => 'Alpha', 'jp_per_class' => 1]);
        $first = Subject::factory()->create(['name' => 'Zulu', 'jp_per_class' => 12]);
        $second = Subject::factory()->create(['name' => 'Beta', 'jp_per_class' => 12]);

        $this->actingAs($admin)->get('/kurikulum/subjects?subjects_sort=jp_per_class&subjects_direction=desc&per_page=1')
            ->assertInertia(fn (Assert $page) => $page
                ->where('subjects.data.0.id', $first->id)
                ->where('tableSorts.subjects', ['key' => 'jp_per_class', 'direction' => 'desc']));

        $this->get('/kurikulum/subjects?subjects_sort=jp_per_class&subjects_direction=desc&per_page=1&page=2')
            ->assertInertia(fn (Assert $page) => $page->where('subjects.data.0.id', $second->id));
    }

    /** @return array<string, array{string}> */
    public static function defaultOrInvalidSubjectSorts(): array
    {
        return [
            'absent' => [''],
            'unknown column' => ['subjects_sort=password&subjects_direction=asc'],
            'invalid direction' => ['subjects_sort=code&subjects_direction=sideways'],
            'uppercase direction' => ['subjects_sort=code&subjects_direction=DESC'],
            'array key' => ['subjects_sort[]=code&subjects_direction=asc'],
        ];
    }

    #[DataProvider('defaultOrInvalidSubjectSorts')]
    public function test_absent_and_invalid_sort_keep_subject_default_name_order(string $query): void
    {
        $admin = $this->admin();
        Subject::factory()->create(['name' => 'Zulu', 'code' => 'AAA']);
        $expected = Subject::factory()->create(['name' => 'Alpha', 'code' => 'ZZZ']);

        $this->actingAs($admin)->get('/kurikulum/subjects?per_page=1&'.$query)
            ->assertInertia(fn (Assert $page) => $page
                ->where('subjects.data.0.id', $expected->id)
                ->where('tableSorts.subjects', null));
    }

    public function test_roles_sort_by_user_count_before_pagination(): void
    {
        $admin = $this->admin();
        $empty = Role::create(['name' => 'Sort Alpha', 'guard_name' => 'web']);
        $populated = Role::create(['name' => 'Sort Zulu', 'guard_name' => 'web']);
        $admin->assignRole($populated);

        $this->actingAs($admin)->get('/roles?search=Sort&roles_sort=users_count&roles_direction=desc&per_page=1')
            ->assertInertia(fn (Assert $page) => $page
                ->where('roles.data.0.id', $populated->id)
                ->where('roles.data.0.users_count', 1));

        $this->get('/roles?search=Sort&roles_sort=users_count&roles_direction=asc&per_page=1')
            ->assertInertia(fn (Assert $page) => $page->where('roles.data.0.id', $empty->id));
    }

    public function test_academic_year_default_descending_order_can_be_replaced(): void
    {
        $admin = $this->admin();
        $oldest = AcademicYear::query()->create(['year' => '2024/2025', 'status' => 'inactive']);
        $newest = AcademicYear::query()->create(['year' => '2026/2027', 'status' => 'inactive']);

        $this->actingAs($admin)->get('/kurikulum/academic-years?per_page=1')
            ->assertInertia(fn (Assert $page) => $page
                ->where('years.data.0.id', $newest->id)
                ->where('tableSorts.years', null));

        $this->get('/kurikulum/academic-years?years_sort=year&years_direction=asc&per_page=1')
            ->assertInertia(fn (Assert $page) => $page->where('years.data.0.id', $oldest->id));
    }

    public function test_rombel_name_sort_replaces_default_grade_and_parallel_order(): void
    {
        $admin = $this->admin();
        Rombel::factory()->create(['code' => 'VII-A', 'grade_level' => 'VII', 'parallel_code' => 'A', 'name' => 'Zulu']);
        $expected = Rombel::factory()->create(['code' => 'VIII-B', 'grade_level' => 'VIII', 'parallel_code' => 'B', 'name' => 'Alpha']);

        $this->actingAs($admin)->get('/kurikulum/rombels?rombels_sort=name&rombels_direction=asc&per_page=1')
            ->assertInertia(fn (Assert $page) => $page->where('rombels.data.0.id', $expected->id));
    }

    public function test_class_related_and_aggregate_sorts_happen_before_pagination(): void
    {
        $admin = $this->admin();
        $year = AcademicYear::query()->create(['year' => '2026/2027', 'status' => 'active']);
        $firstRombel = Rombel::factory()->create(['code' => 'VII-Z', 'grade_level' => 'VII', 'parallel_code' => 'Z']);
        $secondRombel = Rombel::factory()->create(['code' => 'VII-A', 'grade_level' => 'VII', 'parallel_code' => 'A']);
        $firstClass = YearClass::query()->create(['academic_year_id' => $year->id, 'rombel_id' => $firstRombel->id]);
        $secondClass = YearClass::query()->create(['academic_year_id' => $year->id, 'rombel_id' => $secondRombel->id]);
        foreach ([$firstRombel->id => 'Zulu', $secondRombel->id => 'Alpha'] as $rombelId => $name) {
            $teacher = Teacher::factory()->create(['full_name' => $name]);
            HomeroomAssignment::query()->create([
                'academic_year_id' => $year->id, 'rombel_id' => $rombelId, 'teacher_id' => $teacher->id, 'status' => 'active',
            ]);
        }
        StudentPlacement::query()->create([
            'academic_year_id' => $year->id,
            'rombel_id' => $secondRombel->id,
            'student_id' => Student::factory()->create()->id,
            'status' => 'active',
        ]);
        StudentPlacement::query()->create([
            'academic_year_id' => $year->id,
            'rombel_id' => $firstRombel->id,
            'student_id' => Student::factory()->create()->id,
            'status' => 'ended',
        ]);

        $this->actingAs($admin)->get('/kurikulum/management-class?classes_sort=rombel&classes_direction=asc&per_page=1')
            ->assertInertia(fn (Assert $page) => $page->where('classes.data.0.id', $secondClass->id));

        $this->get('/kurikulum/management-class?classes_sort=homeroom&classes_direction=asc&per_page=1')
            ->assertInertia(fn (Assert $page) => $page->where('classes.data.0.id', $secondClass->id));

        $this->get('/kurikulum/management-class?classes_sort=students&classes_direction=desc&per_page=1')
            ->assertInertia(fn (Assert $page) => $page
                ->where('classes.data.0.id', $secondClass->id)
                ->where('classes.data.0.student_placements_count', 1));

        $this->get('/kurikulum/management-class?classes_sort=students&classes_direction=asc&per_page=1')
            ->assertInertia(fn (Assert $page) => $page->where('classes.data.0.id', $firstClass->id));
    }

    public function test_student_lookup_uses_its_own_page_and_sort_scope(): void
    {
        $admin = $this->admin();
        Student::factory()->create(['full_name' => 'Alpha', 'nis' => '200']);
        $expected = Student::factory()->create(['full_name' => 'Zulu', 'nis' => '100']);
        Student::factory()->create(['full_name' => 'Inactive', 'nis' => '050', 'status' => 'inactive']);

        $this->actingAs($admin)->get('/kurikulum/management-class/manage?student_lookup_sort=nis&student_lookup_direction=desc&lookup_per_page=1&lookup_page=2&page=20')
            ->assertInertia(fn (Assert $page) => $page
                ->where('studentLookup.current_page', 2)
                ->where('studentLookup.total', 2)
                ->where('studentLookup.data.0.id', $expected->id)
                ->where('tableSorts.student_lookup', ['key' => 'nis', 'direction' => 'desc']));
    }

    public function test_teacher_subjects_sort_by_both_related_fields(): void
    {
        $admin = $this->admin();
        $firstTeacher = Teacher::factory()->create(['full_name' => 'Alpha']);
        $secondTeacher = Teacher::factory()->create(['full_name' => 'Zulu']);
        $firstSubject = Subject::factory()->create(['code' => 'AAA', 'name' => 'First Subject']);
        $secondSubject = Subject::factory()->create(['code' => 'ZZZ', 'name' => 'Second Subject']);
        $teacherFirst = TeacherSubject::query()->create([
            'teacher_id' => $firstTeacher->id, 'subject_id' => $secondSubject->id, 'suffix' => '1', 'code' => 'ZZZ1',
        ]);
        $subjectFirst = TeacherSubject::query()->create([
            'teacher_id' => $secondTeacher->id, 'subject_id' => $firstSubject->id, 'suffix' => '2', 'code' => 'AAA2',
        ]);

        $this->actingAs($admin)->get('/kurikulum/teacher-subjects?teacher_subjects_sort=teacher&teacher_subjects_direction=asc&per_page=1')
            ->assertInertia(fn (Assert $page) => $page->where('teacherSubjects.data.0.id', $teacherFirst->id));

        $this->get('/kurikulum/teacher-subjects?teacher_subjects_sort=subject&teacher_subjects_direction=asc&per_page=1')
            ->assertInertia(fn (Assert $page) => $page->where('teacherSubjects.data.0.id', $subjectFirst->id));
    }
}
