<?php

namespace Tests\Feature;

use App\Models\User;
use Faker\Factory as Faker;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

// This class seeds 7k+ records to stress API performance quickly in CI.
// Full-scale 100k load testing is covered by: php artisan translations:seed 100000
class PerformanceTest extends TestCase
{
    private static bool $seeded = false;

    private static ?string $seedToken = null;

    private string $token;

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();

        self::$seeded = false;
    }

    protected function setUp(): void
    {
        parent::setUp();

        $databasePath = database_path('performance_test.sqlite');

        if (!file_exists($databasePath)) {
            touch($databasePath);
        }

        config()->set('database.default', 'sqlite');
        config()->set('database.connections.sqlite.database', $databasePath);
        DB::purge('sqlite');
        DB::reconnect('sqlite');

        if (!self::$seeded) {
            if (file_exists($databasePath)) {
                unlink($databasePath);
            }

            touch($databasePath);
            config()->set('database.connections.sqlite.database', $databasePath);
            DB::purge('sqlite');
            DB::reconnect('sqlite');

            $this->artisan('migrate:fresh', ['--database' => 'sqlite']);

            DB::table('tags')->insertOrIgnore([
                ['name' => 'mobile'],
                ['name' => 'desktop'],
                ['name' => 'web'],
            ]);

            $tagIds = DB::table('tags')->pluck('id')->all();
            $faker = Faker::create();
            $groups = ['auth', 'validation', 'messages', 'navigation', 'errors'];
            $now = now();
            $chunkSize = 500;

            $records = [];
            for ($i = 1; $i <= 5000; $i++) {
                $records[] = [
                    'group' => $groups[array_rand($groups)],
                    'key' => 'key_' . uniqid('', true) . '_' . $i,
                    'locale' => 'en',
                    'value' => $faker->sentence(),
                    'created_at' => $now,
                    'updated_at' => $now,
                ];

                if (count($records) === $chunkSize) {
                    DB::table('translations')->insert($records);
                    $records = [];
                }
            }

            if (!empty($records)) {
                DB::table('translations')->insert($records);
            }

            $records = [];
            for ($i = 1; $i <= 2000; $i++) {
                $records[] = [
                    'group' => $groups[array_rand($groups)],
                    'key' => 'key_' . uniqid('', true) . '_extra_' . $i,
                    'locale' => $i % 2 === 0 ? 'fr' : 'es',
                    'value' => $faker->sentence(),
                    'created_at' => $now,
                    'updated_at' => $now,
                ];

                if (count($records) === $chunkSize) {
                    DB::table('translations')->insert($records);
                    $records = [];
                }
            }

            if (!empty($records)) {
                DB::table('translations')->insert($records);
            }

            $translationIds = DB::table('translations')->pluck('id')->all();
            $tagTargetCount = (int) floor(count($translationIds) * 0.30);
            shuffle($translationIds);
            $taggedTranslationIds = array_slice($translationIds, 0, $tagTargetCount);

            $pivotRows = [];
            foreach ($taggedTranslationIds as $translationId) {
                $selectedTagIndexes = array_rand($tagIds, random_int(1, min(3, count($tagIds))));
                $selectedTagIndexes = is_array($selectedTagIndexes) ? $selectedTagIndexes : [$selectedTagIndexes];

                foreach ($selectedTagIndexes as $index) {
                    $pivotRows[] = [
                        'translation_id' => $translationId,
                        'tag_id' => $tagIds[$index],
                    ];
                }

                if (count($pivotRows) >= $chunkSize) {
                    DB::table('translation_tag')->insertOrIgnore($pivotRows);
                    $pivotRows = [];
                }
            }

            if (!empty($pivotRows)) {
                DB::table('translation_tag')->insertOrIgnore($pivotRows);
            }

            $user = User::factory()->create();
            self::$seedToken = $user->createToken('perf-token')->plainTextToken;
            self::$seeded = true;
        }

        $this->token = self::$seedToken ?? '';
    }

    public function test_export_endpoint_responds_under_500ms(): void
    {
        $headers = [
            'Authorization' => 'Bearer ' . $this->token,
            'Accept' => 'application/json',
        ];

        $start = microtime(true);
        $response = $this->getJson('/api/export?locale=en', $headers);
        $responseTime = (microtime(true) - $start) * 1000;

        $this->assertLessThan(500, $responseTime, "Export endpoint exceeded 500ms: {$responseTime}ms");
        $response->assertStatus(200);
    }

    public function test_export_endpoint_cached_response_is_faster(): void
    {
        $headers = [
            'Authorization' => 'Bearer ' . $this->token,
            'Accept' => 'application/json',
        ];

        $start = microtime(true);
        $firstResponse = $this->getJson('/api/export?locale=en', $headers);
        $firstCallMs = (microtime(true) - $start) * 1000;

        $start = microtime(true);
        $secondResponse = $this->getJson('/api/export?locale=en', $headers);
        $secondCallMs = (microtime(true) - $start) * 1000;

        $this->assertLessThan($firstCallMs, $secondCallMs, 'Cached response should be faster than first call');
        $firstResponse->assertStatus(200);
        $secondResponse->assertStatus(200);
    }

    public function test_translations_list_responds_under_200ms(): void
    {
        $headers = [
            'Authorization' => 'Bearer ' . $this->token,
            'Accept' => 'application/json',
        ];

        $start = microtime(true);
        $response = $this->getJson('/api/translations', $headers);
        $responseTime = (microtime(true) - $start) * 1000;

        $this->assertLessThan(200, $responseTime, "List endpoint exceeded 200ms: {$responseTime}ms");
        $response->assertStatus(200);
    }

    public function test_search_by_locale_responds_under_200ms(): void
    {
        $headers = [
            'Authorization' => 'Bearer ' . $this->token,
            'Accept' => 'application/json',
        ];

        $start = microtime(true);
        $response = $this->getJson('/api/translations?locale=en', $headers);
        $responseTime = (microtime(true) - $start) * 1000;

        $this->assertLessThan(200, $responseTime, "Search by locale exceeded 200ms: {$responseTime}ms");
        $response->assertStatus(200);
    }

    public function test_search_by_tag_responds_under_200ms(): void
    {
        $headers = [
            'Authorization' => 'Bearer ' . $this->token,
            'Accept' => 'application/json',
        ];

        $start = microtime(true);
        $response = $this->getJson('/api/translations?tag=mobile', $headers);
        $responseTime = (microtime(true) - $start) * 1000;

        $this->assertLessThan(200, $responseTime, "Search by tag exceeded 200ms: {$responseTime}ms");
        $response->assertStatus(200);
    }

    public function test_export_with_large_dataset_returns_correct_format(): void
    {
        $headers = [
            'Authorization' => 'Bearer ' . $this->token,
            'Accept' => 'application/json',
        ];

        $response = $this->getJson('/api/export?locale=en', $headers);
        $response->assertStatus(200);

        $data = $response->json();

        $this->assertIsArray($data);
        $this->assertNotSame(range(0, max(0, count($data) - 1)), array_keys($data));
        $this->assertGreaterThanOrEqual(100, count($data));

        foreach ($data as $value) {
            $this->assertIsString($value);
        }
    }
}
