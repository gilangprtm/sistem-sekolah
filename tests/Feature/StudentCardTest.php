<?php

namespace Tests\Feature;

use App\Models\AcademicYear;
use App\Models\Rombel;
use App\Models\Student;
use App\Models\StudentPlacement;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class StudentCardTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolePermissionSeeder::class);
    }

    public function test_authorized_user_can_view_student_card_with_connected_account_qr_and_active_placement(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole('Super Admin');
        $studentUser = User::factory()->create(['email' => 'siswa@example.test']);
        $studentUser->assignRole('Siswa');
        $student = Student::factory()->create([
            'user_id' => $studentUser->id,
            'full_name' => 'Siswa Terhubung',
            'nis' => 'NIS-001',
            'nisn' => 'NISN-001',
            'gender' => 'L',
            'birth_place' => 'Denpasar',
            'birth_date' => '2012-05-10',
            'address' => 'Jl. Pendidikan 17',
        ]);
        $year = AcademicYear::query()->create(['year' => '2026/2027', 'status' => 'active']);
        $rombel = Rombel::factory()->create(['name' => 'VII-A', 'status' => 'active']);
        StudentPlacement::query()->create([
            'academic_year_id' => $year->id,
            'rombel_id' => $rombel->id,
            'student_id' => $student->id,
            'status' => 'active',
            'started_at' => now(),
        ]);

        $this->actingAs($admin)
            ->get("/students/cards/{$student->id}")
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('students/card')
                ->where('student.full_name', 'Siswa Terhubung')
                ->where('student.nis', 'NIS-001')
                ->where('student.nisn', 'NISN-001')
                ->where('student.gender', 'L')
                ->where('student.birth_place', 'Denpasar')
                ->where('placement.academic_year', '2026/2027')
                ->where('placement.rombel', 'VII-A')
                ->where('qrPayload', 'siswa@example.test')
                ->where('qrCode', fn ($qrCode): bool => is_string($qrCode) && str_starts_with($qrCode, 'data:image/svg+xml;base64,')));
    }

    public function test_student_card_exposes_official_photo_url_without_exposing_storage_path(): void
    {
        Storage::fake('public');
        $admin = User::factory()->create();
        $admin->assignRole('Super Admin');
        $student = Student::factory()->create([
            'photo_path' => 'students/1/photo.jpg',
        ]);
        Storage::disk('public')->put($student->photo_path, 'fake-image');

        $this->actingAs($admin)
            ->get("/students/cards/{$student->id}")
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('student.photo_url', Storage::disk('public')->url($student->photo_path))
                ->missing('student.photo_path'));
    }

    public function test_student_photo_is_replaced_and_old_file_is_removed(): void
    {
        Storage::fake('public');
        $admin = User::factory()->create();
        $admin->assignRole('Super Admin');
        $student = Student::factory()->create(['photo_path' => 'students/old/photo.jpg']);
        Storage::disk('public')->put($student->photo_path, 'old-image');

        $this->actingAs($admin)
            ->post("/students/{$student->id}", [
                '_method' => 'patch',
                'full_name' => $student->full_name,
                'status' => $student->status,
                'photo' => UploadedFile::fake()->create('new-photo.jpg', 100, 'image/jpeg'),
            ])
            ->assertRedirect('/students');

        $student->refresh();
        $this->assertNotSame('students/old/photo.jpg', $student->photo_path);
        $this->assertFalse(Storage::disk('public')->exists('students/old/photo.jpg'));
        $this->assertTrue(Storage::disk('public')->exists($student->photo_path));
    }

    public function test_student_photo_can_be_removed_explicitly(): void
    {
        Storage::fake('public');
        $admin = User::factory()->create();
        $admin->assignRole('Super Admin');
        $student = Student::factory()->create(['photo_path' => 'students/remove/photo.jpg']);
        Storage::disk('public')->put($student->photo_path, 'photo');

        $this->actingAs($admin)
            ->post("/students/{$student->id}", [
                '_method' => 'patch',
                'full_name' => $student->full_name,
                'status' => $student->status,
                'remove_photo' => true,
            ])
            ->assertRedirect('/students');

        $student->refresh();
        $this->assertNull($student->photo_path);
        $this->assertFalse(Storage::disk('public')->exists('students/remove/photo.jpg'));
    }

    public function test_student_card_navigation_is_available_only_from_kartu_pelajar_surface(): void
    {
        $masterSource = file_get_contents(resource_path('js/pages/students/index.tsx'));
        $cardsSource = file_get_contents(resource_path('js/pages/students/cards.tsx'));
        $cardSource = file_get_contents(resource_path('js/pages/students/card.tsx'));

        $this->assertIsString($masterSource);
        $this->assertIsString($cardsSource);
        $this->assertIsString($cardSource);
        $this->assertStringNotContainsString('Kartu Pelajar', $masterSource);
        $this->assertStringContainsString('href={`/students/cards/${student.id}`}', $cardsSource);
        $this->assertStringContainsString("import DataTableShell from '@/components/data-table/data-table-shell';", $cardsSource);
        $this->assertStringContainsString("import type { DataTableColumn } from '@/components/data-table/data-table-shell';", $cardsSource);
        $this->assertStringContainsString('columns={columns}', $cardsSource);
        $this->assertStringContainsString('getRowKey={(student) => student.id}', $cardsSource);
        $this->assertStringContainsString('selection={{', $cardsSource);
        $this->assertStringContainsString('rowActions={{', $cardsSource);
        $this->assertStringContainsString("variant: 'custom'", $cardsSource);
        $this->assertStringContainsString('pagination={{', $cardsSource);
        $this->assertStringContainsString("selectAllLabel: 'Pilih semua siswa'", $cardsSource);
        $this->assertStringContainsString('Hapus pilihan', file_get_contents(resource_path('js/components/data-table/data-table-shell.tsx')));
        $this->assertStringNotContainsString("import { Checkbox } from '@/components/ui/checkbox';", $cardsSource);
        $this->assertStringNotContainsString("import DataTableToolbar from '@/components/data-table/data-table-toolbar';", $cardsSource);
        $this->assertStringNotContainsString('<TableHead>', $cardsSource);
        $this->assertStringContainsString("import SecondaryPageShell from '@/components/admin/secondary-page-shell';", $cardSource);
        $this->assertStringContainsString('backHref="/students/cards"', $cardSource);
        $this->assertStringContainsString('backLabel="Kembali ke daftar kartu pelajar"', $cardSource);
        $this->assertStringContainsString('actions={', $cardSource);
        $this->assertStringContainsString('renderStudentCardPng', $cardSource);
        $this->assertStringContainsString('saveStudentCardBlob', $cardSource);
        $this->assertStringContainsString('saveStudentCardBlob', $cardSource);
        $this->assertStringContainsString('renderStudentCardPng', $cardSource);
        $this->assertStringContainsString('toast.error', $cardSource);
        $visualSource = file_get_contents(resource_path('js/components/student-card-visual.tsx'));
        $this->assertIsString($visualSource);
        $this->assertStringContainsString('CARD_BACKGROUND', $visualSource);
        $this->assertStringContainsString("import { StudentCardVisual } from '@/components/student-card-visual';", $cardSource);
        $visualSource = file_get_contents(resource_path('js/components/student-card-visual.tsx'));
        $this->assertIsString($visualSource);
        $this->assertStringContainsString('backgroundImage: `url(${CARD_BACKGROUND})`', $visualSource);
        $this->assertStringContainsString('KARTU PELAJAR SISWA', $visualSource);
        $this->assertStringContainsString('J. Kelamin', $visualSource);
        $this->assertStringContainsString('items-center text-left', $visualSource);
        $this->assertStringContainsString('whitespace-nowrap', $visualSource);
        $this->assertStringContainsString('T.T.L', $visualSource);
        $this->assertStringContainsString('Alamat', $visualSource);
        $this->assertStringContainsString('wrapStudentCardAddress(student.address)', $visualSource);
        $this->assertStringContainsString('whitespace-pre-line', $visualSource);
        $this->assertStringContainsString('renderStudentCardPng', $cardSource);
        $this->assertStringContainsString('qrCode={qrCode}', $cardSource);
        $this->assertStringContainsString('formatStudentNumbers(', $visualSource);
        $this->assertStringContainsString('return `${nis?.trim() || \'-\'} / ${nisn?.trim() || \'-\'}`;', $visualSource);
        $this->assertStringNotContainsString('Nama Lengkap', $cardSource);
        $this->assertStringNotContainsString("label: 'NISN'", $cardSource);
        $this->assertStringContainsString('qrCode={qrCode}', $cardSource);
        $this->assertStringContainsString('qrCode={qrCode}', $cardSource);
        $this->assertStringNotContainsString('foreignObject', $cardSource);
        $this->assertStringNotContainsString('image.remove()', $cardSource);
        $this->assertStringNotContainsString('window.print()', $cardSource);
    }

    public function test_student_card_renders_connected_account_qr_code_contract(): void
    {
        $cardSource = file_get_contents(resource_path('js/pages/students/card.tsx'));

        $this->assertIsString($cardSource);
        $visualSource = file_get_contents(resource_path('js/components/student-card-visual.tsx'));
        $this->assertIsString($visualSource);
        $this->assertStringContainsString('qrCode: string | null', $visualSource);
        $this->assertStringContainsString('if (qrCode !== null)', $visualSource);
        $this->assertStringContainsString('alt="QR Code akun siswa"', $visualSource);
        $this->assertStringContainsString("'Oktober'", $visualSource);
        $this->assertStringContainsString('formatBirthDate', $visualSource);
    }

    public function test_student_card_does_not_render_qr_without_connected_account(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole('Super Admin');
        $student = Student::factory()->create(['user_id' => null]);

        $this->actingAs($admin)
            ->get("/students/cards/{$student->id}")
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('students/card')
                ->where('qrPayload', null)
                ->where('qrCode', null));
    }

    public function test_student_cards_filters_by_tahun_angkatan_and_exposes_sorted_options(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole('Super Admin');
        Student::factory()->create(['full_name' => 'Siswa 2024', 'tahun_angkatan' => 2024]);
        Student::factory()->create(['full_name' => 'Siswa 2025', 'tahun_angkatan' => 2025]);
        Student::factory()->create(['full_name' => 'Siswa Tanpa Angkatan', 'tahun_angkatan' => null]);

        $this->actingAs($admin)
            ->get('/students/cards?tahun_angkatan=2025&per_page=10')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('students/cards')
                ->where('students.data', fn ($students) => $students->count() === 1 && $students->first()['full_name'] === 'Siswa 2025')
                ->where('filters.tahun_angkatan', '2025')
                ->where('filterOptions.angkatans', [2024, 2025]));
    }

    public function test_student_cards_class_filter_uses_only_active_year_active_placements(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole('Super Admin');
        $activeYear = AcademicYear::query()->create(['year' => '2026/2027', 'status' => 'active']);
        $oldYear = AcademicYear::query()->create(['year' => '2025/2026', 'status' => 'inactive']);
        $selectedClass = Rombel::factory()->create(['name' => 'VII-A']);
        $otherClass = Rombel::factory()->create(['name' => 'VII-B']);
        $inactiveClass = Rombel::factory()->create(['name' => 'VII-C', 'status' => 'inactive']);
        $selected = Student::factory()->create(['full_name' => 'Siswa Terpilih']);
        $other = Student::factory()->create(['full_name' => 'Siswa Kelas Lain']);
        $oldPlacementOnly = Student::factory()->create(['full_name' => 'Siswa Tahun Lama']);
        $inactivePlacementOnly = Student::factory()->create(['full_name' => 'Siswa Penempatan Nonaktif']);

        StudentPlacement::query()->create(['academic_year_id' => $activeYear->id, 'rombel_id' => $selectedClass->id, 'student_id' => $selected->id, 'status' => 'active', 'started_at' => now()]);
        StudentPlacement::query()->create(['academic_year_id' => $activeYear->id, 'rombel_id' => $otherClass->id, 'student_id' => $other->id, 'status' => 'active', 'started_at' => now()]);
        StudentPlacement::query()->create(['academic_year_id' => $oldYear->id, 'rombel_id' => $selectedClass->id, 'student_id' => $oldPlacementOnly->id, 'status' => 'active', 'started_at' => now()]);
        StudentPlacement::query()->create(['academic_year_id' => $activeYear->id, 'rombel_id' => $selectedClass->id, 'student_id' => $inactivePlacementOnly->id, 'status' => 'inactive', 'started_at' => now()]);
        StudentPlacement::query()->create(['academic_year_id' => $activeYear->id, 'rombel_id' => $inactiveClass->id, 'student_id' => $inactivePlacementOnly->id, 'status' => 'active', 'started_at' => now()]);

        $this->actingAs($admin)
            ->get('/students/cards?rombel_id='.$selectedClass->id)
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('students.data', fn ($students) => $students->pluck('full_name')->all() === ['Siswa Terpilih'])
                ->where('filters.rombel_id', (string) $selectedClass->id)
                ->where('filterOptions.classes', [
                    ['value' => (string) $selectedClass->id, 'label' => 'VII-A'],
                    ['value' => (string) $otherClass->id, 'label' => 'VII-B'],
                ]));

        $this->actingAs($admin)
            ->get('/students/cards?rombel_id='.$inactiveClass->id)
            ->assertInertia(fn ($page) => $page
                ->where('students.total', 4)
                ->where('filterOptions.classes', fn ($classes) => $classes->pluck('value')->all() === [(string) $selectedClass->id, (string) $otherClass->id]));
    }

    public function test_student_cards_has_no_class_options_or_class_filter_without_active_year(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole('Super Admin');
        $year = AcademicYear::query()->create(['year' => '2025/2026', 'status' => 'inactive']);
        $rombel = Rombel::factory()->create();
        $student = Student::factory()->create(['full_name' => 'Siswa Tahun Nonaktif']);
        StudentPlacement::query()->create(['academic_year_id' => $year->id, 'rombel_id' => $rombel->id, 'student_id' => $student->id, 'status' => 'active', 'started_at' => now()]);

        $this->actingAs($admin)
            ->get('/students/cards?rombel_id='.$rombel->id)
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('students.total', 1)
                ->where('filterOptions.classes', [])
                ->missing('filters.rombel_id'));
    }

    public function test_student_cards_excel_export_applies_filters_and_uses_active_placement_for_all_matching_students(): void
    {
        $printer = User::factory()->create();
        $printer->givePermissionTo('student.card.print');
        $year = AcademicYear::query()->create(['year' => '2026/2027', 'status' => 'active']);
        $oldYear = AcademicYear::query()->create(['year' => '2025/2026', 'status' => 'inactive']);
        $activeClass = Rombel::factory()->create(['name' => 'VII Aktif', 'code' => '7A']);
        $otherClass = Rombel::factory()->create(['name' => 'VI Lama', 'code' => '6B']);
        $otherActiveClass = Rombel::factory()->create(['name' => 'VII Lain', 'code' => '7B']);
        $matching = Student::factory()->create(['nisn' => '112233', 'full_name' => 'Target Siswa', 'gender' => 'L', 'tahun_angkatan' => 2025, 'photo_path' => 'siswa.jpg']);
        $matchingSecond = Student::factory()->create(['nisn' => '778899', 'full_name' => 'Target Siswa Kedua', 'gender' => 'L', 'tahun_angkatan' => 2025, 'photo_path' => 'siswa-kedua.jpg']);
        Student::factory()->create(['full_name' => 'Target Putri', 'gender' => 'P', 'tahun_angkatan' => 2025, 'photo_path' => 'ada.jpg']);
        Student::factory()->create(['full_name' => 'Target Tanpa Foto', 'gender' => 'L', 'tahun_angkatan' => 2025, 'photo_path' => null]);
        $otherClassStudent = Student::factory()->create(['full_name' => 'Target Kelas Lain', 'gender' => 'L', 'tahun_angkatan' => 2025, 'photo_path' => 'ada.jpg']);
        $oldYearStudent = Student::factory()->create(['full_name' => 'Target Tahun Lama', 'gender' => 'L', 'tahun_angkatan' => 2025, 'photo_path' => 'ada.jpg']);
        $inactiveStudent = Student::factory()->create(['full_name' => 'Target Penempatan Nonaktif', 'gender' => 'L', 'tahun_angkatan' => 2025, 'photo_path' => 'ada.jpg']);

        StudentPlacement::query()->create(['academic_year_id' => $oldYear->id, 'rombel_id' => $otherClass->id, 'student_id' => $matching->id, 'status' => 'active', 'started_at' => now()]);
        StudentPlacement::query()->create(['academic_year_id' => $year->id, 'rombel_id' => $activeClass->id, 'student_id' => $matching->id, 'status' => 'active', 'started_at' => now()]);

        StudentPlacement::query()->create(['academic_year_id' => $year->id, 'rombel_id' => $activeClass->id, 'student_id' => $matchingSecond->id, 'status' => 'active', 'started_at' => now()]);
        StudentPlacement::query()->create(['academic_year_id' => $year->id, 'rombel_id' => $otherActiveClass->id, 'student_id' => $otherClassStudent->id, 'status' => 'active', 'started_at' => now()]);
        StudentPlacement::query()->create(['academic_year_id' => $oldYear->id, 'rombel_id' => $activeClass->id, 'student_id' => $oldYearStudent->id, 'status' => 'active', 'started_at' => now()]);
        StudentPlacement::query()->create(['academic_year_id' => $year->id, 'rombel_id' => $activeClass->id, 'student_id' => $inactiveStudent->id, 'status' => 'inactive', 'started_at' => now()]);
        $response = $this->actingAs($printer)->get('/students/cards/download?search=Target&gender=L&tahun_angkatan=2025&photo=yes&rombel_id='.$activeClass->id.'&per_page=1')
            ->assertOk()
            ->assertHeader('Content-Type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet')
            ->assertHeader('Cache-Control', 'no-store, private')
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('Content-Disposition', 'attachment; filename=data-kartu-pelajar.xlsx');

        ob_start();
        $response->sendContent();
        $content = ob_get_clean();
        $path = tempnam(sys_get_temp_dir(), 'student-export-test-');
        file_put_contents($path, $content);
        $archive = new \ZipArchive;
        $this->assertTrue($archive->open($path) === true);
        $sheet = simplexml_load_string($archive->getFromName('xl/worksheets/sheet1.xml'));
        $archive->close();
        @unlink($path);
        $this->assertNotFalse($sheet);
        $sheet->registerXPathNamespace('x', 'http://schemas.openxmlformats.org/spreadsheetml/2006/main');
        $rowValues = [];
        foreach ($sheet->xpath('//x:sheetData/x:row') as $row) {
            $values = [];
            foreach ($row->c as $cell) {
                $column = ord($cell['r'][0]) - ord('A');
                $values[$column] = isset($cell->is->t) ? (string) $cell->is->t : (string) ($cell->v ?? '');
            }
            ksort($values);
            $rowValues[] = array_values($values);
        }
        $this->assertSame(['NISN', 'Nama', 'Kelas'], $rowValues[3]);
        $this->assertSame(['112233', 'Target Siswa', 'VII Aktif'], $rowValues[4]);
        $this->assertSame(['778899', 'Target Siswa Kedua', 'VII Aktif'], $rowValues[5]);
        $this->assertCount(6, $rowValues);
    }

    public function test_student_cards_excel_export_requires_print_permission(): void
    {
        $viewer = User::factory()->create();
        $viewer->givePermissionTo('student.card.view');
        $printer = User::factory()->create();
        $printer->givePermissionTo('student.card.print');

        $this->actingAs($viewer)->get('/students/cards/download')->assertForbidden();
        $this->actingAs($printer)->get('/students/cards/download')->assertOk();
    }

    public function test_student_cards_photo_filter_defaults_to_all_and_filters_present_and_missing_paths(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole('Super Admin');
        Student::factory()->create(['full_name' => 'Foto Ada', 'photo_path' => 'students/1/photo.jpg']);
        Student::factory()->create(['full_name' => 'Foto Kosong', 'photo_path' => '']);
        Student::factory()->create(['full_name' => 'Tanpa Foto', 'photo_path' => null]);

        $this->actingAs($admin)->get('/students/cards')
            ->assertInertia(fn ($page) => $page
                ->where('students.total', 3)
                ->missing('filters.photo'));

        $this->actingAs($admin)->get('/students/cards?photo=yes')
            ->assertInertia(fn ($page) => $page
                ->where('students.data', fn ($students) => $students->pluck('full_name')->all() === ['Foto Ada'])
                ->where('filters.photo', 'yes'));

        $this->actingAs($admin)->get('/students/cards?photo=no')
            ->assertInertia(fn ($page) => $page
                ->where('students.data', fn ($students) => $students->pluck('full_name')->all() === ['Foto Kosong', 'Tanpa Foto']));

        $this->actingAs($admin)->get('/students/cards?photo=invalid')
            ->assertInertia(fn ($page) => $page->where('students.total', 3));
    }

    public function test_student_cards_ignores_invalid_or_unselected_tahun_angkatan_filter(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole('Super Admin');
        Student::factory()->create(['full_name' => 'Siswa 2024', 'tahun_angkatan' => 2024]);
        Student::factory()->create(['full_name' => 'Siswa 2025', 'tahun_angkatan' => 2025]);

        $this->actingAs($admin)
            ->get('/students/cards?tahun_angkatan=not-a-year&per_page=10')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('students.total', 2)
                ->where('filterOptions.angkatans', [2024, 2025]));
    }

    public function test_student_cards_has_a_dedicated_read_only_route_and_table_surface(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole('Super Admin');
        Student::factory()->create(['full_name' => 'Siswa Kartu']);

        $this->actingAs($admin)
            ->get('/students/cards?search=kartu&per_page=1')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('students/cards')
                ->where('students.data.0.full_name', 'Siswa Kartu')
                ->where('students.per_page', 1)
                ->where('filters.search', 'kartu'));
    }

    public function test_student_cards_page_omits_status_filter_and_table_column(): void
    {
        $source = file_get_contents(resource_path('js/pages/students/cards.tsx'));

        $this->assertIsString($source);
        $this->assertStringNotContainsString("id: 'status'", $source);
        $this->assertStringNotContainsString('<Label>Status</Label>', $source);
        $this->assertStringNotContainsString('filterOptions.statuses', $source);
        $this->assertStringNotContainsString('params.status', $source);
        $this->assertStringContainsString('params.gender = gender', $source);
        $this->assertStringContainsString('params.tahun_angkatan = tahunAngkatan', $source);
    }

    public function test_student_cards_print_uses_active_list_filters_and_card_download_surface(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole('Super Admin');
        Student::factory()->create(['full_name' => 'Siswa Cetak 2024', 'tahun_angkatan' => 2024, 'gender' => 'L', 'status' => 'active']);
        Student::factory()->create(['full_name' => 'Siswa Cetak 2025', 'tahun_angkatan' => 2025, 'gender' => 'L', 'status' => 'active']);

        $this->actingAs($admin)
            ->get('/students/cards/print?search=Cetak&gender=L&status=active&tahun_angkatan=2025')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('students/cards-print')
                ->where('students.0.student.full_name', 'Siswa Cetak 2025')
                ->where('filters.search', 'Cetak')
                ->where('filters.tahun_angkatan', '2025'));

        $source = file_get_contents(resource_path('js/pages/students/cards-print.tsx'));
        $cardsSource = file_get_contents(resource_path('js/pages/students/cards.tsx'));
        $this->assertIsString($source);
        $this->assertIsString($cardsSource);
        $this->assertStringContainsString("import { StudentCardVisual } from '@/components/student-card-visual';", $source);
        $this->assertStringContainsString('StudentCardVisual', $source);
        $this->assertStringContainsString("header: 'Jenis Kelamin'", $cardsSource);
        $this->assertStringNotContainsString('<TableHead>Gender</TableHead>', $cardsSource);
        $this->assertStringContainsString('StudentCardVisual', $source);
        $visualSource = file_get_contents(resource_path('js/components/student-card-visual.tsx'));
        $this->assertIsString($visualSource);
        $this->assertStringContainsString('return `${nis?.trim() || \'-\'} / ${nisn?.trim() || \'-\'}`;', $visualSource);
        $this->assertStringContainsString('application/zip', $source);
        $this->assertStringContainsString('downloadCards', $source);
        $this->assertStringContainsString('Contoh kartu pelajar', $source);
        $this->assertStringContainsString('index === 0', $source);
        $this->assertStringContainsString('aria-hidden={index > 0 ? true : undefined}', $source);
        $this->assertStringContainsString("import { StudentCardVisual } from '@/components/student-card-visual';", $source);
        $this->assertStringContainsString('aria-live="polite"', $source);
        $this->assertStringContainsString('Menyiapkan kartu pelajar', $source);
        $this->assertStringContainsString('setIsDownloading(false)', $source);
        $this->assertStringContainsString('toast.error', $source);
        $this->assertStringNotContainsString('window.print()', $source);
    }

    public function test_student_cards_print_photo_filter_only_includes_students_with_photos(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole('Super Admin');
        Student::factory()->create(['full_name' => 'Foto Cetak', 'photo_path' => 'students/1/photo.jpg']);
        Student::factory()->create(['full_name' => 'Tanpa Foto Cetak', 'photo_path' => null]);

        $this->actingAs($admin)
            ->get('/students/cards/print?photo=yes')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('students/cards-print')
                ->where('students', fn ($students) => $students->count() === 1
                    && $students->first()['student']['full_name'] === 'Foto Cetak')
                ->where('filters.photo', 'yes'));
    }

    public function test_student_cards_print_uses_selected_class_and_preserves_filter(): void
    {
        $printer = User::factory()->create();
        $printer->givePermissionTo('student.card.print');
        $year = AcademicYear::query()->create(['year' => '2026/2027', 'status' => 'active']);
        $oldYear = AcademicYear::query()->create(['year' => '2025/2026', 'status' => 'inactive']);
        $selectedClass = Rombel::factory()->create(['name' => 'VII-A']);
        $otherClass = Rombel::factory()->create(['name' => 'VII-B']);
        $selected = Student::factory()->create(['full_name' => 'Siswa Cetak Terpilih']);
        $other = Student::factory()->create(['full_name' => 'Siswa Cetak Lain']);
        $oldYearStudent = Student::factory()->create(['full_name' => 'Siswa Cetak Tahun Lama']);

        StudentPlacement::query()->create(['academic_year_id' => $year->id, 'rombel_id' => $selectedClass->id, 'student_id' => $selected->id, 'status' => 'active', 'started_at' => now()]);
        StudentPlacement::query()->create(['academic_year_id' => $year->id, 'rombel_id' => $otherClass->id, 'student_id' => $other->id, 'status' => 'active', 'started_at' => now()]);
        StudentPlacement::query()->create(['academic_year_id' => $oldYear->id, 'rombel_id' => $selectedClass->id, 'student_id' => $oldYearStudent->id, 'status' => 'active', 'started_at' => now()]);

        $this->actingAs($printer)
            ->get('/students/cards/print?rombel_id='.$selectedClass->id)
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('students/cards-print')
                ->where('students', fn ($students) => $students->count() === 1
                    && $students->first()['student']['id'] === $selected->id)
                ->where('filters.rombel_id', (string) $selectedClass->id));

        $source = file_get_contents(resource_path('js/pages/students/cards-print.tsx'));
        $this->assertIsString($source);
        $this->assertStringContainsString('rombel_id?: string;', $source);
    }

    public function test_student_cards_print_has_a_dedicated_print_surface_with_all_students(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole('Super Admin');
        Student::factory()->create(['full_name' => 'Siswa Cetak']);

        $this->actingAs($admin)
            ->get('/students/cards/print')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('students/cards-print')
                ->where('students.0.student.full_name', 'Siswa Cetak')
                ->where('students.0.qrCode', null));
    }

    public function test_kesiswaan_can_view_and_download_student_cards_without_master_student_access(): void
    {
        $kesiswaan = User::factory()->create();
        $kesiswaan->assignRole('Kesiswaan');
        $student = Student::factory()->create();

        $this->actingAs($kesiswaan)->get('/students/cards')->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('auth.permissions', fn ($permissions): bool => $permissions->contains('student.card.print')));
        $this->actingAs($kesiswaan)->get("/students/cards/{$student->id}")->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('auth.permissions', fn ($permissions): bool => $permissions->contains('student.card.print')));
        $this->actingAs($kesiswaan)->get('/students')->assertForbidden();
        $this->actingAs($kesiswaan)->get('/students/create')->assertForbidden();
        $this->actingAs($kesiswaan)->get('/students/cards/print')->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('students/cards-print')
                ->where('students.0.student.id', $student->id));
        $this->assertTrue($kesiswaan->can('student.card.view'));
        $this->assertTrue($kesiswaan->can('student.card.print'));
        $this->assertFalse($kesiswaan->can('student.view'));
        $this->assertFalse($kesiswaan->can('student.create'));
        $this->assertFalse($kesiswaan->can('student.update'));
        $this->assertFalse($kesiswaan->can('student.delete'));
    }

    public function test_card_routes_are_separate_from_master_student_permission(): void
    {
        $viewer = User::factory()->create();
        $viewer->givePermissionTo('student.card.view');
        $student = Student::factory()->create();

        $this->actingAs($viewer)->get('/students/cards')->assertOk();
        $this->actingAs($viewer)->get("/students/cards/{$student->id}")->assertOk();
        $this->actingAs($viewer)->get('/students')->assertForbidden();
    }

    public function test_student_card_print_requires_print_permission(): void
    {
        $viewer = User::factory()->create();
        $viewer->givePermissionTo('student.card.view');
        $printer = User::factory()->create();
        $printer->givePermissionTo('student.card.print');

        $this->actingAs($viewer)->get('/students/cards/print')->assertForbidden();
        $this->actingAs($printer)->get('/students/cards/print')->assertOk();
    }
}
