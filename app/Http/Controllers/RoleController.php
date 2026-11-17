<?php

namespace App\Http\Controllers;

use App\Support\TableSort;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

class RoleController extends Controller
{
    /**
     * Daftar role + permission (Super Admin only).
     */
    public function index(Request $request): Response
    {
        $search = $request->string('search')->trim()->toString();
        $module = $request->string('module')->toString();
        $perPage = min(max($request->integer('per_page', 10), 1), 50);

        $roleQuery = Role::query()
            ->with('permissions')
            ->withCount('users')
            ->when($search !== '', function ($query) use ($search): void {
                $query->where('name', 'like', "%{$search}%");
            })
            ->when($module !== '', fn ($query) => $query->whereHas('permissions', fn ($permissionQuery) => $permissionQuery->where('name', 'like', "{$module}.%")))
            ->orderBy('name');
        $roles = TableSort::apply($roleQuery, $request, 'roles', [
            'name' => 'name',
            'users_count' => 'users_count',
        ])->paginate($perPage)->withQueryString();

        $permissions = Permission::orderBy('name')->get(['id', 'name']);
        $modules = Permission::query()
            ->pluck('name')
            ->map(fn (string $name): string => (string) str($name)->before('.'))
            ->unique()
            ->sort()
            ->values();

        return Inertia::render('roles/index', [
            'roles' => $roles,
            'permissions' => $permissions,
            'filters' => $request->only(['search', 'module', 'per_page']),
            'filterOptions' => [
                'modules' => $modules->map(fn (string $value): array => [
                    'value' => $value,
                    'label' => ucfirst($value),
                ])->values(),
            ],
        ]);
    }

    /**
     * Simpan role baru.
     */
    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255', 'unique:roles,name'],
            'permissions' => ['array'],
            'permissions.*' => ['exists:permissions,id'],
        ]);

        $role = Role::create(['name' => $data['name']]);

        if (! empty($data['permissions'])) {
            $role->syncPermissions($data['permissions']);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Role berhasil dibuat.']);

        return back();
    }

    /**
     * Update role (nama + permissions).
     */
    public function update(Request $request, Role $role): RedirectResponse
    {
        // Super Admin tidak boleh diubah namanya (dijaga sistem)
        if ($role->name === 'Super Admin') {
            Inertia::flash('toast', ['type' => 'error', 'message' => 'Role Super Admin tidak dapat diubah.']);

            return back();
        }

        $data = $request->validate([
            'name' => ['required', 'string', 'max:255', Rule::unique('roles', 'name')->ignore($role->id)],
            'permissions' => ['array'],
            'permissions.*' => ['exists:permissions,id'],
        ]);

        $role->update(['name' => $data['name']]);

        if (array_key_exists('permissions', $data)) {
            $role->syncPermissions($data['permissions'] ?? []);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Role berhasil diperbarui.']);

        return back();
    }

    /**
     * Hapus role.
     */
    public function destroy(Role $role): RedirectResponse
    {
        if ($role->name === 'Super Admin') {
            Inertia::flash('toast', ['type' => 'error', 'message' => 'Role Super Admin tidak dapat dihapus.']);

            return back();
        }

        if ($role->users()->count() > 0) {
            Inertia::flash('toast', ['type' => 'error', 'message' => 'Role masih dipakai user; tidak dapat dihapus.']);

            return back();
        }

        $role->delete();

        Inertia::flash('toast', ['type' => 'error', 'message' => 'Role berhasil dihapus.']);

        return back();
    }
}
