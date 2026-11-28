import { Head, Link, router, usePage } from '@inertiajs/react';
import { CreditCard, Download, Printer, Search, UserRound } from 'lucide-react';
import { useState } from 'react';
import DataTableShell from '@/components/data-table/data-table-shell';
import type { DataTableColumn } from '@/components/data-table/data-table-shell';
import Heading from '@/components/heading';
import SearchableCombobox from '@/components/searchable-combobox';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import useTableSort, { preserveTableSort } from '@/hooks/use-table-sort';
import AppLayout from '@/layouts/app-layout';
import type { BreadcrumbItem } from '@/types';

type Student = {
    id: number;
    nis: string | null;
    nisn: string | null;
    tahun_angkatan: number | null;
    full_name: string;
    gender: string | null;
    user?: { name: string; email: string } | null;
};

type FilterOption = { value: string; label: string };

type Props = {
    students: {
        data: Student[];
        current_page: number;
        last_page: number;
        per_page: number;
        total: number;
    };
    filters: {
        search?: string;
        gender?: string;
        status?: string;
        tahun_angkatan?: string;
        photo?: string;
        rombel_id?: string;
    };
    filterOptions: {
        genders: FilterOption[];
        angkatans: number[];
        classes: FilterOption[];
    };
};

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Kesiswaan', href: '/students/cards' },
    { title: 'Kartu Pelajar', href: '/students/cards' },
];

export default function StudentCards({
    students,
    filters,
    filterOptions,
}: Props) {
    const tableSort = useTableSort('students', 'page');
    const { auth } = usePage<{
        auth?: { permissions?: string[]; roles?: string[] };
    }>().props;
    const canPrint =
        auth?.roles?.includes('Super Admin') ||
        auth?.permissions?.includes('student.card.print');
    const [rombelId, setRombelId] = useState(filters.rombel_id ?? '');
    const [search, setSearch] = useState(filters.search ?? '');
    const [gender, setGender] = useState(filters.gender ?? '');
    const [tahunAngkatan, setTahunAngkatan] = useState(
        filters.tahun_angkatan ?? '',
    );
    const [photo, setPhoto] = useState(filters.photo ?? '');
    const [selected, setSelected] = useState<number[]>([]);

    const filterParams = (): Record<string, string> => {
        const params: Record<string, string> = {};

        if (search) {
            params.search = search;
        }

        if (gender) {
            params.gender = gender;
        }

        if (tahunAngkatan) {
            params.tahun_angkatan = tahunAngkatan;
        }

        if (rombelId) {
            params.rombel_id = rombelId;
        }

        if (photo) {
            params.photo = photo;
        }

        return params;
    };

    const navigate = (params: Record<string, string | number>) => {
        router.get('/students/cards', preserveTableSort(params), {
            preserveState: true,
            preserveScroll: true,
            replace: true,
        });
    };

    const applyFilters = () => {
        navigate({ ...filterParams(), page: 1, per_page: students.per_page });
    };

    const resetFilters = () => {
        setSearch('');
        setGender('');
        setTahunAngkatan('');
        setRombelId('');
        setPhoto('');
        navigate({ page: 1, per_page: students.per_page });
    };

    const goToPage = (page: number) => {
        navigate({ ...filterParams(), page, per_page: students.per_page });
    };
    const printQuery = new URLSearchParams(filterParams()).toString();
    const exportQuery = new URLSearchParams(
        Object.entries(filters).filter(
            ([key, value]) =>
                key !== 'per_page' &&
                key !== 'page' &&
                value !== undefined &&
                value !== '',
        ) as [string, string][],
    ).toString();
    const columns: DataTableColumn<Student>[] = [
        {
            id: 'name',
            sortKey: 'name',
            header: 'Nama',
            cell: (student) => student.full_name,
            cellClassName: 'font-medium',
        },
        {
            id: 'identity',
            sortKey: 'identity',
            header: 'NIS/NISN',
            cell: (student) => student.nis || student.nisn || '-',
            cellClassName: 'font-mono text-xs',
        },
        {
            id: 'cohort',
            sortKey: 'cohort',
            header: 'Angkatan',
            cell: (student) => student.tahun_angkatan || '-',
        },
        {
            id: 'account',
            sortKey: 'account',
            header: 'Akun',
            cell: (student) => student.user?.email || 'Belum terhubung',
        },
        {
            id: 'gender',
            sortKey: 'gender',
            header: 'Jenis Kelamin',
            cell: (student) =>
                student.gender === 'L'
                    ? 'Laki-laki'
                    : student.gender === 'P'
                      ? 'Perempuan'
                      : '-',
        },
    ];

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Kartu Pelajar" />
            <div className="flex h-full flex-1 flex-col gap-4 rounded-xl p-4">
                <div className="flex flex-col gap-4 md:flex-row md:items-center md:justify-between">
                    <Heading
                        variant="small"
                        title="Kartu Pelajar"
                        description="Pilih siswa untuk membuka dan mencetak kartu pelajar"
                    />
                    {canPrint && (
                        <div className="flex flex-col gap-2 md:flex-row">
                            <Button
                                asChild
                                variant="outline"
                                className="w-full md:w-auto md:shrink-0"
                            >
                                <a
                                    href={`/students/cards/download${exportQuery ? `?${exportQuery}` : ''}`}
                                >
                                    <Download />
                                    Unduh Data
                                </a>
                            </Button>
                            <Button
                                asChild
                                className="w-full md:w-auto md:shrink-0"
                            >
                                <Link
                                    href={`/students/cards/print${printQuery ? `?${printQuery}` : ''}`}
                                >
                                    <Printer />
                                    Cetak Semua Kartu
                                </Link>
                            </Button>
                        </div>
                    )}
                </div>

                <div className="grid gap-4 rounded-xl border p-4">
                    <div className="flex flex-wrap items-end gap-3">
                        <div className="grid min-w-0 flex-[2_1_18rem] gap-2">
                            <Label htmlFor="student-card-search">Search</Label>
                            <div className="relative">
                                <Search className="absolute top-2.5 left-2.5 h-4 w-4 text-muted-foreground" />
                                <Input
                                    id="student-card-search"
                                    value={search}
                                    onChange={(event) =>
                                        setSearch(event.target.value)
                                    }
                                    onKeyDown={(event) => {
                                        if (event.key === 'Enter') {
                                            applyFilters();
                                        }
                                    }}
                                    placeholder="Nama / NIS / email akun..."
                                    className="pl-8"
                                />
                            </div>
                        </div>
                        <div className="grid min-w-0 flex-[1_1_12rem] gap-2">
                            <Label>Jenis Kelamin</Label>
                            <SearchableCombobox
                                value={gender}
                                options={[
                                    { value: '', label: 'Semua' },
                                    ...filterOptions.genders,
                                ]}
                                onChange={setGender}
                                placeholder="Semua"
                                searchPlaceholder="Cari jenis kelamin..."
                                emptyMessage="Jenis kelamin tidak ditemukan."
                            />
                        </div>
                        <div className="grid min-w-0 flex-[1_1_12rem] gap-2">
                            <Label>Angkatan</Label>
                            <SearchableCombobox
                                value={tahunAngkatan}
                                options={[
                                    { value: '', label: 'Semua' },
                                    ...filterOptions.angkatans.map((year) => ({
                                        value: `${year}`,
                                        label: `${year}`,
                                    })),
                                ]}
                                onChange={setTahunAngkatan}
                                placeholder="Semua"
                                searchPlaceholder="Cari angkatan..."
                                emptyMessage="Angkatan tidak ditemukan."
                            />
                        </div>
                        <div className="grid min-w-0 flex-[1_1_12rem] gap-2">
                            <Label>Kelas</Label>
                            <SearchableCombobox
                                value={rombelId}
                                options={[
                                    { value: '', label: 'Semua' },
                                    ...filterOptions.classes,
                                ]}
                                onChange={setRombelId}
                                placeholder="Semua kelas"
                                searchPlaceholder="Cari kelas..."
                                emptyMessage="Kelas tidak ditemukan."
                            />
                        </div>
                        <div className="grid min-w-0 flex-[1_1_12rem] gap-2">
                            <Label>Foto</Label>
                            <SearchableCombobox
                                value={photo}
                                options={[
                                    { value: '', label: 'Semua' },
                                    { value: 'yes', label: 'Sudah' },
                                    { value: 'no', label: 'Belum' },
                                ]}
                                onChange={setPhoto}
                                placeholder="Semua"
                                searchPlaceholder="Cari status foto..."
                                emptyMessage="Status foto tidak ditemukan."
                            />
                        </div>
                        <div className="flex flex-wrap gap-2">
                            <Button onClick={applyFilters}>Filter</Button>
                            <Button variant="outline" onClick={resetFilters}>
                                Reset
                            </Button>
                        </div>
                    </div>
                </div>

                <DataTableShell
                    data={students.data}
                    columns={columns}
                    sort={tableSort}
                    getRowKey={(student) => student.id}
                    emptyState={
                        <>
                            <UserRound className="h-8 w-8 text-muted-foreground/50" />
                            Belum ada data siswa untuk dicetak.
                        </>
                    }
                    selection={{
                        selectedKeys: selected,
                        onSelectionChange: setSelected,
                        selectedCount: selected.length,
                        selectAllLabel: 'Pilih semua siswa',
                        getRowLabel: (student) =>
                            `Pilih siswa ${student.full_name}`,
                        selectedCountLabel: (count, total) =>
                            `${count} dari ${total} baris dipilih.`,
                        onSelectAll: (checked, rows) =>
                            setSelected(
                                checked
                                    ? rows.map((student) => student.id)
                                    : [],
                            ),
                    }}
                    rowActions={{
                        variant: 'custom',
                        render: (student) => (
                            <Button variant="outline" size="sm" asChild>
                                <Link href={`/students/cards/${student.id}`}>
                                    <CreditCard />
                                    Kartu Pelajar
                                </Link>
                            </Button>
                        ),
                    }}
                    pagination={{
                        resource: students,
                        noun: 'siswa',
                        onPageChange: goToPage,
                        onPerPageChange: (perPage) =>
                            navigate({
                                ...filterParams(),
                                page: 1,
                                per_page: perPage,
                            }),
                    }}
                />
            </div>
        </AppLayout>
    );
}
