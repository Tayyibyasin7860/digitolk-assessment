<?php

namespace App\Repositories;

use App\Models\Translation;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;

class TranslationRepository
{
    /**
     * Get all translations with optional filters and pagination.
     *
     * @param array $filters
    * @return LengthAwarePaginator
     */
    public function all(array $filters = []): LengthAwarePaginator
    {
        $query = Translation::with('tags');

        $query->when(
            isset($filters['locale']),
            fn($q) => $q->where('locale', $filters['locale'])
        );

        $query->when(
            isset($filters['key']),
            fn($q) => $q->where('key', 'LIKE', '%' . $filters['key'] . '%')
        );

        $query->when(
            isset($filters['content']),
            fn($q) => $q->where('value', 'LIKE', '%' . $filters['content'] . '%')
        );

        $query->when(
            isset($filters['tag']),
            fn($q) => $q->whereHas('tags', fn($subQuery) => $subQuery->where('name', $filters['tag']))
        );

        return $query->paginate(50);
    }

    /**
     * Find a translation by ID with tags.
     *
     * @param int $id
     * @return Translation|null
     */
    public function findById(int $id): ?Translation
    {
        return Translation::with('tags')->find($id);
    }

    /**
     * Create a new translation.
     *
     * @param array $data
     * @return Translation
     */
    public function create(array $data): Translation
    {
        return Translation::create($data);
    }

    /**
     * Update a translation.
     *
     * @param Translation $translation
     * @param array $data
     * @return Translation
     */
    public function update(Translation $translation, array $data): Translation
    {
        $translation->update($data);
        return $translation;
    }

    /**
     * Delete a translation.
     *
     * @param Translation $translation
     * @return bool
     */
    public function delete(Translation $translation): bool
    {
        return $translation->delete();
    }

    /**
     * Export translations by locale as key-value pairs.
     *
     * @param string $locale
     * @return array
     */
    public function exportByLocale(string $locale): array
    {
        return DB::table('translations')
            ->select(['key', 'value'])
            ->where('locale', $locale)
            ->pluck('value', 'key')
            ->toArray();
    }

    /**
     * Export translations by locale grouped by group.
     *
     * @param string $locale
     * @return array
     */
    public function exportGroupedByLocale(string $locale): array
    {
        $rows = DB::table('translations')
            ->select(['group', 'key', 'value'])
            ->where('locale', $locale)
            ->get();

        $result = [];
        foreach ($rows as $row) {
            $group = $row->group ?? 'default';
            $result[$group][$row->key] = $row->value;
        }
        return $result;
    }
}
