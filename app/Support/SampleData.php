<?php

namespace App\Support;

use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Database\Query\Builder;

/**
 * One-liner used by dashboards/statistics to leave seeded sample rows and
 * impossible readings out of every figure they show.
 */
final class SampleData
{
    /**
     * @template TModel of \Illuminate\Database\Eloquent\Model
     *
     * @param  EloquentBuilder<TModel>|Builder  $query
     * @return ($query is EloquentBuilder<TModel> ? EloquentBuilder<TModel> : Builder)
     */
    public static function without($query, string $table)
    {
        $ids = app(SampleDataDetector::class)->excludedIds($table);

        return $ids === [] ? $query : $query->whereNotIn($table.'.id', $ids);
    }
}
