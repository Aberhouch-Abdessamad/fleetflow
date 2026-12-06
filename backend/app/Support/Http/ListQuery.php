<?php

declare(strict_types=1);

namespace App\Support\Http;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

/**
 * Applies the API's standard list conventions:
 *   ?search=term       LIKE search over whitelisted columns
 *   ?sort=name|-name   whitelisted sort fields only (- = descending)
 *   ?per_page=25       capped by config('fleetflow.pagination.max')
 */
final class ListQuery
{
    /**
     * @param  list<string>  $searchable
     * @param  list<string>  $sortable
     */
    public static function paginate(
        Builder $query,
        Request $request,
        array $searchable = [],
        array $sortable = [],
        string $defaultSort = '-created_at',
    ): LengthAwarePaginator {
        $search = trim((string) $request->query('search', ''));

        if ($search !== '' && $searchable !== []) {
            $term = '%'.addcslashes($search, '%_\\').'%';
            $query->where(function (Builder $q) use ($searchable, $term) {
                foreach ($searchable as $column) {
                    $q->orWhere($q->qualifyColumn($column), 'like', $term);
                }
            });
        }

        $sort = (string) $request->query('sort', $defaultSort);
        $direction = str_starts_with($sort, '-') ? 'desc' : 'asc';
        $field = ltrim($sort, '-');

        if (! in_array($field, $sortable, true)) {
            $field = ltrim($defaultSort, '-');
            $direction = str_starts_with($defaultSort, '-') ? 'desc' : 'asc';
        }

        $query->orderBy($query->qualifyColumn($field), $direction)->orderBy($query->qualifyColumn('id'), $direction);

        $perPage = (int) $request->query('per_page', (string) config('fleetflow.pagination.default'));
        $perPage = max(1, min($perPage, (int) config('fleetflow.pagination.max')));

        return $query->paginate($perPage)->withQueryString();
    }
}
