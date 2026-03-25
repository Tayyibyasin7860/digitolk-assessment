<?php

namespace Tests\Feature;

use App\Models\Tag;
use App\Models\Translation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TranslationApiTest extends TestCase
{
    use RefreshDatabase;

    private array $authHeaders;

    protected function setUp(): void
    {
        parent::setUp();

        $user = User::factory()->create();
        $token = $user->createToken('test-token')->plainTextToken;

        $this->authHeaders = [
            'Authorization' => 'Bearer ' . $token,
            'Accept' => 'application/json',
        ];
    }

    public function test_post_translations_creates_translation(): void
    {
        $tag = Tag::create(['name' => 'mobile']);

        $payload = [
            'group' => 'messages',
            'key' => 'welcome',
            'locale' => 'en',
            'value' => 'Welcome',
            'tags' => [$tag->id],
        ];

        $response = $this->postJson('/api/translations', $payload, $this->authHeaders);

        $response->assertCreated()
            ->assertJsonPath('key', 'welcome')
            ->assertJsonPath('locale', 'en');

        $this->assertDatabaseHas('translations', [
            'key' => 'welcome',
            'locale' => 'en',
        ]);

        $translationId = $response->json('id');

        $this->assertDatabaseHas('translation_tag', [
            'translation_id' => $translationId,
            'tag_id' => $tag->id,
        ]);
    }

    public function test_get_translations_returns_paginated_list(): void
    {
        Translation::create([
            'group' => 'messages',
            'key' => 'welcome',
            'locale' => 'en',
            'value' => 'Welcome',
        ]);

        Translation::create([
            'group' => 'messages',
            'key' => 'bye',
            'locale' => 'en',
            'value' => 'Goodbye',
        ]);

        $response = $this->getJson('/api/translations', $this->authHeaders);

        $response->assertOk()
            ->assertJsonStructure([
                'current_page',
                'data',
                'first_page_url',
                'last_page',
                'last_page_url',
                'links',
                'next_page_url',
                'path',
                'per_page',
                'prev_page_url',
                'to',
                'total',
            ]);
    }

    public function test_get_translations_with_key_filter_returns_filtered_results(): void
    {
        Translation::create([
            'group' => 'messages',
            'key' => 'welcome_title',
            'locale' => 'en',
            'value' => 'Welcome title',
        ]);

        Translation::create([
            'group' => 'messages',
            'key' => 'other_key',
            'locale' => 'en',
            'value' => 'Other',
        ]);

        $response = $this->getJson('/api/translations?key=welcome', $this->authHeaders);

        $response->assertOk();

        $keys = collect($response->json('data'))->pluck('key')->all();

        $this->assertContains('welcome_title', $keys);
        $this->assertNotContains('other_key', $keys);
    }

    public function test_get_translations_with_tag_filter_returns_tagged_results(): void
    {
        $mobile = Tag::create(['name' => 'mobile']);
        $web = Tag::create(['name' => 'web']);

        $mobileTranslation = Translation::create([
            'group' => 'messages',
            'key' => 'mobile_key',
            'locale' => 'en',
            'value' => 'Mobile text',
        ]);
        $mobileTranslation->tags()->sync([$mobile->id]);

        $webTranslation = Translation::create([
            'group' => 'messages',
            'key' => 'web_key',
            'locale' => 'en',
            'value' => 'Web text',
        ]);
        $webTranslation->tags()->sync([$web->id]);

        $response = $this->getJson('/api/translations?tag=mobile', $this->authHeaders);

        $response->assertOk();

        $keys = collect($response->json('data'))->pluck('key')->all();

        $this->assertContains('mobile_key', $keys);
        $this->assertNotContains('web_key', $keys);
    }

    public function test_get_translation_by_id_returns_single_translation(): void
    {
        $translation = Translation::create([
            'group' => 'messages',
            'key' => 'welcome',
            'locale' => 'en',
            'value' => 'Welcome',
        ]);

        $response = $this->getJson('/api/translations/' . $translation->id, $this->authHeaders);

        $response->assertOk()
            ->assertJsonPath('id', $translation->id)
            ->assertJsonPath('key', 'welcome');
    }

    public function test_put_translation_updates_translation(): void
    {
        $translation = Translation::create([
            'group' => 'messages',
            'key' => 'welcome',
            'locale' => 'en',
            'value' => 'Welcome',
        ]);

        $payload = [
            'value' => 'Bienvenue',
            'locale' => 'fr',
        ];

        $response = $this->putJson('/api/translations/' . $translation->id, $payload, $this->authHeaders);

        $response->assertOk()
            ->assertJsonPath('value', 'Bienvenue')
            ->assertJsonPath('locale', 'fr');

        $this->assertDatabaseHas('translations', [
            'id' => $translation->id,
            'value' => 'Bienvenue',
            'locale' => 'fr',
        ]);
    }

    public function test_delete_translation_returns_204(): void
    {
        $translation = Translation::create([
            'group' => 'messages',
            'key' => 'welcome',
            'locale' => 'en',
            'value' => 'Welcome',
        ]);

        $response = $this->deleteJson('/api/translations/' . $translation->id, [], $this->authHeaders);

        $response->assertNoContent();

        $this->assertDatabaseMissing('translations', [
            'id' => $translation->id,
        ]);
    }

    public function test_get_export_returns_flat_json(): void
    {
        Translation::create([
            'group' => 'messages',
            'key' => 'welcome',
            'locale' => 'en',
            'value' => 'Welcome',
        ]);

        Translation::create([
            'group' => 'messages',
            'key' => 'bye',
            'locale' => 'en',
            'value' => 'Goodbye',
        ]);

        Translation::create([
            'group' => 'messages',
            'key' => 'welcome',
            'locale' => 'fr',
            'value' => 'Bienvenue',
        ]);

        $response = $this->getJson('/api/export?locale=en', $this->authHeaders);

        $response->assertOk()
            ->assertJson([
                'welcome' => 'Welcome',
                'bye' => 'Goodbye',
            ]);
    }

    public function test_get_export_with_grouped_true_returns_grouped_json(): void
    {
        Translation::create([
            'group' => 'auth',
            'key' => 'failed',
            'locale' => 'en',
            'value' => 'These credentials do not match our records.',
        ]);

        Translation::create([
            'group' => 'messages',
            'key' => 'welcome',
            'locale' => 'en',
            'value' => 'Welcome',
        ]);

        $response = $this->getJson('/api/export?locale=en&grouped=1', $this->authHeaders);

        $response->assertOk()
            ->assertJsonPath('auth.failed', 'These credentials do not match our records.')
            ->assertJsonPath('messages.welcome', 'Welcome');
    }

    public function test_all_protected_endpoints_return_401_without_token(): void
    {
        $tag = Tag::create(['name' => 'mobile']);
        $translation = Translation::create([
            'group' => 'messages',
            'key' => 'welcome',
            'locale' => 'en',
            'value' => 'Welcome',
        ]);

        $this->postJson('/api/translations', [
            'group' => 'messages',
            'key' => 'new_key',
            'locale' => 'en',
            'value' => 'New value',
            'tags' => [$tag->id],
        ])->assertUnauthorized();

        $this->getJson('/api/translations')->assertUnauthorized();
        $this->getJson('/api/translations?key=welcome')->assertUnauthorized();
        $this->getJson('/api/translations?tag=mobile')->assertUnauthorized();
        $this->getJson('/api/translations/' . $translation->id)->assertUnauthorized();

        $this->putJson('/api/translations/' . $translation->id, [
            'value' => 'Updated',
        ])->assertUnauthorized();

        $this->deleteJson('/api/translations/' . $translation->id)->assertUnauthorized();
        $this->getJson('/api/export?locale=en')->assertUnauthorized();
        $this->postJson('/api/logout')->assertUnauthorized();
    }
}
