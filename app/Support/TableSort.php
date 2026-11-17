<?php

namespace App\Support;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Http\Request;
use Inertia\Inertia;

final class TableSort
{
    /**
     * Apply only endpoint-owned sort expressions, retaining the original order on reset.
     *
     * @template TModel of Model
     *
     * @param  Builder<TModel>|QueryBuilder  $query
     * @param array<string, string|Builder<*>|QueryBuilder> $columns
     * @return Builder<TModel>|QueryBuilder
     */
    public static function apply(Builder|QueryBuilder $query, Request $request, string $scope, array $columns, ?string $tieBreaker = null): Builder|QueryBuilder
    {
        $key = $request->query($scope.'_sort');
        $direction = $request->query($scope.'_direction');
        $isValidSort = is_string($key) && array_key_exists($key, $columns)
            && in_array($direction, ['asc', 'desc'], true);

        Inertia::share('tableSorts.'.$scope, $isValidSort ? ['key' => $key, 'direction' => $direction] : null);

        if ($isValidSort) {
            $query->reorder()->orderBy($columns[$key], $direction);
        }

        $tieBreaker ??= $query instanceof Builder ? $query->getModel()->getQualifiedKeyName() : null;
        if ($tieBreaker !== null) {
            $query->orderBy($tieBreaker);
        }

        return $query;
    }
}
