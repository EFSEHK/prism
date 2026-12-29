<?php

namespace App\Support;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class CaseInsensitiveName
{
    public static function fold(string $name): string
    {
        return mb_strtolower(trim($name));
    }

    /**
     * @template TModel of Model
     *
     * @param  Builder<TModel>  $query
     * @return TModel|null
     */
    public static function find(Builder $query, string $name): ?Model
    {
        return (clone $query)
            ->whereRaw('LOWER(name) = ?', [self::fold($name)])
            ->orderBy('id')
            ->first();
    }

    /**
     * @template TModel of Model
     *
     * @param  Builder<TModel>  $query
     */
    public static function exists(Builder $query, string $name, ?int $ignoreId = null): bool
    {
        $query = (clone $query)->whereRaw('LOWER(name) = ?', [self::fold($name)]);
        if ($ignoreId !== null) {
            $query->where('id', '!=', $ignoreId);
        }

        return $query->exists();
    }

    /**
     * @template TModel of Model
     *
     * @param  class-string<TModel>  $modelClass
     * @param  array<string, mixed>  $scope
     * @param  array<string, mixed>  $create
     * @return TModel
     */
    public static function firstOrCreate(string $modelClass, array $scope, string $name, array $create = []): Model
    {
        $query = $modelClass::query()->where($scope);
        $existing = self::find($query, $name);
        if ($existing) {
            return $existing;
        }

        return $modelClass::query()->create(array_merge($scope, $create, ['name' => $name]));
    }
}
