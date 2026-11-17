<?php

namespace App\Http\Controllers;

use App\Http\Requests\KantinBarangRequest;
use App\Models\KantinBarang;
use App\Models\KantinCategory;
use App\Services\KantinBarangService;
use App\Support\TableSort;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;

class KantinBarangController extends Controller
{
    public function __construct(private readonly KantinBarangService $barangService) {}

    public function image(KantinBarang $kantinBarang): HttpResponse
    {
        abort_unless($kantinBarang->image_path !== null, 404);

        $disk = Storage::disk('public');
        abort_unless($disk->exists($kantinBarang->image_path), 404);

        return response($disk->get($kantinBarang->image_path), 200, [
            'Content-Type' => $disk->mimeType($kantinBarang->image_path) ?: 'application/octet-stream',
            'Cache-Control' => 'public, max-age=86400',
        ]);
    }

    public function index(Request $request): Response
    {
        abort_unless($request->user()->can('kantin.barang.view'), 403);
        abort_unless($request->user()->can('kantin.kategori.view'), 403);

        $search = $request->string('search')->trim()->toString();
        $status = $request->string('status')->toString();
        $perPage = min(max($request->integer('per_page', 10), 1), 50);
        $barangs = KantinBarang::query()
            ->with('category:id,name')
            ->when($search !== '', function ($query) use ($search): void {
                $query->where(function ($query) use ($search): void {
                    $query->where('kode_barang', 'like', "%{$search}%")
                        ->orWhere('name', 'like', "%{$search}%")
                        ->orWhere('brand', 'like', "%{$search}%")
                        ->orWhereHas('category', fn ($category) => $category->where('name', 'like', "%{$search}%"));
                });
            })
            ->when($status !== '', fn ($query) => $query->where('status', $status))
            ->orderBy('kode_barang')
            ->tap(fn ($query) => TableSort::apply($query, $request, 'products', [
                'code' => 'kode_barang', 'name' => 'name', 'brand' => 'brand',
                'unit' => 'satuan', 'price' => 'harga', 'status' => 'status',
                'category' => KantinCategory::query()->select('name')->whereColumn('m_kantin_kategori.id', 'm_kantin_barang.kantin_kategori_id'),
            ]))
            ->paginate($perPage)
            ->withQueryString()
            ->through(function (KantinBarang $barang): array {
                $data = $barang->toArray();
                unset($data['image_path']);

                return [
                    ...$data,
                    'image_url' => $barang->imageUrl(),
                ];
            });

        return Inertia::render('kantin/barang/index', [
            'barangs' => $barangs,
            'categories' => KantinCategory::query()->orderBy('name')->get(['id', 'name']),
            'filters' => $request->only(['search', 'status', 'per_page']),
            'filterOptions' => [
                'statuses' => [
                    ['value' => 'active', 'label' => 'Aktif'],
                    ['value' => 'inactive', 'label' => 'Arsip'],
                ],
            ],
        ]);
    }

    public function store(KantinBarangRequest $request): RedirectResponse
    {
        $this->authorizeCategoryInput($request);
        $this->barangService->create($request->validatedData());

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => 'Barang Kantin berhasil dibuat.',
        ]);

        return redirect()->route('kantin.barang.index');
    }

    public function update(KantinBarangRequest $request, KantinBarang $kantinBarang): RedirectResponse
    {
        $this->authorizeCategoryInput($request);
        $this->barangService->update($kantinBarang, $request->validatedData());

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => 'Barang Kantin berhasil diperbarui.',
        ]);

        return redirect()->route('kantin.barang.index');
    }

    public function archive(Request $request, KantinBarang $kantinBarang): RedirectResponse
    {
        abort_unless($request->user()?->can('kantin.barang.delete'), 403);
        $kantinBarang->update(['status' => 'inactive']);

        Inertia::flash('toast', ['type' => 'error', 'message' => 'Barang Kantin diarsipkan.']);

        return redirect()->route('kantin.barang.index');
    }

    private function authorizeCategoryInput(KantinBarangRequest $request): void
    {
        if ($request->filled('category_id')) {
            abort_unless($request->user()?->can('kantin.kategori.view'), 403);

            return;
        }

        if ($request->filled('category_name')) {
            abort_unless($request->user()?->can('kantin.kategori.create'), 403);
        }
    }
}
