<?php

namespace Tests\Feature;

use App\Models\AcademicPeriod;
use App\Models\AcademicYear;
use App\Models\KantinBarang;
use App\Models\KantinCategory;
use App\Models\KantinSaldo;
use App\Models\KantinSaldoTransaction;
use App\Models\Student;
use App\Models\StudentExamAttempt;
use App\Models\StudentQuizAttempt;
use App\Models\Subject;
use App\Models\TeacherQuiz;
use App\Models\UasLink;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class OtherTableSortTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);
    }

    public function test_dashboard_aggregate_tables_sort_by_selected_fields_and_keep_independent_pagination(): void
    {
        $user = User::factory()->create();
        $user->assignRole('Kantin');
        $studentA = Student::factory()->create(['full_name' => 'Ani']);
        $studentB = Student::factory()->create(['full_name' => 'Budi']);
        $category = KantinCategory::factory()->create();
        $productA = KantinBarang::factory()->create(['kantin_kategori_id' => $category->id, 'name' => 'Apel']);
        $productB = KantinBarang::factory()->create(['kantin_kategori_id' => $category->id, 'name' => 'Roti']);
        $saleA = $this->sale($studentA, 100, now()->subMinutes(2));
        $saleB = $this->sale($studentB, 300, now()->subMinute());
        $this->saleDetail($saleA, $productA, 1, 100);
        $this->saleDetail($saleB, $productB, 3, 100);

        $this->actingAs($user)->get('/kantin/dashboard?period=all&per_page=1&transaction_page=1&buyer_page=1&item_page=1&transactions_sort=total&transactions_direction=asc&buyers_sort=student&buyers_direction=desc&sold_items_sort=quantity&sold_items_direction=desc')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('transactions.data.0.id', $saleA)
                ->where('transactions.current_page', 1)
                ->where('topBuyers.data.0.full_name', 'Budi')
                ->where('topBuyers.current_page', 1)
                ->where('topItems.data.0.name', 'Roti')
                ->where('topItems.current_page', 1));
    }

    public function test_quiz_monitor_sort_is_independent_of_quiz_list_and_sorts_related_student_name(): void
    {
        $teacher = User::factory()->create();
        $teacher->assignRole('Guru');
        $subject = Subject::factory()->create();
        $quiz = TeacherQuiz::factory()->create([
            'created_by' => $teacher->id, 'subject_id' => $subject->id, 'link' => 'https://forms.gle/aaaaaaaa',
        ]);
        TeacherQuiz::factory()->create([
            'created_by' => $teacher->id, 'subject_id' => $subject->id, 'link' => 'https://forms.gle/zzzzzzzz',
        ]);
        $studentA = Student::factory()->create(['full_name' => 'Zoe']);
        $studentB = Student::factory()->create(['full_name' => 'Ari']);
        $this->lockedAttempt($quiz, $studentA, 4);
        $attemptB = $this->lockedAttempt($quiz, $studentB, 3);

        $this->actingAs($teacher)->get(route('teacher.quizzes.index', [
            'monitor_quiz_id' => $quiz->id,
            'per_page' => 1,
            'monitor_per_page' => 1,
            'quizzes_sort' => 'link',
            'quizzes_direction' => 'asc',
            'quiz_monitor_sort' => 'student',
            'quiz_monitor_direction' => 'asc',
        ]))->assertOk()->assertInertia(fn ($page) => $page
            ->where('quizzes.data.0.id', $quiz->id)
            ->where('quizzes.total', 2)
            ->where('quizzes.current_page', 1)
            ->where('monitoring.attempts.data.0.id', $attemptB)
            ->where('monitoring.attempts.total', 2)
            ->where('monitoring.attempts.current_page', 1));
    }

    public function test_product_category_sort_uses_related_name_and_invalid_sort_keeps_code_order(): void
    {
        $user = User::factory()->create();
        $user->assignRole('Kantin');
        $categoryA = KantinCategory::factory()->create(['name' => 'Makanan']);
        $categoryB = KantinCategory::factory()->create(['name' => 'Minuman']);
        $productA = KantinBarang::factory()->create(['kantin_kategori_id' => $categoryA->id, 'kode_barang' => 'Z-1']);
        $productB = KantinBarang::factory()->create(['kantin_kategori_id' => $categoryB->id, 'kode_barang' => 'A-1']);

        $this->actingAs($user)->get('/kantin/barang?products_sort=category&products_direction=asc&per_page=1')
            ->assertOk()->assertInertia(fn ($page) => $page->where('barangs.data.0.id', $productA->id));
        $this->get('/kantin/barang?products_sort=untrusted_column&products_direction=desc&per_page=1')
            ->assertOk()->assertInertia(fn ($page) => $page->where('barangs.data.0.id', $productB->id));
    }

    public function test_balances_include_missing_zero_balances_and_top_up_history_keeps_its_default_order(): void
    {
        $user = User::factory()->create();
        $user->assignRole('Kantin');
        $withoutBalance = Student::factory()->create(['full_name' => 'Zoe']);
        $funded = Student::factory()->create(['full_name' => 'Ari']);
        $balance = KantinSaldo::factory()->create(['student_id' => $funded->id, 'saldo' => 100]);
        $older = KantinSaldoTransaction::query()->create([
            'student_id' => $funded->id, 'kantin_saldo_id' => $balance->id,
            'created_by' => $user->id, 'type' => 'top_up', 'amount' => 40,
            'balance_before' => 0, 'balance_after' => 40,
        ]);
        $older->forceFill(['created_at' => now()->subDay()])->save();
        $newer = KantinSaldoTransaction::query()->create([
            'student_id' => $funded->id, 'kantin_saldo_id' => $balance->id,
            'created_by' => $user->id, 'type' => 'top_up', 'amount' => 60,
            'balance_before' => 40, 'balance_after' => 100,
        ]);

        $this->actingAs($user)->get('/kantin/saldo?period=all&per_page=1&balances_sort=balance&balances_direction=asc')
            ->assertOk()->assertInertia(fn ($page) => $page
            ->where('students.data.0.id', $withoutBalance->id)
            ->where('topUpHistory.data.0.id', $newer->id));
        $this->get('/kantin/saldo?period=all&per_page=1&balances_sort=balance&balances_direction=asc&top_ups_sort=amount&top_ups_direction=asc')
            ->assertOk()->assertInertia(fn ($page) => $page
            ->where('students.data.0.id', $withoutBalance->id)
            ->where('topUpHistory.data.0.id', $older->id));
    }

    public function test_uas_monitor_sorts_related_students_without_changing_link_pagination(): void
    {
        $user = User::factory()->create();
        $user->assignRole('Kurikulum');
        $year = AcademicYear::query()->create(['year' => '2026/2027', 'status' => 'active']);
        $period = AcademicPeriod::query()->create(['academic_year_id' => $year->id, 'code' => 'S1', 'name' => 'Semester 1', 'status' => 'active']);
        $link = UasLink::query()->create([
            'academic_year_id' => $year->id, 'academic_period_id' => $period->id,
            'subject_id' => Subject::factory()->create()->id,
            'category' => 'UAS', 'grade_level' => 'VII', 'link' => 'https://forms.gle/abcdefgh',
        ]);
        $studentA = Student::factory()->create(['full_name' => 'Ari']);
        $studentB = Student::factory()->create(['full_name' => 'Zoe']);
        foreach ([$studentA, $studentB] as $student) {
            StudentExamAttempt::query()->create([
                'student_id' => $student->id, 'uas_link_id' => $link->id,
                'status' => 'locked', 'interruption_count' => 3, 'started_at' => now(), 'locked_at' => now(),
            ]);
        }

        $this->actingAs($user)->get(route('uas.index', [
            'monitor_uas_link_id' => $link->id, 'per_page' => 1, 'monitor_per_page' => 1,
            'uas_sort' => 'subject', 'uas_direction' => 'asc',
            'uas_monitor_sort' => 'student-name', 'uas_monitor_direction' => 'asc',
        ]))->assertOk()->assertInertia(fn ($page) => $page
            ->where('links.data.0.id', $link->id)
            ->where('links.current_page', 1)
            ->where('monitoring.attempts.total', 2)
            ->where('monitoring.attempts.data.0.student_name', 'Ari'));
    }

    private function sale(Student $student, int $total, mixed $createdAt): int
    {
        return DB::table('tr_kantin_penjualan')->insertGetId([
            'student_id' => $student->id,
            'total' => $total,
            'created_at' => $createdAt,
            'updated_at' => $createdAt,
        ]);
    }

    private function saleDetail(int $saleId, KantinBarang $product, int $quantity, int $unitPrice): void
    {
        DB::table('tr_kantin_penjualan_detail')->insert([
            'penjualan_id' => $saleId,
            'kantin_barang_id' => $product->id,
            'quantity' => $quantity,
            'harga' => $unitPrice,
            'subtotal' => $quantity * $unitPrice,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function lockedAttempt(TeacherQuiz $quiz, Student $student, int $interruptions): int
    {
        return StudentQuizAttempt::query()->create([
            'student_id' => $student->id,
            'teacher_quiz_id' => $quiz->id,
            'status' => 'locked',
            'interruption_count' => $interruptions,
            'started_at' => now(),
            'locked_at' => now(),
        ])->id;
    }
}
