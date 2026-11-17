import { Head, router } from '@inertiajs/react';
import { ExternalLink, Plus, Search, Trash2 } from 'lucide-react';
import { useState } from 'react';
import DataTableShell from '@/components/data-table/data-table-shell';
import type { DataTableColumn } from '@/components/data-table/data-table-shell';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import SearchableCombobox from '@/components/searchable-combobox';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { DropdownMenuItem } from '@/components/ui/dropdown-menu';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import ModalShell from '@/components/ui/modal-shell';
import useTableSort, { preserveTableSort } from '@/hooks/use-table-sort';
import AppLayout from '@/layouts/app-layout';
import { index, unlockAll } from '@/routes/uas';
import type { BreadcrumbItem } from '@/types';

type Subject = { id: number; code: string; name: string };
type UasLink = {
    id: number;
    category: 'UTS' | 'UAS';
    grade_level: 'VII' | 'VIII' | 'IX' | null;
    academic_year: string;
    academic_period: string;
    subject: Subject;
    link: string;
    opens_at: string | null;
};
type MonitoringAttempt = {
    id: number;
    student_name: string | null;
    interruption_count: number;
};
type Monitoring = {
    uas_link_id: number;
    monitor_search: string;
    locked_count: number;
    subject: Subject;
    attempts: {
        data: MonitoringAttempt[];
        current_page: number;
        last_page: number;
        per_page: number;
        total: number;
    };
};
type Props = {
    links: {
        data: UasLink[];
        current_page: number;
        last_page: number;
        per_page: number;
        total: number;
    };
    monitoring: Monitoring | null;
    activeContext: {
        academic_year_id: number;
        academic_year: string;
        academic_period_id: number;
        academic_period: string;
    } | null;
    subjects: Subject[];
    years: { id: number; year: string }[];
    category: 'UTS' | 'UAS';
    filters: {
        academic_year_id?: number;
        has_year_filter: boolean;
        category?: 'UTS' | 'UAS';
        search?: string;
        per_page?: number;
    };
};
const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Ujian', href: '/kurikulum/ujian' },
];

export default function UasIndex({
    links,
    monitoring,
    activeContext,
    subjects,
    years,
    category,
    filters,
}: Props) {
    const linkSort = useTableSort('uas');
    const monitorSort = useTableSort('uas_monitor', 'monitor_page');
    const [selected, setSelected] = useState<number[]>([]);
    const [open, setOpen] = useState(false);
    const [editing, setEditing] = useState<UasLink | null>(null);
    const [subjectId, setSubjectId] = useState('');
    const [examCategory, setExamCategory] = useState<'UTS' | 'UAS'>(category);
    const [gradeLevel, setGradeLevel] = useState('');
    const [url, setUrl] = useState('');
    const [opensAtDate, setOpensAtDate] = useState('');
    const [opensAtTime, setOpensAtTime] = useState('');
    const [search, setSearch] = useState(filters.search ?? '');
    const [activeCategory, setActiveCategory] = useState<'UTS' | 'UAS'>(
        category,
    );
    const [yearId, setYearId] = useState(
        filters.academic_year_id?.toString() ?? '',
    );
    const [deleteTarget, setDeleteTarget] = useState<UasLink | null>(null);
    const [monitorTarget, setMonitorTarget] = useState<UasLink | null>(null);
    const [unlockTarget, setUnlockTarget] = useState<MonitoringAttempt | null>(
        null,
    );
    const [unlockReason, setUnlockReason] = useState('');
    const [unlockError, setUnlockError] = useState('');
    const [unlockProcessing, setUnlockProcessing] = useState(false);
    const [bulkUnlockOpen, setBulkUnlockOpen] = useState(false);
    const [monitorLoading, setMonitorLoading] = useState(false);
    const [bulkUnlockError, setBulkUnlockError] = useState('');
    const [monitoringVisible, setMonitoringVisible] = useState(
        new URLSearchParams(window.location.search).has('monitor_uas_link_id'),
    );
    const [errors, setErrors] = useState<Record<string, string>>({});
    const [processing, setProcessing] = useState(false);
    const filterParams = (): Record<string, string> => ({
        category: activeCategory,
        academic_year_id: yearId,
        ...(search ? { search } : {}),
    });
    const navigate = (params: Record<string, string | number>) =>
        router.get('/kurikulum/ujian', preserveTableSort(params), {
            preserveState: true,
            preserveScroll: true,
            replace: true,
        });
    const appliedContext = (): Record<string, string | number> => ({
        category,
        ...(filters.has_year_filter
            ? { academic_year_id: filters.academic_year_id ?? '' }
            : {}),
        search: filters.search ?? '',
        page: links.current_page,
        per_page: links.per_page,
    });
    const navigateMonitor = (
        params: Record<string, string | number>,
        closing = false,
    ) => {
        if (unlockProcessing || monitorLoading) {
            return;
        }

        setMonitorLoading(true);
        setBulkUnlockError('');
        router.get(
            index.url(),
            preserveTableSort({
                ...appliedContext(),
                ...(!closing
                    ? {
                          monitor_uas_link_id: monitoring?.uas_link_id ?? '',
                          monitor_search: monitoring?.monitor_search ?? '',
                          monitor_per_page: monitoring?.attempts.per_page ?? 10,
                      }
                    : {}),
                ...params,
            }),
            {
                preserveState: true,
                preserveScroll: true,
                replace: true,
                onError: () =>
                    setBulkUnlockError(
                        'Monitoring tidak dapat dimuat. Tutup dan buka kembali monitoring.',
                    ),
                onFinish: () => setMonitorLoading(false),
            },
        );
    };
    const options = subjects.map((subject) => ({
        value: String(subject.id),
        label: `${subject.code} — ${subject.name}`,
    }));
    const openCreate = () => {
        setEditing(null);
        setExamCategory(activeCategory);
        setSubjectId('');
        setGradeLevel('');
        setUrl('');
        setOpensAtDate('');
        setOpensAtTime('');
        setErrors({});
        setOpen(true);
    };
    const openEdit = (link: UasLink) => {
        setEditing(link);
        setExamCategory(link.category);
        setSubjectId(String(link.subject.id));
        setGradeLevel(link.grade_level ?? '');
        setUrl(link.link);
        setOpensAtDate(link.opens_at?.slice(0, 10) ?? '');
        setOpensAtTime(link.opens_at?.slice(11, 16) ?? '');
        setErrors({});
        setOpen(true);
    };
    const columns: DataTableColumn<UasLink>[] = [
        {
            id: 'category',
            sortKey: 'category',
            header: 'Kategori',
            cell: (item) => item.category,
        },
        {
            id: 'grade-level',
            sortKey: 'grade-level',
            header: 'Jenjang',
            cell: (item) => item.grade_level ?? 'Belum ditentukan',
        },
        {
            id: 'subject',
            sortKey: 'subject',
            header: 'Mata Pelajaran',
            cell: (item) => (
                <>
                    <span className="font-medium">{item.subject.name}</span>
                    <span className="ml-2 text-muted-foreground">
                        {item.subject.code}
                    </span>
                </>
            ),
        },
        {
            id: 'academic-year',
            sortKey: 'academic-year',
            header: 'Tahun Ajaran',
            cell: (item) => item.academic_year,
        },
        {
            id: 'academic-period',
            sortKey: 'academic-period',
            header: 'Semester',
            cell: (item) => item.academic_period,
        },
        {
            id: 'link',
            header: 'Google Form',
            cell: (item) => (
                <a
                    href={item.link}
                    target="_blank"
                    rel="noopener noreferrer"
                    className="inline-flex items-center gap-1 text-primary underline"
                >
                    Buka Form <ExternalLink className="size-3" />
                </a>
            ),
        },
        {
            id: 'opens-at',
            sortKey: 'opens-at',
            header: 'Waktu Ujian',
            cell: (item) => item.opens_at ?? 'Langsung tersedia',
        },
    ];
    const monitoringColumns: DataTableColumn<MonitoringAttempt>[] = [
        {
            id: 'student-name',
            sortKey: 'student-name',
            header: 'Nama Siswa',
            cell: (attempt) => attempt.student_name ?? 'Siswa',
        },
    ];

    const submit = () => {
        setProcessing(true);
        const data = {
            category: examCategory,
            grade_level: gradeLevel,
            subject_id: subjectId,
            link: url,
            opens_at_date: opensAtDate,
            opens_at_time: opensAtTime,
        };
        const callbacks = {
            preserveScroll: true,
            onSuccess: () => setOpen(false),
            onError: setErrors,
            onFinish: () => setProcessing(false),
        };

        if (editing) {
            router.patch(`/kurikulum/ujian/${editing.id}`, data, callbacks);
        } else {
            router.post('/kurikulum/ujian', data, callbacks);
        }
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Ujian" />
            <div className="flex h-full flex-1 flex-col gap-4 rounded-xl p-4">
                <div className="flex flex-col gap-4 md:flex-row md:items-center md:justify-between">
                    <Heading
                        variant="small"
                        title="Ujian"
                        description="Kelola data UTS dan UAS berdasarkan Tahun Ajaran."
                    />
                    <Button
                        onClick={openCreate}
                        className="w-full md:w-auto md:shrink-0"
                        disabled={!activeContext || subjects.length === 0}
                    >
                        <Plus />
                        Tambah Ujian
                    </Button>
                </div>
                <div className="rounded-xl border p-4">
                    {activeContext ? (
                        <p className="text-sm">
                            <span className="text-muted-foreground">
                                Tahun Ajaran:
                            </span>{' '}
                            {activeContext.academic_year}{' '}
                            <span className="mx-2 text-muted-foreground">
                                ·
                            </span>
                            <span className="text-muted-foreground">
                                Semester:
                            </span>{' '}
                            {activeContext.academic_period}
                        </p>
                    ) : (
                        <p className="text-sm text-destructive">
                            Tahun Ajaran dan semester aktif belum tersedia.
                        </p>
                    )}
                </div>
                <div className="grid gap-4 rounded-xl border p-4">
                    <div className="flex flex-wrap items-end gap-3">
                        <div className="grid min-w-0 flex-[2_1_18rem] gap-2">
                            <Label htmlFor="uas-search">Search</Label>
                            <div className="relative">
                                <Search className="absolute top-2.5 left-2.5 h-4 w-4 text-muted-foreground" />
                                <Input
                                    id="uas-search"
                                    value={search}
                                    onChange={(event) =>
                                        setSearch(event.target.value)
                                    }
                                    onKeyDown={(event) =>
                                        event.key === 'Enter' &&
                                        navigate({
                                            ...filterParams(),
                                            page: 1,
                                            per_page: links.per_page,
                                        })
                                    }
                                    placeholder="Mata pelajaran..."
                                    className="pl-8"
                                />
                            </div>
                        </div>
                        <div className="grid min-w-0 flex-[1_1_12rem] gap-2">
                            <Label>Kategori</Label>
                            <SearchableCombobox
                                value={activeCategory}
                                options={(['UTS', 'UAS'] as const).map(
                                    (examCategory) => ({
                                        value: examCategory,
                                        label: examCategory,
                                    }),
                                )}
                                onChange={(value) => {
                                    if (value === 'UTS' || value === 'UAS') {
                                        setActiveCategory(value);
                                    }
                                }}
                                placeholder="Pilih kategori"
                                searchPlaceholder="Cari kategori..."
                                emptyMessage="Kategori tidak ditemukan."
                            />
                        </div>
                        <div className="grid min-w-0 flex-[1_1_14rem] gap-2">
                            <Label>Tahun Ajaran</Label>
                            <SearchableCombobox
                                value={yearId}
                                options={[
                                    { value: '', label: 'Semua' },
                                    ...years.map((year) => ({
                                        value: year.id.toString(),
                                        label: year.year,
                                    })),
                                ]}
                                onChange={setYearId}
                                placeholder="Semua"
                                searchPlaceholder="Cari Tahun Ajaran..."
                                emptyMessage="Tahun Ajaran tidak ditemukan."
                            />
                        </div>
                        <div className="flex flex-wrap gap-2">
                            <Button
                                onClick={() =>
                                    navigate({
                                        ...filterParams(),
                                        page: 1,
                                        per_page: links.per_page,
                                    })
                                }
                            >
                                Filter
                            </Button>
                            <Button
                                variant="outline"
                                onClick={() => {
                                    setSearch('');
                                    setYearId(
                                        activeContext?.academic_year_id.toString() ??
                                            '',
                                    );
                                    setActiveCategory('UAS');
                                    navigate({
                                        category: 'UAS',
                                        page: 1,
                                        per_page: links.per_page,
                                    });
                                }}
                            >
                                Reset
                            </Button>
                        </div>
                    </div>
                </div>
                <DataTableShell
                    data={links.data}
                    columns={columns}
                    getRowKey={(item) => item.id}
                    emptyState={`Belum ada data ${activeCategory}.`}
                    sort={linkSort}
                    selection={{
                        selectedKeys: selected,
                        onSelectionChange: setSelected,
                        selectAllLabel: 'Pilih semua link UAS',
                        getRowLabel: (item) =>
                            `Pilih ${item.category} ${item.subject.name}`,
                        selectedCountLabel: (count, total) =>
                            `${count} dari ${total} baris dipilih.`,
                    }}
                    rowActions={{
                        label: (item) =>
                            `Aksi ${item.category} ${item.subject.name}`,
                        render: (item) => (
                            <>
                                <DropdownMenuItem
                                    onClick={() => openEdit(item)}
                                >
                                    Edit
                                </DropdownMenuItem>
                                <DropdownMenuItem
                                    onClick={() => {
                                        if (
                                            monitorLoading ||
                                            unlockProcessing
                                        ) {
                                            return;
                                        }

                                        setMonitorTarget(item);
                                        setMonitoringVisible(true);
                                        navigateMonitor({
                                            monitor_uas_link_id: item.id,
                                            monitor_search: '',
                                            monitor_page: 1,
                                            monitor_per_page: 10,
                                        });
                                    }}
                                >
                                    Monitoring
                                </DropdownMenuItem>
                                <DropdownMenuItem
                                    className="text-destructive focus:text-destructive"
                                    onClick={() => setDeleteTarget(item)}
                                >
                                    <Trash2 />
                                    Hapus
                                </DropdownMenuItem>
                            </>
                        ),
                    }}
                    pagination={{
                        resource: links,
                        noun: `data ${activeCategory}`,
                        onPageChange: (page) =>
                            navigate({
                                ...filterParams(),
                                page,
                                per_page: links.per_page,
                            }),
                        onPerPageChange: (perPage) =>
                            navigate({
                                ...filterParams(),
                                page: 1,
                                per_page: perPage,
                            }),
                    }}
                />
                <Dialog
                    open={monitoringVisible}
                    onOpenChange={(isOpen) => {
                        if (!isOpen && !monitorLoading && !unlockProcessing) {
                            setMonitoringVisible(false);
                            setBulkUnlockError('');
                            setMonitorTarget(null);
                            setBulkUnlockOpen(false);
                            navigateMonitor({}, true);
                        }
                    }}
                >
                    <ModalShell>
                        <DialogHeader>
                            <DialogTitle>Monitoring Siswa Terkunci</DialogTitle>
                            <DialogDescription>
                                Siswa dengan percobaan terkunci untuk{' '}
                                {monitoring?.subject.name ??
                                    monitorTarget?.subject.name}
                                .
                            </DialogDescription>
                        </DialogHeader>
                        <form
                            key={`${monitoring?.uas_link_id ?? monitorTarget?.id}-${monitoring?.monitor_search ?? ''}`}
                            className="flex flex-wrap items-end gap-3"
                            onSubmit={(event) => {
                                event.preventDefault();
                                const value = new FormData(
                                    event.currentTarget,
                                ).get('monitor_search');
                                navigateMonitor({
                                    monitor_search: String(value ?? '').trim(),
                                    monitor_page: 1,
                                });
                            }}
                        >
                            <div className="grid min-w-0 basis-full gap-2 sm:flex-[1_1_16rem]">
                                <Label htmlFor="uas-monitor-search">
                                    Cari nama siswa
                                </Label>
                                <div className="relative">
                                    <Search
                                        aria-hidden="true"
                                        className="absolute top-2.5 left-2.5 size-4 text-muted-foreground"
                                    />
                                    <Input
                                        id="uas-monitor-search"
                                        name="monitor_search"
                                        className="pl-8"
                                        maxLength={100}
                                        defaultValue={
                                            monitoring?.monitor_search ?? ''
                                        }
                                        disabled={
                                            monitorLoading || unlockProcessing
                                        }
                                    />
                                </div>
                            </div>
                            <Button
                                type="submit"
                                disabled={monitorLoading || unlockProcessing}
                            >
                                Cari
                            </Button>
                            <Button
                                type="button"
                                variant="outline"
                                disabled={monitorLoading || unlockProcessing}
                                onClick={(event) => {
                                    event.currentTarget.form?.reset();
                                    navigateMonitor({
                                        monitor_search: '',
                                        monitor_page: 1,
                                    });
                                }}
                            >
                                Reset
                            </Button>
                            <Button
                                type="button"
                                disabled={
                                    monitorLoading ||
                                    unlockProcessing ||
                                    !!bulkUnlockError ||
                                    !monitoring?.locked_count
                                }
                                onClick={() => setBulkUnlockOpen(true)}
                            >
                                Buka Semua
                            </Button>
                        </form>
                        {bulkUnlockError && (
                            <p
                                role="alert"
                                className="text-sm text-destructive"
                            >
                                {bulkUnlockError}
                            </p>
                        )}
                        <p
                            role="status"
                            className="text-sm text-muted-foreground"
                        >
                            {monitorLoading
                                ? 'Memuat siswa...'
                                : `${monitoring?.locked_count ?? 0} siswa terkunci pada ujian ini. Buka Semua mencakup semua halaman dan tidak mengikuti pencarian.`}
                        </p>
                        <DataTableShell
                            data={monitoring?.attempts.data ?? []}
                            columns={monitoringColumns}
                            getRowKey={(attempt) => attempt.id}
                            sort={monitorSort}
                            emptyState={
                                monitoring?.monitor_search
                                    ? 'Tidak ada siswa terkunci yang sesuai pencarian.'
                                    : 'Tidak ada siswa terkunci.'
                            }
                            rowActions={{
                                variant: 'custom',
                                render: (attempt) => (
                                    <Button
                                        size="sm"
                                        variant="outline"
                                        disabled={
                                            monitorLoading ||
                                            unlockProcessing ||
                                            !!bulkUnlockError
                                        }
                                        onClick={() => {
                                            setUnlockTarget(attempt);
                                            setUnlockReason('');
                                            setUnlockError('');
                                        }}
                                    >
                                        Buka
                                    </Button>
                                ),
                            }}
                            pagination={
                                monitoring
                                    ? {
                                          resource: monitoring.attempts,
                                          noun: 'siswa terkunci',
                                          onPageChange: (monitorPage) =>
                                              navigateMonitor({
                                                  monitor_uas_link_id:
                                                      monitoring.uas_link_id,
                                                  monitor_search:
                                                      monitoring.monitor_search,
                                                  monitor_page: monitorPage,
                                                  monitor_per_page:
                                                      monitoring.attempts
                                                          .per_page,
                                              }),
                                          onPerPageChange: (monitorPerPage) =>
                                              navigateMonitor({
                                                  monitor_uas_link_id:
                                                      monitoring.uas_link_id,
                                                  monitor_search:
                                                      monitoring.monitor_search,
                                                  monitor_page: 1,
                                                  monitor_per_page:
                                                      monitorPerPage,
                                              }),
                                      }
                                    : undefined
                            }
                        />
                    </ModalShell>
                </Dialog>
                <Dialog
                    open={bulkUnlockOpen}
                    onOpenChange={(visible) => {
                        if (!unlockProcessing && !monitorLoading) {
                            setBulkUnlockOpen(visible);
                        }
                    }}
                >
                    <ModalShell>
                        <DialogHeader>
                            <DialogTitle>
                                Buka Semua siswa terkunci?
                            </DialogTitle>
                            <DialogDescription>
                                Semua siswa terkunci untuk{' '}
                                {monitoring?.subject.name ??
                                    monitorTarget?.subject.name}{' '}
                                akan dibuka, termasuk siswa di luar pencarian
                                dan di halaman lain. Tindakan ini hanya berlaku
                                untuk ujian yang dipilih, bukan semua ujian.
                                Tidak perlu mengisi alasan.
                            </DialogDescription>
                        </DialogHeader>
                        {bulkUnlockError && (
                            <p
                                role="alert"
                                className="text-sm text-destructive"
                            >
                                {bulkUnlockError}
                            </p>
                        )}
                        <DialogFooter>
                            <Button
                                variant="outline"
                                disabled={unlockProcessing || monitorLoading}
                                onClick={() => setBulkUnlockOpen(false)}
                            >
                                Batal
                            </Button>
                            <Button
                                disabled={
                                    unlockProcessing ||
                                    monitorLoading ||
                                    !!bulkUnlockError ||
                                    !monitoring?.locked_count
                                }
                                onClick={() => {
                                    if (
                                        !monitoring ||
                                        monitorLoading ||
                                        unlockProcessing ||
                                        bulkUnlockError
                                    ) {
                                        return;
                                    }

                                    setUnlockProcessing(true);
                                    router.post(
                                        unlockAll.url(monitoring.uas_link_id),
                                        {
                                            ...appliedContext(),
                                            monitor_search:
                                                monitoring.monitor_search,
                                            monitor_per_page:
                                                monitoring.attempts.per_page,
                                        },
                                        {
                                            preserveScroll: true,
                                            onSuccess: () =>
                                                setBulkUnlockOpen(false),
                                            onError: () =>
                                                setBulkUnlockError(
                                                    'Semua siswa terkunci tidak dapat dibuka. Monitoring tetap terbuka.',
                                                ),
                                            onFinish: () =>
                                                setUnlockProcessing(false),
                                        },
                                    );
                                }}
                            >
                                {unlockProcessing ? 'Membuka...' : 'Buka Semua'}
                            </Button>
                        </DialogFooter>
                    </ModalShell>
                </Dialog>
                <Dialog
                    open={unlockTarget !== null}
                    onOpenChange={(isOpen) => {
                        if (!isOpen && !unlockProcessing) {
                            setUnlockTarget(null);
                            setUnlockReason('');
                            setUnlockError('');
                        }
                    }}
                >
                    <ModalShell>
                        <DialogHeader>
                            <DialogTitle>Buka ujian siswa</DialogTitle>
                            <DialogDescription>
                                Percobaan ujian siswa akan dibuka kembali.
                                Masukkan alasan untuk melanjutkan.
                            </DialogDescription>
                        </DialogHeader>
                        <div className="grid gap-2">
                            <Label htmlFor="unlock-reason">Alasan</Label>
                            <Input
                                id="unlock-reason"
                                value={unlockReason}
                                onChange={(event) => {
                                    setUnlockReason(event.target.value);
                                    setUnlockError('');
                                }}
                                aria-invalid={unlockError !== ''}
                                aria-describedby={
                                    unlockError
                                        ? 'unlock-reason-error'
                                        : undefined
                                }
                                autoFocus
                            />
                            {unlockError && (
                                <p
                                    id="unlock-reason-error"
                                    role="alert"
                                    className="text-sm text-destructive"
                                >
                                    {unlockError}
                                </p>
                            )}
                        </div>
                        <DialogFooter className="flex-col-reverse gap-2 sm:flex-row sm:justify-end">
                            <Button
                                type="button"
                                variant="outline"
                                disabled={unlockProcessing}
                                onClick={() => {
                                    setUnlockTarget(null);
                                    setUnlockReason('');
                                    setUnlockError('');
                                }}
                            >
                                Batal
                            </Button>
                            <Button
                                type="button"
                                disabled={
                                    unlockProcessing ||
                                    unlockReason.trim().length < 5
                                }
                                onClick={() => {
                                    if (
                                        !unlockTarget ||
                                        unlockReason.trim().length < 5
                                    ) {
                                        setUnlockError(
                                            'Alasan wajib diisi minimal 5 karakter.',
                                        );

                                        return;
                                    }

                                    setUnlockProcessing(true);
                                    router.post(
                                        `/kurikulum/ujian/attempts/${unlockTarget.id}/unlock`,
                                        { reason: unlockReason.trim() },
                                        {
                                            preserveScroll: true,
                                            onSuccess: () => {
                                                setUnlockTarget(null);
                                                setUnlockReason('');
                                                setMonitoringVisible(false);
                                                setMonitorTarget(null);
                                                navigate({
                                                    ...filterParams(),
                                                    page: links.current_page,
                                                    per_page: links.per_page,
                                                });
                                            },
                                            onError: () => {
                                                setUnlockError(
                                                    'Alasan tidak dapat diproses. Periksa kembali lalu coba lagi.',
                                                );
                                            },
                                            onFinish: () =>
                                                setUnlockProcessing(false),
                                        },
                                    );
                                }}
                            >
                                {unlockProcessing ? 'Membuka...' : 'Buka'}
                            </Button>
                        </DialogFooter>
                    </ModalShell>
                </Dialog>
                <Dialog
                    open={deleteTarget !== null}
                    onOpenChange={(isOpen) => {
                        if (!isOpen) {
                            setDeleteTarget(null);
                        }
                    }}
                >
                    <ModalShell>
                        <DialogHeader>
                            <DialogTitle>
                                Hapus data {deleteTarget?.category}?
                            </DialogTitle>
                            <DialogDescription>
                                Data {deleteTarget?.category} untuk{' '}
                                {deleteTarget?.subject.name} akan dihapus
                                permanen, termasuk relasi mapel, tahun ajaran,
                                semester, URL, dan waktu buka. Master mapel,
                                tahun ajaran, semester, serta Google Form
                                eksternal tetap dipertahankan.
                            </DialogDescription>
                        </DialogHeader>
                        <DialogFooter>
                            <Button
                                variant="outline"
                                onClick={() => setDeleteTarget(null)}
                            >
                                Batal
                            </Button>
                            <Button
                                variant="destructive"
                                onClick={() => {
                                    if (!deleteTarget) {
                                        return;
                                    }

                                    router.delete(
                                        `/kurikulum/ujian/${deleteTarget.id}`,
                                        {
                                            data: {
                                                ...filterParams(),
                                                page: links.current_page.toString(),
                                                per_page:
                                                    links.per_page.toString(),
                                            },
                                            preserveScroll: true,
                                            onSuccess: () =>
                                                setDeleteTarget(null),
                                        },
                                    );
                                }}
                            >
                                Hapus Permanen
                            </Button>
                        </DialogFooter>
                    </ModalShell>
                </Dialog>
                <Dialog open={open} onOpenChange={setOpen}>
                    <ModalShell size="medium">
                        <DialogHeader>
                            <DialogTitle>
                                {editing
                                    ? `Ubah Data ${editing.category}`
                                    : 'Tambah Ujian'}
                            </DialogTitle>
                            <DialogDescription>
                                Simpan Google Form untuk mata pelajaran pada
                                konteks akademik aktif.
                            </DialogDescription>
                        </DialogHeader>
                        <div className="@container grid gap-4">
                            <div className="grid min-w-0 gap-2">
                                <Label htmlFor="uas-category">
                                    Kategori Ujian
                                </Label>
                                <SearchableCombobox
                                    id="uas-category"
                                    aria-invalid={Boolean(errors.category)}
                                    aria-describedby={
                                        errors.category
                                            ? 'uas-category-error'
                                            : undefined
                                    }
                                    value={examCategory}
                                    options={(['UTS', 'UAS'] as const).map(
                                        (examType) => ({
                                            value: examType,
                                            label: examType,
                                        }),
                                    )}
                                    onChange={(value) => {
                                        if (
                                            value === 'UTS' ||
                                            value === 'UAS'
                                        ) {
                                            setExamCategory(value);
                                        }
                                    }}
                                    placeholder="Pilih kategori ujian"
                                    searchPlaceholder="Cari kategori..."
                                    emptyMessage="Kategori tidak ditemukan."
                                />
                                <InputError
                                    id="uas-category-error"
                                    message={errors.category}
                                />
                            </div>
                            <div className="grid items-start gap-4 @min-[28rem]:grid-cols-[minmax(0,0.9fr)_minmax(0,1.5fr)]">
                                <div className="grid min-w-0 gap-2">
                                    <Label>Konteks akademik aktif</Label>
                                    <div
                                        aria-label="Tahun Ajaran dan Semester aktif"
                                        className="pointer-events-none flex min-h-9 w-full items-center rounded-lg border border-input bg-muted/50 px-2.5 py-1 text-sm wrap-break-word text-muted-foreground opacity-75 select-none"
                                    >
                                        {activeContext
                                            ? `${activeContext.academic_year} · ${activeContext.academic_period}`
                                            : 'Belum tersedia'}
                                    </div>
                                </div>
                                <div className="grid min-w-0 gap-2">
                                    <Label htmlFor="uas-subject">
                                        Mata Pelajaran
                                    </Label>
                                    <SearchableCombobox
                                        value={subjectId}
                                        options={options}
                                        onChange={setSubjectId}
                                        placeholder="Pilih mata pelajaran"
                                        searchPlaceholder="Cari mata pelajaran..."
                                        emptyMessage="Mata pelajaran tidak ditemukan."
                                    />
                                    <InputError message={errors.subject_id} />
                                </div>
                            </div>
                            <div className="grid min-w-0 gap-2">
                                <Label htmlFor="uas-grade-level">
                                    Jenjang Kelas
                                </Label>
                                <SearchableCombobox
                                    id="uas-grade-level"
                                    aria-invalid={Boolean(errors.grade_level)}
                                    aria-describedby={
                                        errors.grade_level
                                            ? 'uas-grade-level-error'
                                            : undefined
                                    }
                                    value={gradeLevel}
                                    options={(
                                        ['VII', 'VIII', 'IX'] as const
                                    ).map((grade) => ({
                                        value: grade,
                                        label: `Kelas ${grade}`,
                                    }))}
                                    onChange={(value) => {
                                        if (
                                            value === 'VII' ||
                                            value === 'VIII' ||
                                            value === 'IX'
                                        ) {
                                            setGradeLevel(value);
                                        }
                                    }}
                                    placeholder="Pilih jenjang"
                                    searchPlaceholder="Cari jenjang..."
                                    emptyMessage="Jenjang tidak ditemukan."
                                />
                                <InputError
                                    id="uas-grade-level-error"
                                    message={errors.grade_level}
                                />
                            </div>
                            <div className="grid gap-2">
                                <div className="grid min-w-0 grid-cols-[minmax(0,1.35fr)_minmax(0,1fr)] items-start gap-3">
                                    <div className="grid min-w-0 gap-2">
                                        <Label htmlFor="uas-opens-at-date">
                                            Tanggal buka (WITA)
                                        </Label>
                                        <Input
                                            className="min-w-0"
                                            id="uas-opens-at-date"
                                            type="date"
                                            value={opensAtDate}
                                            onChange={(event) =>
                                                setOpensAtDate(
                                                    event.target.value,
                                                )
                                            }
                                            aria-invalid={Boolean(
                                                errors.opens_at_date,
                                            )}
                                        />
                                        <InputError
                                            message={errors.opens_at_date}
                                        />
                                    </div>
                                    <div className="grid min-w-0 gap-2">
                                        <Label htmlFor="uas-opens-at-time">
                                            Jam buka
                                        </Label>
                                        <Input
                                            className="min-w-0"
                                            id="uas-opens-at-time"
                                            type="time"
                                            value={opensAtTime}
                                            onChange={(event) =>
                                                setOpensAtTime(
                                                    event.target.value,
                                                )
                                            }
                                            aria-invalid={Boolean(
                                                errors.opens_at_time,
                                            )}
                                        />
                                        <InputError
                                            message={errors.opens_at_time}
                                        />
                                    </div>
                                </div>
                                <p className="text-xs text-muted-foreground">
                                    Kosongkan tanggal dan jam agar langsung
                                    tersedia.
                                </p>
                            </div>
                            <div className="grid gap-2">
                                <Label htmlFor="uas-link">
                                    URL Google Form
                                </Label>
                                <Input
                                    id="uas-link"
                                    type="url"
                                    value={url}
                                    onChange={(event) =>
                                        setUrl(event.target.value)
                                    }
                                    placeholder="https://docs.google.com/forms/d/..."
                                    aria-invalid={Boolean(errors.link)}
                                />
                                <InputError message={errors.link} />
                            </div>
                        </div>
                        <DialogFooter>
                            <Button
                                variant="outline"
                                onClick={() => setOpen(false)}
                            >
                                Batal
                            </Button>
                            <Button
                                onClick={submit}
                                disabled={processing || !activeContext}
                            >
                                {processing ? 'Menyimpan...' : 'Simpan'}
                            </Button>
                        </DialogFooter>
                    </ModalShell>
                </Dialog>
            </div>
        </AppLayout>
    );
}
