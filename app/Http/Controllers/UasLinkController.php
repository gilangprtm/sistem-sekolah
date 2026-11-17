<?php

namespace App\Http\Controllers;

use App\Http\Requests\UasLinkRequest;
use App\Models\AcademicPeriod;
use App\Models\AcademicYear;
use App\Models\Student;
use App\Models\StudentExamAttempt;
use App\Models\Subject;
use App\Models\UasLink;
use App\Services\StudentExamAttemptService;
use App\Support\TableSort;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class UasLinkController extends Controller
{
    public function index(Request $request): Response
    {
        $request->validate(['monitor_search' => ['nullable', 'string', 'max:100']]);
        $activeYear = $this->activeYear();
        $years = AcademicYear::query()->orderByDesc('id')->get(['id', 'year']);
        $hasYearFilter = $request->query->has('academic_year_id');
        $selectedYearId = $hasYearFilter
            ? ($request->integer('academic_year_id') ?: null)
            : $activeYear?->id;
        $activePeriod = $activeYear?->periods()->where('status', 'active')->latest('id')->first();
        $search = $request->string('search')->trim()->toString();
        $category = in_array($request->query('category'), ['UTS', 'UAS'], true)
            ? $request->query('category')
            : 'UAS';
        $links = UasLink::query()
            ->with([
                'academicYear:id,year',
                'academicPeriod:id,name,code',
                'subject:id,code,name',
            ])
            ->where('category', $category)
            ->when(! $hasYearFilter && $activeYear !== null && $activePeriod !== null, function ($query) use ($activeYear, $activePeriod): void {
                $query->where('academic_year_id', $activeYear->id)
                    ->where('academic_period_id', $activePeriod->id);
            })
            ->when(! $hasYearFilter && ($activeYear === null || $activePeriod === null), fn ($query) => $query->whereRaw('1 = 0'))
            ->when($hasYearFilter && $selectedYearId !== null, fn ($query) => $query->where('academic_year_id', $selectedYearId))
            ->when($search !== '', fn ($query) => $query->whereHas('subject', function ($subjectQuery) use ($search): void {
                $subjectQuery->where('name', 'like', "%{$search}%")
                    ->orWhere('code', 'like', "%{$search}%");
            }))
            ->latest('id')
            ->tap(fn ($query) => TableSort::apply($query, $request, 'uas', [
                'category' => 'category', 'grade-level' => 'grade_level', 'link' => 'link', 'opens-at' => 'opens_at',
                'subject' => Subject::query()->select('name')->whereColumn('m_subjects.id', 'tr_curriculum_uas_links.subject_id'),
                'academic-year' => AcademicYear::query()->select('year')->whereColumn('m_academic_years.id', 'tr_curriculum_uas_links.academic_year_id'),
                'academic-period' => AcademicPeriod::query()->select('name')->whereColumn('m_academic_periods.id', 'tr_curriculum_uas_links.academic_period_id'),
            ]))
            ->paginate(min(max($request->integer('per_page', 10), 1), 50))
            ->withQueryString()
            ->through(fn (UasLink $link): array => [
                'id' => $link->id,
                'category' => $link->category,
                'grade_level' => $link->grade_level,
                'academic_year' => $link->academicYear?->year,
                'academic_period' => $link->academicPeriod?->name,
                'subject' => $link->subject?->only(['id', 'code', 'name']),
                'link' => $link->link,
                'opens_at' => $link->opens_at === null
                    ? null
                    : CarbonImmutable::parse((string) $link->opens_at)->setTimezone('Asia/Makassar')->format('Y-m-d H:i'),
            ]);
        $monitoringLinkId = $request->integer('monitor_uas_link_id') ?: null;
        $monitoring = null;
        $monitorSearch = $request->string('monitor_search')->trim()->toString();

        if ($monitoringLinkId !== null && $activeYear !== null && $activePeriod !== null) {
            $monitoringLink = UasLink::query()
                ->with('subject:id,code,name')
                ->whereKey($monitoringLinkId)
                ->where('category', $category)
                ->where('academic_year_id', $activeYear->id)
                ->where('academic_period_id', $activePeriod->id)
                ->when($search !== '', fn ($query) => $query->whereHas('subject', function ($subjectQuery) use ($search): void {
                    $subjectQuery->where('name', 'like', "%{$search}%")
                        ->orWhere('code', 'like', "%{$search}%");
                }))
                ->first();

            if ($monitoringLink !== null) {
                $eligibleAttempts = $monitoringLink->examAttempts()
                    ->where('status', 'locked')
                    ->whereIn('interruption_count', [3, 4]);
                $monitoring = [
                    'uas_link_id' => $monitoringLink->id,
                    'monitor_search' => $monitorSearch,
                    'locked_count' => (clone $eligibleAttempts)->count(),
                    'subject' => $monitoringLink->subject?->only(['id', 'code', 'name']),
                    'attempts' => StudentExamAttempt::query()
                        ->where('uas_link_id', $monitoringLink->id)
                        ->where('status', 'locked')
                        ->whereIn('interruption_count', [3, 4])
                        ->whereHas('student', fn ($query) => $query->whereLike('full_name', '%'.$monitorSearch.'%'))
                        ->with('student:id,user_id,full_name')
                        ->latest('id')
                        ->tap(fn ($query) => TableSort::apply($query, $request, 'uas_monitor', [
                            'student-name' => Student::query()->select('full_name')->whereColumn('m_students.id', 'tr_curriculum_exam_attempts.student_id'),
                        ]))
                        ->paginate(min(max($request->integer('monitor_per_page', 10), 1), 50), ['*'], 'monitor_page')
                        ->withQueryString()
                        ->through(fn ($attempt): array => [
                            'id' => $attempt->id,
                            'student_name' => $attempt->student?->full_name,
                            'interruption_count' => $attempt->interruption_count,
                        ]),
                ];
            }
        }

        return Inertia::render('uas/index', [
            'monitoring' => $monitoring,
            'links' => $links,
            'category' => $category,
            'activeContext' => $activeYear === null || $activePeriod === null ? null : [
                'academic_year_id' => $activeYear->id,
                'academic_year' => $activeYear->year,
                'academic_period_id' => $activePeriod->id,
                'academic_period' => $activePeriod->name,
            ],
            'years' => $years,
            'subjects' => Subject::query()->where('status', 'active')->orderBy('name')->get(['id', 'code', 'name']),
            'filters' => [
                'academic_year_id' => $selectedYearId,
                'has_year_filter' => $hasYearFilter,
                'category' => $category,
                ...$request->only(['search', 'per_page']),
            ],
        ]);
    }

    public function unlockAll(Request $request, UasLink $uasLink, StudentExamAttemptService $service): RedirectResponse
    {
        $data = $request->validate([
            'category' => ['required', 'in:UTS,UAS'],
            'page' => ['nullable', 'integer', 'min:1'],
            'academic_year_id' => ['sometimes', 'nullable', 'integer'],
            'search' => ['nullable', 'string', 'max:100'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:50'],
            'monitor_search' => ['nullable', 'string', 'max:100'],
            'monitor_per_page' => ['nullable', 'integer', 'min:1', 'max:50'],
        ]);
        [$year, $period] = $this->activeContext();

        abort_unless(
            $uasLink->academic_year_id === $year->id
                && $uasLink->academic_period_id === $period->id
                && $uasLink->category === $data['category'],
            404,
        );

        $search = trim($data['search'] ?? '');
        abort_if($search !== '' && ! $uasLink->subject()->where(function ($query) use ($search): void {
            $query->where('name', 'like', "%{$search}%")->orWhere('code', 'like', "%{$search}%");
        })->exists(), 404);

        $service->unlockAll($uasLink, $request->user()->id);
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Semua percobaan siswa terkunci berhasil dibuka kembali.']);
        $query = [
            'category' => $data['category'],
            'page' => $data['page'] ?? 1,
            'per_page' => $data['per_page'] ?? 10,
            'monitor_uas_link_id' => $uasLink->id,
            'monitor_page' => 1,
            'monitor_per_page' => $data['monitor_per_page'] ?? 10,
        ];

        foreach (['academic_year_id', 'search', 'monitor_search'] as $key) {
            if (array_key_exists($key, $data)) {
                $query[$key] = $data[$key] ?? '';
            }
        }

        return redirect()->route('uas.index', $query);
    }

    public function store(UasLinkRequest $request): RedirectResponse
    {
        [$year, $period] = $this->activeContext();
        $this->ensureSubjectContext($request->integer('subject_id'), $period);
        UasLink::query()->updateOrCreate(
            [
                'academic_year_id' => $year->id,
                'academic_period_id' => $period->id,
                'subject_id' => $request->integer('subject_id'),
                'category' => $request->validated('category'),
                'grade_level' => $request->validated('grade_level'),
            ],
            [
                'link' => $request->validated('link'),
                'opens_at' => $this->openingInstant($request),
            ],
        );

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Link UAS berhasil disimpan.']);

        return redirect()->route('uas.index', ['category' => $request->validated('category')]);
    }

    public function destroy(Request $request, UasLink $uasLink): RedirectResponse
    {
        $uasLink->delete();

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Link UAS berhasil dihapus.']);
        $query = $request->only(['academic_year_id', 'search', 'per_page', 'page']);
        $category = $request->input('category');

        if (in_array($category, ['UTS', 'UAS'], true)) {
            $query['category'] = $category;
        }

        return redirect()->route('uas.index', $query);
    }

    public function update(UasLinkRequest $request, UasLink $uasLink): RedirectResponse
    {
        [$year, $period] = $this->activeContext();
        $this->ensureSubjectContext($request->integer('subject_id'), $period);
        $uasLink->update([
            'academic_year_id' => $year->id,
            'academic_period_id' => $period->id,
            'subject_id' => $request->integer('subject_id'),
            'category' => $request->validated('category'),
            'grade_level' => $request->validated('grade_level'),
            'link' => $request->validated('link'),
            'opens_at' => $this->openingInstant($request),
        ]);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Link UAS berhasil diperbarui.']);

        return redirect()->route('uas.index', ['category' => $request->validated('category')]);
    }

    /** @return array{0: AcademicYear, 1: AcademicPeriod} */
    private function activeContext(): array
    {
        $year = $this->activeYear();
        $period = $year?->periods()->where('status', 'active')->latest('id')->first();

        if ($year === null || $period === null) {
            throw ValidationException::withMessages(['subject_id' => 'Tahun Ajaran dan semester aktif belum tersedia.']);
        }

        return [$year, $period];
    }

    private function activeYear(): ?AcademicYear
    {
        return AcademicYear::query()->where('status', 'active')->latest('id')->first();
    }

    private function openingInstant(UasLinkRequest $request): ?string
    {
        $date = $request->validated('opens_at_date');
        $time = $request->validated('opens_at_time');

        if ($date === null || $time === null) {
            return null;
        }

        return CarbonImmutable::createFromFormat('!Y-m-d H:i', "{$date} {$time}", 'Asia/Makassar')->utc()->toDateTimeString();
    }

    private function ensureSubjectContext(int $subjectId, AcademicPeriod $period): void
    {
        if (! Subject::query()->whereKey($subjectId)->where('status', 'active')->exists()) {
            throw ValidationException::withMessages(['subject_id' => 'Mata Pelajaran aktif tidak ditemukan.']);
        }

        if ($period->status !== 'active' || $period->academicYear?->status !== 'active') {
            throw ValidationException::withMessages(['subject_id' => 'Link UAS hanya dapat dikelola pada konteks aktif.']);
        }
    }
}
