<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\InventoryItem;
use App\Models\InventoryRoom;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class InventoryTableSortTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolePermissionSeeder::class);
    }

    private function admin(): User
    {
        $user = User::factory()->create();
        $user->assignRole('Super Admin');

        return $user;
    }

    public function test_assets_and_registers_sort_independently_before_their_own_pagination(): void
    {
        $first = InventoryItem::factory()->create(['kode_barang' => 'A', 'nama_jenis_barang' => 'Zulu']);
        $second = InventoryItem::factory()->create(['kode_barang' => 'B', 'nama_jenis_barang' => 'Alpha']);
        $first->units()->create(['register' => '003', 'condition' => 'B']);
        $first->units()->create(['register' => '002', 'condition' => 'B']);
        $second->units()->create(['register' => '001', 'condition' => 'B']);

        $response = $this->actingAs($this->admin())->get('/inventaris/inventory?'.http_build_query([
            'inventory_sort' => 'name',
            'inventory_direction' => 'asc',
            'registers_sort' => 'register',
            'registers_direction' => 'desc',
            'per_page' => 1,
            'page' => 2,
            'register_per_page' => 1,
            'register_page' => 1,
        ]));

        $response->assertInertia(fn (Assert $page) => $page
            ->component('inventory/index')
            ->where('items.current_page', 2)
            ->where('items.total', 2)
            ->has('items.data', 1)
            ->where('items.data.0.id', $first->id)
            ->where('registers.current_page', 1)
            ->where('registers.total', 3)
            ->has('registers.data', 1)
            ->where('registers.data.0.register', '003')
            ->where('tableSorts.inventory', ['key' => 'name', 'direction' => 'asc'])
            ->where('tableSorts.registers', ['key' => 'register', 'direction' => 'desc']));
    }

    public function test_asset_category_sort_uses_related_names_before_pagination(): void
    {
        $zulu = Category::query()->create(['name' => 'Zulu']);
        $alpha = Category::query()->create(['name' => 'Alpha']);
        InventoryItem::factory()->create(['kode_barang' => 'A', 'inventory_category_id' => $zulu->id]);
        $expected = InventoryItem::factory()->create(['kode_barang' => 'B', 'inventory_category_id' => $alpha->id]);

        $response = $this->actingAs($this->admin())->get('/inventaris/inventory?inventory_sort=category&inventory_direction=asc&per_page=1');

        $response->assertInertia(fn (Assert $page) => $page
            ->component('inventory/index')
            ->has('items.data', 1)
            ->where('items.data.0.id', $expected->id));
    }

    public function test_register_item_name_sort_uses_related_names_before_pagination(): void
    {
        $first = InventoryItem::factory()->create(['kode_barang' => 'A', 'nama_jenis_barang' => 'Zulu']);
        $second = InventoryItem::factory()->create(['kode_barang' => 'B', 'nama_jenis_barang' => 'Alpha']);
        $first->units()->create(['register' => '001', 'condition' => 'B']);
        $expected = $second->units()->create(['register' => '002', 'condition' => 'B']);

        $response = $this->actingAs($this->admin())->get('/inventaris/inventory?registers_sort=name&registers_direction=asc&register_per_page=1');

        $response->assertInertia(fn (Assert $page) => $page
            ->component('inventory/index')
            ->has('registers.data', 1)
            ->where('registers.data.0.id', $expected->id)
            ->where('tableSorts.inventory', null)
            ->where('tableSorts.registers', ['key' => 'name', 'direction' => 'asc']));
    }

    public function test_asset_quantity_sort_orders_the_database_count_before_pagination(): void
    {
        $first = InventoryItem::factory()->create(['kode_barang' => 'A']);
        $second = InventoryItem::factory()->create(['kode_barang' => 'B']);
        $first->units()->create(['register' => '001', 'condition' => 'B']);
        $second->units()->create(['register' => '001', 'condition' => 'B']);
        $second->units()->create(['register' => '002', 'condition' => 'B']);

        $response = $this->actingAs($this->admin())->get('/inventaris/inventory?inventory_sort=quantity&inventory_direction=desc&per_page=1');

        $response->assertInertia(fn (Assert $page) => $page
            ->component('inventory/index')
            ->has('items.data', 1)
            ->where('items.data.0.id', $second->id)
            ->where('items.data.0.qty', 2));
    }

    public function test_rooms_sort_by_unit_count_before_pagination_with_deterministic_ties(): void
    {
        InventoryRoom::query()->create(['name' => 'Alpha', 'code' => 'A']);
        $first = InventoryRoom::query()->create(['name' => 'Zulu', 'code' => 'Z']);
        $second = InventoryRoom::query()->create(['name' => 'Beta', 'code' => 'B']);
        $item = InventoryItem::factory()->create();
        $item->units()->create(['register' => '001', 'condition' => 'B', 'inventory_room_id' => $first->id]);
        $item->units()->create(['register' => '002', 'condition' => 'B', 'inventory_room_id' => $second->id]);

        $response = $this->actingAs($this->admin())->get('/inventaris/inventory-rooms?rooms_sort=unit-count&rooms_direction=desc&per_page=1&page=2');

        $response->assertInertia(fn (Assert $page) => $page
            ->component('inventory-rooms/index')
            ->where('rooms.total', 3)
            ->has('rooms.data', 1)
            ->where('rooms.data.0.id', $second->id)
            ->where('tableSorts.rooms', ['key' => 'unit-count', 'direction' => 'desc']));
    }

    public static function lookupPages(): array
    {
        return ['create' => ['create'], 'edit' => ['edit']];
    }

    #[DataProvider('lookupPages')]
    public function test_room_lookup_sorts_related_room_names_before_pagination_without_changing_assignment(string $pageName): void
    {
        $room = InventoryRoom::query()->create(['name' => 'Zulu', 'code' => 'Z']);
        $otherRoom = InventoryRoom::query()->create(['name' => 'Alpha', 'code' => 'A']);
        $item = InventoryItem::factory()->create();
        $assigned = $item->units()->create(['register' => '001', 'condition' => 'B', 'inventory_room_id' => $room->id]);
        $expected = $item->units()->create(['register' => '002', 'condition' => 'B', 'inventory_room_id' => $otherRoom->id]);
        $path = $pageName === 'edit' ? "{$room->id}/edit" : 'create';

        $response = $this->actingAs($this->admin())->get('/inventaris/inventory-rooms/'.$path.'?room_lookup_sort=room&room_lookup_direction=asc&lookup_per_page=1');

        $response->assertInertia(function (Assert $page) use ($pageName, $expected, $assigned): void {
            $page->component('inventory-rooms/'.$pageName)
                ->where('lookupUnits.total', 2)
                ->has('lookupUnits.data', 1)
                ->where('lookupUnits.data.0.id', $expected->id)
                ->where('tableSorts.room_lookup', ['key' => 'room', 'direction' => 'asc']);

            if ($pageName === 'edit') {
                $page->where('room.unit_ids', [$assigned->id])
                    ->where('room.units.0.id', $assigned->id);
            }
        });
    }
}
