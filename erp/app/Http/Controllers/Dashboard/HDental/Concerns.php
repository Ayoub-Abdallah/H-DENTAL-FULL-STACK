<?php

namespace App\Http\Controllers\Dashboard\HDental;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;

/**
 * Small helpers shared by the H Dental API controllers.
 */
trait Concerns
{
    /**
     * @param  callable(mixed): array<string, mixed> $transform
     * @return array<string, mixed>
     */
    protected function paginated( LengthAwarePaginator $paginator, callable $transform, array $extra = [] ): array
    {
        return array_merge( [
            'data' => collect( $paginator->items() )->map( $transform )->values(),
            'meta' => [
                'total' => $paginator->total(),
                'per_page' => $paginator->perPage(),
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
            ],
        ], $extra );
    }

    /**
     * Paginates an in-memory collection the same way.
     *
     * @return array<string, mixed>
     */
    protected function paginateCollection( Collection $rows, int $page, int $perPage = 20, array $extra = [] ): array
    {
        $total = $rows->count();

        return array_merge( [
            'data' => $rows->forPage( max( 1, $page ), $perPage )->values(),
            'meta' => [
                'total' => $total,
                'per_page' => $perPage,
                'current_page' => max( 1, $page ),
                'last_page' => max( 1, (int) ceil( $total / $perPage ) ),
            ],
        ], $extra );
    }

    /**
     * @return array<string, mixed>
     */
    protected function success( string $message, array $data = [] ): array
    {
        return [ 'status' => 'success', 'message' => $message, 'data' => $data ];
    }
}
