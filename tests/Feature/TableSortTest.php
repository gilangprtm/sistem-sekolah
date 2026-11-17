<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\TableSort;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class TableSortTest extends TestCase
{
    use RefreshDatabase;

    public function test_allowlisted_sort_orders_full_result_set_before_pagination_with_stable_ties(): void
    {
        $first = User::factory()->create(['name' => 'Shared', 'email' => 'z@example.com']);
        $second = User::factory()->create(['name' => 'Shared', 'email' => 'a@example.com']);
        $third = User::factory()->create(['name' => 'Alpha', 'email' => 'm@example.com']);
        $request = Request::create('/', 'GET', ['users_sort' => 'email', 'users_direction' => 'asc']);
        $query = User::query()->orderBy('name');

        TableSort::apply($query, $request, 'users', ['name' => 'name', 'email' => 'email']);

        $this->assertSame([$second->id], (clone $query)->paginate(1, ['*'], 'page', 1)->pluck('id')->all());
        $this->assertSame([$third->id], (clone $query)->paginate(1, ['*'], 'page', 2)->pluck('id')->all());
        $this->assertSame([$first->id], (clone $query)->paginate(1, ['*'], 'page', 3)->pluck('id')->all());
        $this->assertSame(['key' => 'email', 'direction' => 'asc'], Inertia::getShared('tableSorts.users'));

        $tiedQuery = User::query()->orderByDesc('id');
        TableSort::apply($tiedQuery, Request::create('/', 'GET', ['users_sort' => 'name', 'users_direction' => 'desc']), 'users', ['name' => 'name']);
        $this->assertSame([$first->id, $second->id, $third->id], $tiedQuery->pluck('id')->all());
    }

    #[DataProvider('invalidSorts')]
    public function test_invalid_or_reset_sort_preserves_endpoint_default_and_reports_no_active_sort(mixed $key, mixed $direction): void
    {
        $first = User::factory()->create(['name' => 'Zulu']);
        $second = User::factory()->create(['name' => 'Alpha']);
        $request = Request::create('/', 'GET', ['users_sort' => $key, 'users_direction' => $direction]);
        $query = User::query()->orderByDesc('name');

        TableSort::apply($query, $request, 'users', ['name' => 'name']);

        $this->assertSame([$first->id, $second->id], $query->pluck('id')->all());
        $this->assertNull(Inertia::getShared('tableSorts.users'));
    }

    public function test_query_builder_sort_keeps_other_tables_default_order_and_normalized_state_independent(): void
    {
        $zulu = User::factory()->create(['name' => 'Zulu']);
        $alpha = User::factory()->create(['name' => 'Alpha']);
        $request = Request::create('/', 'GET', ['buyers_sort' => 'name', 'buyers_direction' => 'asc']);
        $buyers = DB::table('users')->orderByDesc('name');
        $transactions = User::query()->orderByDesc('name');

        TableSort::apply($buyers, $request, 'buyers', ['name' => 'name'], 'users.id');
        TableSort::apply($transactions, $request, 'transactions', ['name' => 'name']);

        $this->assertSame([$alpha->id, $zulu->id], $buyers->pluck('id')->all());
        $this->assertSame([$zulu->id, $alpha->id], $transactions->pluck('id')->all());
        $this->assertSame(['key' => 'name', 'direction' => 'asc'], Inertia::getShared('tableSorts.buyers'));
        $this->assertNull(Inertia::getShared('tableSorts.transactions'));
    }

    /** @return array<string, array{mixed, mixed}> */
    public static function invalidSorts(): array
    {
        return [
            'reset' => [null, null],
            'unknown key' => ['password', 'asc'],
            'SQL identifier' => ['name desc; drop table users', 'asc'],
            'invalid direction' => ['name', 'sideways'],
            'uppercase direction' => ['name', 'ASC'],
            'missing direction' => ['name', null],
            'array key' => [['name'], 'asc'],
            'array direction' => ['name', ['desc']],
        ];
    }
}
