<?php

namespace App\Console\Commands;

use App\Models\Tag;
use Faker\Factory as Faker;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class SeedTranslations extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'translations:seed {count=100000}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Seed the database with translations for testing scalability';

    /**
     * Execute the console command.
     */
    public function handle(): void
    {
        $count = (int) $this->argument('count');
        $locales = ['en', 'fr', 'es', 'de', 'ar'];
        $groups = ['auth', 'validation', 'messages', 'navigation', 'errors'];
        $chunkSize = 1000;

        $faker = Faker::create();

        // Create or find tags
        $tagNames = ['mobile', 'desktop', 'web'];
        $tags = [];
        foreach ($tagNames as $name) {
            $tags[] = Tag::firstOrCreate(['name' => $name]);
        }

        $this->info("Starting to seed $count translations...");
        $this->newLine();

        // Insert translations in chunks
        for ($i = 0; $i < $count; $i += $chunkSize) {
            $batch = [];
            $batchSize = min($chunkSize, $count - $i);

            for ($j = 0; $j < $batchSize; $j++) {
                $batch[] = [
                    'group' => $groups[array_rand($groups)],
                    'key' => 'key_' . uniqid(),
                    'locale' => $locales[array_rand($locales)],
                    'value' => $faker->sentence(),
                    'created_at' => now(),
                    'updated_at' => now(),
                ];
            }

            DB::table('translations')->insert($batch);

            $progressCount = $i + $batchSize;
            if ($progressCount % 10000 === 0 || $progressCount === $count) {
                $this->info("Inserted $progressCount / $count translations");
            }
        }

        $this->info("All translations inserted successfully!");
        $this->newLine();

        // Assign tags to 30% of translations
        $this->info('Assigning tags to 30% of translations...');

        $translationCount = DB::table('translations')->count();
        $taggedCount = (int) ($translationCount * 0.30);
        $translationIds = DB::table('translations')
            ->inRandomOrder()
            ->limit($taggedCount)
            ->pluck('id')
            ->toArray();

        $pivotBatch = [];
        foreach ($translationIds as $translationId) {
            // Assign 1-3 random tags to each translation
            $randomTags = array_rand($tags, random_int(1, min(3, count($tags))));
            $randomTags = is_array($randomTags) ? $randomTags : [$randomTags];

            foreach ($randomTags as $tagIndex) {
                $pivotBatch[] = [
                    'translation_id' => $translationId,
                    'tag_id' => $tags[$tagIndex]->id,
                ];
            }

            // Insert in chunks
            if (count($pivotBatch) >= $chunkSize) {
                DB::table('translation_tag')->insert($pivotBatch);
                $pivotBatch = [];
            }
        }

        // Insert remaining pivot records
        if (!empty($pivotBatch)) {
            DB::table('translation_tag')->insert($pivotBatch);
        }

        $this->info("Tagged $taggedCount translations with tags!");
        $this->newLine();
        $this->info('✓ Seeding completed successfully!');
    }
}
