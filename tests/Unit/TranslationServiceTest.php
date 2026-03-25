<?php

namespace Tests\Unit;

use App\Models\Translation;
use App\Repositories\TranslationRepository;
use App\Services\TranslationService;
use Illuminate\Cache\CacheManager;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Mockery;
use Tests\TestCase;

class TranslationServiceTest extends TestCase
{
    protected function tearDown(): void
    {
        Mockery::close();

        parent::tearDown();
    }

    public function test_store_creates_translation_and_clears_cache(): void
    {
        $repository = Mockery::mock(TranslationRepository::class);
        $cache = Mockery::mock(CacheManager::class);
        $service = new TranslationService($repository, $cache);

        $data = [
            'group' => 'messages',
            'key' => 'welcome',
            'locale' => 'en',
            'value' => 'Welcome',
        ];
        $tagIds = [1, 2];

        $translation = Mockery::mock(Translation::class);
        $relation = Mockery::mock(BelongsToMany::class);

        $repository->shouldReceive('create')->once()->with($data)->andReturn($translation);
        $translation->shouldReceive('tags')->once()->andReturn($relation);
        $relation->shouldReceive('sync')->once()->with($tagIds);
        $cache->shouldReceive('forget')->once()->with('translations_en');
        $translation->shouldReceive('load')->once()->with('tags')->andReturnSelf();

        $result = $service->store($data, $tagIds);

        $this->assertSame($translation, $result);
    }

    public function test_update_clears_cache_for_old_and_new_locale(): void
    {
        $repository = Mockery::mock(TranslationRepository::class);
        $cache = Mockery::mock(CacheManager::class);
        $service = new TranslationService($repository, $cache);

        $translation = Mockery::mock(Translation::class)->makePartial();
        $translation->locale = 'en';

        $data = [
            'locale' => 'fr',
            'value' => 'Bienvenue',
        ];

        $repository->shouldReceive('update')->once()->with($translation, $data)->andReturn($translation);
        $cache->shouldReceive('forget')->once()->with('translations_en');
        $cache->shouldReceive('forget')->once()->with('translations_fr');
        $translation->shouldReceive('load')->once()->with('tags')->andReturnSelf();

        $result = $service->update($translation, $data);

        $this->assertSame($translation, $result);
    }

    public function test_destroy_clears_cache(): void
    {
        $repository = Mockery::mock(TranslationRepository::class);
        $cache = Mockery::mock(CacheManager::class);
        $service = new TranslationService($repository, $cache);

        $translation = Mockery::mock(Translation::class)->makePartial();
        $translation->locale = 'en';

        $cache->shouldReceive('forget')->once()->with('translations_en');
        $repository->shouldReceive('delete')->once()->with($translation)->andReturnTrue();

        $result = $service->destroy($translation);

        $this->assertTrue($result);
    }

    public function test_export_returns_cached_result(): void
    {
        $repository = Mockery::mock(TranslationRepository::class);
        $cache = Mockery::mock(CacheManager::class);
        $service = new TranslationService($repository, $cache);

        $repository->shouldReceive('exportByLocale')->once()->with('en')->andReturn([
            'welcome' => 'Welcome',
        ]);

        $cache->shouldReceive('remember')
            ->once()
            ->with('translations_en', 3600, Mockery::type('Closure'))
            ->andReturnUsing(fn(string $key, int $ttl, callable $callback) => $callback());

        $result = $service->export('en');

        $this->assertSame(['welcome' => 'Welcome'], $result);
    }

    public function test_export_with_grouped_true_returns_grouped_structure(): void
    {
        $repository = Mockery::mock(TranslationRepository::class);
        $cache = Mockery::mock(CacheManager::class);
        $service = new TranslationService($repository, $cache);

        $expected = [
            'auth' => [
                'failed' => 'Authentication failed',
            ],
            'messages' => [
                'welcome' => 'Welcome',
            ],
        ];

        $cache->shouldNotReceive('remember');
        $repository->shouldReceive('exportGroupedByLocale')->once()->with('en')->andReturn($expected);

        $result = $service->export('en', true);

        $this->assertSame($expected, $result);
    }
}
