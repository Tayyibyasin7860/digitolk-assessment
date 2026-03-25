<?php

namespace App\Services;

use App\Models\Translation;
use App\Repositories\TranslationRepository;
use Illuminate\Cache\CacheManager;
use Illuminate\Pagination\LengthAwarePaginator;

class TranslationService
{
    /**
     * Create a new service instance.
     */
    public function __construct(
        private TranslationRepository $repository,
        private CacheManager $cache
    ) {
    }

    /**
     * Get all translations with filters and pagination.
     *
     * @param array $filters
     * @return LengthAwarePaginator
     */
    public function index(array $filters): LengthAwarePaginator
    {
        return $this->repository->all($filters);
    }

    /**
     * Get a translation by ID.
     *
     * @param int $id
     * @return Translation|null
     */
    public function show(int $id): ?Translation
    {
        return $this->repository->findById($id);
    }

    /**
     * Create a new translation with tags.
     *
     * @param array $data
     * @param array $tagIds
     * @return Translation
     */
    public function store(array $data, array $tagIds = []): Translation
    {
        $translation = $this->repository->create($data);

        if (!empty($tagIds)) {
            $translation->tags()->sync($tagIds);
        }

        $this->cache->forget("translations_{$data['locale']}");

        return $translation->load('tags');
    }

    /**
     * Update a translation with tags.
     *
     * @param Translation $translation
     * @param array $data
     * @param array $tagIds
     * @return Translation
     */
    public function update(Translation $translation, array $data, array $tagIds = []): Translation
    {
        $oldLocale = $translation->locale;

        $this->repository->update($translation, $data);

        if (!empty($tagIds)) {
            $translation->tags()->sync($tagIds);
        }

        $this->cache->forget("translations_{$oldLocale}");

        if (isset($data['locale']) && $data['locale'] !== $oldLocale) {
            $this->cache->forget("translations_{$data['locale']}");
        }

        return $translation->load('tags');
    }

    /**
     * Delete a translation.
     *
     * @param Translation $translation
     * @return bool
     */
    public function destroy(Translation $translation): bool
    {
        $this->cache->forget("translations_{$translation->locale}");

        return $this->repository->delete($translation);
    }

    /**
     * Export translations by locale.
     *
     * @param string $locale
     * @param bool $grouped
     * @return array
     */
    public function export(string $locale, bool $grouped = false): array
    {
        if ($grouped) {
            return $this->repository->exportGroupedByLocale($locale);
        }

        return $this->cache->remember(
            "translations_{$locale}",
            3600,
            fn() => $this->repository->exportByLocale($locale)
        );
    }
}
