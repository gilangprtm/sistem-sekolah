import { Head, router, usePage } from '@inertiajs/react';
import { Download, Plus, Search, Upload } from 'lucide-react';
import { useState } from 'react';
import DataTableShell from '@/components/data-table/data-table-shell';
import type { DataTableColumn } from '@/components/data-table/data-table-shell';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import SearchableCombobox from '@/components/searchable-combobox';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { useConfirmation } from '@/components/ui/confirmation-provider';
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
import { Spinner } from '@/components/ui/spinner';
import useTableSort, { preserveTableSort } from '@/hooks/use-table-sort';
import AppLayout from '@/layouts/app-layout';
import type { Auth, BreadcrumbItem } from '@/types';

type Role = {
    id: number;
    name: string;
};

type UserItem = {
    id: number;
    name: string;
    email: string;
    created_at: string;
    roles: { id: number; name: string }[];
};

type UsersPageProps = {
    auth: Auth;
    users: {
        data: UserItem[];
        current_page: number;
        last_page: number;
        per_page: number;
        total: number;
    };
    roles: Role[];
    filters: {
        search?: string;
        role?: string;
        per_page?: number;
    };
};

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Users', href: '/users' }];

export default function UsersIndex({ users, roles, filters }: UsersPageProps) {
    const tableSort = useTableSort('users', 'page');
    const confirm = useConfirmation();
    const { auth } = usePage<UsersPageProps>().props;
    const [selected, setSelected] = useState<number[]>([]);
    const [search, setSearch] = useState(filters.search ?? '');
    const [role, setRole] = useState(filters.role ?? '');
    const [dialogOpen, setDialogOpen] = useState(false);
    const [editing, setEditing] = useState<UserItem | null>(null);
    const [form, setForm] = useState({
        name: '',
        email: '',
        password: '',
        roles: [] as number[],
    });
    const [errors, setErrors] = useState<Record<string, string>>({});
    const [processing, setProcessing] = useState(false);
    const [importFile, setImportFile] = useState<File | null>(null);
    const [importOpen, setImportOpen] = useState(false);

    const openCreate = () => {
        setEditing(null);
        setForm({ name: '', email: '', password: '', roles: [] });
        setErrors({});
        setDialogOpen(true);
    };

    const openEdit = (user: UserItem) => {
        setEditing(user);
        setForm({
            name: user.name,
            email: user.email,
            password: '',
            roles: user.roles.map((r) => r.id),
        });
        setErrors({});
        setDialogOpen(true);
    };

    const toggleRole = (roleId: number) => {
        setForm((prev) => ({
            ...prev,
            roles: prev.roles.includes(roleId)
                ? prev.roles.filter((id) => id !== roleId)
                : [...prev.roles, roleId],
        }));
    };

    const submit = () => {
        setProcessing(true);
        const payload = {
            name: form.name,
            email: form.email,
            password: form.password,
            roles: form.roles,
        };

        if (editing) {
            router.patch(`/users/${editing.id}`, payload, {
                preserveScroll: true,
                onSuccess: () => {
                    setDialogOpen(false);
                    setProcessing(false);
                },
                onError: (errs) => {
                    setErrors(errs);
                    setProcessing(false);
                },
            });
        } else {
            router.post('/users', payload, {
                preserveScroll: true,
                onSuccess: () => {
                    setDialogOpen(false);
                    setProcessing(false);
                },
                onError: (errs) => {
                    setErrors(errs);
                    setProcessing(false);
                },
            });
        }
    };

    const openImport = () => {
        setErrors({});
        setImportFile(null);
        setImportOpen(true);
    };

    const importStudentAccounts = () => {
        if (importFile === null) {
            setErrors({ file: 'File CSV wajib dipilih.' });

            return;
        }

        setProcessing(true);
        router.post(
            '/users/import-student-accounts',
            { file: importFile },
            {
                forceFormData: true,
                preserveScroll: true,
                onSuccess: () => {
                    setImportFile(null);
                    setImportOpen(false);
                },
                onError: (errs) => setErrors(errs),
                onFinish: () => setProcessing(false),
            },
        );
    };

    const remove = async (user: UserItem) => {
        if (
            !(await confirm({
                title: 'Hapus user?',
                description: `Hapus user "${user.name}"? Tindakan ini permanen.`,
            }))
        ) {
            return;
        }

        router.delete(`/users/${user.id}`, {
            preserveScroll: true,
        });
    };

    const filterParams = (): Record<string, string> => {
        const params: Record<string, string> = {};

        if (search) {
            params.search = search;
        }

        if (role) {
            params.role = role;
        }

        return params;
    };

    const navigate = (params: Record<string, string | number>) => {
        router.get('/users', preserveTableSort(params), {
            preserveState: true,
            preserveScroll: true,
            replace: true,
        });
    };

    const applyFilters = () => {
        navigate({ ...filterParams(), page: 1, per_page: users.per_page });
    };

    const resetFilters = () => {
        setSearch('');
        setRole('');
        setSelected([]);
        navigate({ page: 1, per_page: users.per_page });
    };

    const goToPage = (page: number) => {
        navigate({ ...filterParams(), page, per_page: users.per_page });
    };

    const columns: DataTableColumn<UserItem>[] = [
        {
            id: 'name',
            sortKey: 'name',
            header: 'Nama',
            cell: (user) => user.name,
            cellClassName: 'font-medium',
        },
        {
            id: 'email',
            header: 'Email',
            sortKey: 'email',
            cell: (user) => user.email,
        },
        {
            id: 'roles',
            header: 'Role',
            cell: (user) =>
                user.roles.length === 0
                    ? '-'
                    : user.roles.map((item) => item.name).join(', '),
        },
    ];

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Users" />
            <div className="flex max-w-full min-w-0 flex-1 flex-col gap-4 rounded-xl p-4">
                <div className="flex flex-col gap-4 md:flex-row md:items-center md:justify-between">
                    <div className="min-w-0 break-words">
                        <Heading
                            variant="small"
                            title="Manajemen User"
                            description="Kelola akun pengguna dan role"
                        />
                    </div>
                    <div className="flex w-full flex-col gap-2 md:w-auto md:flex-row md:flex-wrap md:justify-end">
                        <Button
                            variant="outline"
                            onClick={openImport}
                            className="w-full md:w-auto"
                        >
                            <Upload />
                            Import CSV
                        </Button>
                        <Button
                            onClick={openCreate}
                            className="w-full md:w-auto"
                        >
                            <Plus />
                            Tambah User
                        </Button>
                    </div>
                </div>

                <div className="grid gap-4 rounded-xl border p-4">
                    <div className="flex flex-wrap items-end gap-3">
                        <div className="grid min-w-0 flex-[2_1_18rem] gap-2">
                            <Label htmlFor="user-search">Search</Label>
                            <div className="relative">
                                <Search className="absolute top-2.5 left-2.5 h-4 w-4 text-muted-foreground" />
                                <Input
                                    id="user-search"
                                    value={search}
                                    onChange={(event) =>
                                        setSearch(event.target.value)
                                    }
                                    onKeyDown={(event) => {
                                        if (event.key === 'Enter') {
                                            applyFilters();
                                        }
                                    }}
                                    placeholder="Nama / email..."
                                    className="pl-8"
                                />
                            </div>
                        </div>
                        <div className="grid min-w-0 flex-[1_1_12rem] gap-2">
                            <Label>Role</Label>
                            <SearchableCombobox
                                value={role}
                                options={[
                                    { value: '', label: 'Semua' },
                                    ...roles.map((item) => ({
                                        value: `${item.id}`,
                                        label: item.name,
                                    })),
                                ]}
                                onChange={setRole}
                                placeholder="Semua"
                                searchPlaceholder="Cari role..."
                                emptyMessage="Role tidak ditemukan."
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
                    data={users.data}
                    columns={columns}
                    sort={tableSort}
                    getRowKey={(user) => user.id}
                    emptyState="Tidak ada data user."
                    selection={{
                        selectedKeys: selected,
                        onSelectionChange: setSelected,
                        selectedCount: selected.length,
                        selectAllLabel: 'Pilih semua user',
                        getRowLabel: (user) => `Pilih ${user.name}`,
                        selectedCountLabel: (count, total) =>
                            `${count} dari ${total} baris dipilih.`,
                        onSelectAll: (checked, rows) =>
                            setSelected(
                                checked ? rows.map((user) => user.id) : [],
                            ),
                    }}
                    rowActions={{
                        label: (user) => `Aksi ${user.name}`,
                        render: (user) => (
                            <>
                                <DropdownMenuItem
                                    onClick={() => openEdit(user)}
                                >
                                    Edit
                                </DropdownMenuItem>
                                {user.id !== auth.user?.id && (
                                    <DropdownMenuItem
                                        variant="destructive"
                                        onClick={() => remove(user)}
                                    >
                                        Hapus
                                    </DropdownMenuItem>
                                )}
                            </>
                        ),
                    }}
                    pagination={{
                        resource: users,
                        noun: 'user',
                        onPageChange: goToPage,
                        onPerPageChange: (perPage) =>
                            navigate({
                                ...filterParams(),
                                page: 1,
                                per_page: perPage,
                            }),
                    }}
                    tableClassName="min-w-[640px]"
                />
                <Dialog
                    open={importOpen}
                    onOpenChange={(open) => {
                        if (!processing) {
                            setImportOpen(open);
                        }
                    }}
                >
                    <ModalShell
                        showCloseButton={!processing}
                        onEscapeKeyDown={(event) => {
                            if (processing) {
                                event.preventDefault();
                            }
                        }}
                        onPointerDownOutside={(event) => {
                            if (processing) {
                                event.preventDefault();
                            }
                        }}
                    >
                        <DialogHeader>
                            <DialogTitle>Import CSV Akun Siswa</DialogTitle>
                            <DialogDescription>
                                Gunakan template dengan satu NISN per baris.
                            </DialogDescription>
                        </DialogHeader>
                        <div className="grid gap-3">
                            <Button
                                asChild
                                variant="outline"
                                disabled={processing}
                            >
                                <a
                                    href="/users/student-accounts/template"
                                    download
                                >
                                    <Download />
                                    Download Template
                                </a>
                            </Button>
                            <Input
                                id="student-accounts-csv"
                                type="file"
                                accept=".csv,text/csv"
                                onChange={(event) =>
                                    setImportFile(
                                        event.target.files?.[0] ?? null,
                                    )
                                }
                                disabled={processing}
                            />
                            {importFile && (
                                <p className="text-sm text-muted-foreground">
                                    File dipilih: {importFile.name}
                                </p>
                            )}
                            <InputError message={errors.file} />
                        </div>
                        <DialogFooter>
                            <Button
                                variant="outline"
                                onClick={() => setImportOpen(false)}
                                disabled={processing}
                            >
                                Batal
                            </Button>
                            <Button
                                onClick={importStudentAccounts}
                                disabled={processing || importFile === null}
                            >
                                {processing && <Spinner className="mr-2" />}
                                {processing ? 'Mengimpor...' : 'Import CSV'}
                            </Button>
                        </DialogFooter>
                    </ModalShell>
                </Dialog>

                <Dialog open={dialogOpen} onOpenChange={setDialogOpen}>
                    <ModalShell>
                        <DialogHeader>
                            <DialogTitle>
                                {editing
                                    ? `Edit User: ${editing.name}`
                                    : 'Tambah User'}
                            </DialogTitle>
                            <DialogDescription>
                                {editing
                                    ? 'Ubah nama, email, password (opsional), atau role.'
                                    : 'Buat akun user baru.'}
                            </DialogDescription>
                        </DialogHeader>

                        <div className="grid gap-4">
                            <div className="grid gap-2">
                                <Label htmlFor="user-name">Nama</Label>
                                <Input
                                    id="user-name"
                                    value={form.name}
                                    onChange={(e) =>
                                        setForm({
                                            ...form,
                                            name: e.target.value,
                                        })
                                    }
                                />
                                <InputError message={errors.name} />
                            </div>
                            <div className="grid gap-2">
                                <Label htmlFor="user-email">Email</Label>
                                <Input
                                    id="user-email"
                                    type="email"
                                    value={form.email}
                                    onChange={(e) =>
                                        setForm({
                                            ...form,
                                            email: e.target.value,
                                        })
                                    }
                                />
                                <InputError message={errors.email} />
                            </div>
                            <div className="grid gap-2">
                                <Label htmlFor="user-password">
                                    Password{' '}
                                    {editing
                                        ? '(kosongkan jika tidak diubah)'
                                        : ''}
                                </Label>
                                <Input
                                    id="user-password"
                                    type="password"
                                    value={form.password}
                                    onChange={(e) =>
                                        setForm({
                                            ...form,
                                            password: e.target.value,
                                        })
                                    }
                                />
                                <InputError message={errors.password} />
                            </div>
                            <div className="grid gap-2">
                                <Label>Role</Label>
                                <div className="grid gap-2">
                                    {roles.map((role) => (
                                        <label
                                            key={role.id}
                                            className="flex items-center gap-2 text-sm"
                                        >
                                            <Checkbox
                                                checked={form.roles.includes(
                                                    role.id,
                                                )}
                                                onCheckedChange={() =>
                                                    toggleRole(role.id)
                                                }
                                            />
                                            {role.name}
                                        </label>
                                    ))}
                                </div>
                                <InputError message={errors.roles} />
                            </div>
                        </div>

                        <DialogFooter>
                            <Button
                                variant="outline"
                                onClick={() => setDialogOpen(false)}
                            >
                                Batal
                            </Button>
                            <Button onClick={submit} disabled={processing}>
                                {processing ? 'Menyimpan...' : 'Simpan'}
                            </Button>
                        </DialogFooter>
                    </ModalShell>
                </Dialog>
            </div>
        </AppLayout>
    );
}
