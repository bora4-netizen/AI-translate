<?php

namespace Tests;

use App\Models\User;
use App\Models\UserSetting;
use App\Services\AI\Contracts\AssistantProvider;
use App\Services\AI\Contracts\LanguageDetector;
use App\Services\AI\Contracts\OcrProvider;
use App\Services\AI\Contracts\SpeechToTextProvider;
use App\Services\AI\Contracts\TextToSpeechProvider;
use App\Services\AI\GoogleTranslateProvider;
use App\Services\AI\OpenAITranslationProvider;
use Database\Seeders\LanguageSeeder;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Tests\Support\Fakes\FakeAssistantProvider;
use Tests\Support\Fakes\FakeLanguageDetector;
use Tests\Support\Fakes\FakeOcrProvider;
use Tests\Support\Fakes\FakeSpeechToTextProvider;
use Tests\Support\Fakes\FakeTextToSpeechProvider;
use Tests\Support\Fakes\FakeTranslationProvider;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('private');
        $this->seed(LanguageSeeder::class);

        // Avoid contacting a real local AI engine during tests; dedicated
        // local-provider tests override this cached health response.
        Cache::put('linguaai.local.health', [
            'healthy' => false,
            'capabilities' => [],
            'models' => [],
        ], 3600);
    }

    /**
     * Simulate production behaviour where every HTTP request starts with
     * fresh auth guards (no cached resolved user from a previous request).
     */
    public function call($method, $uri, $parameters = [], $cookies = [], $files = [], $server = [], $content = null)
    {
        $this->app['auth']->forgetGuards();

        return parent::call($method, $uri, $parameters, $cookies, $files, $server, $content);
    }

    protected function makeUser(array $attributes = [], bool $admin = false): User
    {
        $user = User::factory()->create(array_merge([
            'role' => $admin ? 'admin' : 'user',
            'is_active' => true,
            'daily_quota' => null,
            'password' => 'Password123!',
        ], $attributes));

        UserSetting::create(['user_id' => $user->id]);

        return $user->fresh();
    }

    protected function tokenFor(User $user): string
    {
        return $user->createToken('test')->plainTextToken;
    }

    /** @return array<string, string> */
    protected function bearer(?User $user): array
    {
        return $user ? ['Authorization' => 'Bearer '.$this->tokenFor($user)] : [];
    }

    protected function useOpenAiTranslation(?FakeTranslationProvider $fake = null): FakeTranslationProvider
    {
        $fake ??= new FakeTranslationProvider('openai');
        $this->app->instance(OpenAITranslationProvider::class, $fake);

        return $fake;
    }

    protected function useGoogleTranslation(?FakeTranslationProvider $fake = null): FakeTranslationProvider
    {
        $fake ??= new FakeTranslationProvider('google', advanced: false, model: 'google-translate-v2');
        $this->app->instance(GoogleTranslateProvider::class, $fake);

        return $fake;
    }

    protected function useTts(?FakeTextToSpeechProvider $fake = null): FakeTextToSpeechProvider
    {
        $fake ??= new FakeTextToSpeechProvider;
        $this->app->instance(TextToSpeechProvider::class, $fake);

        return $fake;
    }

    protected function useStt(?FakeSpeechToTextProvider $fake = null): FakeSpeechToTextProvider
    {
        $fake ??= new FakeSpeechToTextProvider;
        $this->app->instance(SpeechToTextProvider::class, $fake);

        return $fake;
    }

    protected function useOcr(?FakeOcrProvider $fake = null): FakeOcrProvider
    {
        $fake ??= new FakeOcrProvider;
        $this->app->instance(OcrProvider::class, $fake);

        return $fake;
    }

    protected function useAssistant(?FakeAssistantProvider $fake = null): FakeAssistantProvider
    {
        $fake ??= new FakeAssistantProvider;
        $this->app->instance(AssistantProvider::class, $fake);

        return $fake;
    }

    protected function useDetector(?FakeLanguageDetector $fake = null): FakeLanguageDetector
    {
        $fake ??= new FakeLanguageDetector;
        $this->app->instance(LanguageDetector::class, $fake);

        return $fake;
    }
}
