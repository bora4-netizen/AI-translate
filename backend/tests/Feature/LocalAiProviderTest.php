<?php

namespace Tests\Feature;

use App\Services\AI\Dto\TranslationRequest;
use App\Services\AI\LocalOcrProvider;
use App\Services\AI\LocalSpeechToTextProvider;
use App\Services\AI\LocalTextToSpeechProvider;
use App\Services\AI\LocalTranslationProvider;
use App\Services\SettingsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\Support\Fixtures;
use Tests\TestCase;

class LocalAiProviderTest extends TestCase
{
    use RefreshDatabase;

    /** @return array<string, string> */
    protected function adminHeaders(): array
    {
        $admin = $this->makeUser(['email' => 'admin-local-'.uniqid().'@example.com'], admin: true);

        return $this->bearer($admin);
    }

    protected function enableLocalEngine(array $capabilities = []): void
    {
        Cache::put('linguaai.local.health', [
            'healthy' => true,
            'capabilities' => array_merge([
                'translation' => true,
                'assistant' => true,
                'language_detection' => true,
                'image_ocr' => true,
                'speech_to_text' => true,
                'text_to_speech' => true,
                'advanced_translation' => true,
            ], $capabilities),
            'models' => [
                'translation' => 'facebook/nllb-200-distilled-600M',
                'assistant' => 'Qwen/Qwen2.5-0.5B-Instruct',
                'ocr' => 'tesseract-5',
                'speech_to_text' => 'faster-whisper-base',
                'text_to_speech' => 'piper:en_US-lessac-medium',
            ],
        ], 3600);
    }

    public function test_local_engine_capabilities_are_reported_without_api_keys(): void
    {
        $this->enableLocalEngine();

        $this->getJson('/api/v1/config')->assertOk()
            ->assertJsonPath('data.capabilities.translation', true)
            ->assertJsonPath('data.capabilities.assistant', true)
            ->assertJsonPath('data.capabilities.image_ocr', true)
            ->assertJsonPath('data.capabilities.speech_to_text', true)
            ->assertJsonPath('data.capabilities.text_to_speech', true)
            ->assertJsonPath('data.capabilities.document_translation', true);

        $headers = $this->adminHeaders();
        $this->withHeaders($headers)->getJson('/api/v1/admin/providers')->assertOk()
            ->assertJsonPath('data.local.configured', true)
            ->assertJsonPath('data.local.models.translation', 'facebook/nllb-200-distilled-600M')
            ->assertJsonPath('data.order.0', 'local');
    }

    public function test_admin_can_test_and_configure_the_local_engine(): void
    {
        $headers = $this->adminHeaders();

        $this->withHeaders($headers)->putJson('/api/v1/admin/providers/local', [
            'url' => 'http://127.0.0.1:8100/',
        ])->assertOk()->assertJsonPath('data.local.fields.url', 'http://127.0.0.1:8100');

        Http::fake([
            '127.0.0.1:8100/health' => Http::response([
                'status' => 'ok',
                'capabilities' => ['translation' => true, 'assistant' => true],
                'models' => ['translation' => 'nllb-local'],
            ]),
        ]);

        $this->withHeaders($headers)->postJson('/api/v1/admin/providers/local/test')
            ->assertOk()
            ->assertJsonPath('data.connected', true)
            ->assertJsonPath('data.details.models.translation', 'nllb-local');

        $this->assertSame('http://127.0.0.1:8100', app(SettingsService::class)->provider('local', 'url'));
    }

    public function test_guest_can_translate_keyless_using_local_engine(): void
    {
        $this->enableLocalEngine();

        Http::fake([
            '127.0.0.1:8010/translate' => Http::response([
                'success' => true,
                'translation' => 'សួស្តី! តើអ្នកសុខសប្បាយទេ?',
                'detected_source_language' => 'en',
                'alternatives' => [],
                'grammar_notes' => [],
                'word_explanations' => [],
                'provider' => 'local',
                'model' => 'facebook/nllb-200-distilled-600M',
                'input_tokens' => 0,
                'output_tokens' => 0,
            ]),
        ]);

        $this->postJson('/api/v1/translations', [
            'text' => 'Hello! How are you?',
            'source_language' => 'auto',
            'target_language' => 'km',
        ])->assertOk()
            ->assertJsonPath('data.translation.translated_text', 'សួស្តី! តើអ្នកសុខសប្បាយទេ?')
            ->assertJsonPath('data.translation.provider', 'local')
            ->assertJsonPath('data.translation.model', 'facebook/nllb-200-distilled-600M')
            ->assertJsonPath('data.warnings', []);

        Http::assertSent(fn ($request) => str_ends_with($request->url(), '/translate')
            && $request['target_language'] === 'km'
            && $request['source_language'] === 'auto');
    }

    public function test_local_translation_provider_maps_batch_and_advanced_fields(): void
    {
        $this->enableLocalEngine();

        Http::fake([
            '127.0.0.1:8010/translate' => Http::response([
                'translation' => 'សួស្តី',
                'detected_source_language' => 'en',
                'alternatives' => [['text' => 'ជំរាបសួរ', 'nuance' => 'Formal']],
                'grammar_notes' => [],
                'word_explanations' => [['term' => 'Hello', 'meaning' => 'Greeting']],
                'provider' => 'local',
                'model' => 'nllb-600M',
            ]),
            '127.0.0.1:8010/translate-batch' => Http::response([
                'translations' => ['សួស្តី', ''],
                'provider' => 'local',
                'model' => 'nllb-600M',
                'input_tokens' => 0,
                'output_tokens' => 0,
                'units' => 10,
            ]),
        ]);

        $provider = app(LocalTranslationProvider::class);
        $base = new TranslationRequest(text: 'Hello', sourceLanguage: 'en', targetLanguage: 'km', alternatives: true);

        $single = $provider->translate($base);
        $this->assertSame('សួស្តី', $single->text);
        $this->assertSame('local', $single->provider);
        $this->assertSame('en', $single->detectedSourceLanguage);
        $this->assertSame('ជំរាបសួរ', $single->alternatives[0]['text']);
        $this->assertSame('Greeting', $single->wordExplanations[0]['meaning']);
        $this->assertSame(0.0, $single->costUsd);

        $batch = $provider->translateBatch(['Hello', ''], $base);
        $this->assertSame(['សួស្តី', ''], $batch['translations']);
        $this->assertSame('local', $batch['provider']);
        $this->assertSame(0.0, $batch['cost_usd']);
    }

    public function test_user_can_chat_with_keyless_local_assistant(): void
    {
        $this->enableLocalEngine();
        $user = $this->makeUser();
        $headers = $this->bearer($user);

        Http::fake([
            '127.0.0.1:8010/assistant' => Http::response([
                'content' => 'Formal Khmer greetings use ជំរាបសួរ.',
                'provider' => 'local',
                'model' => 'Qwen/Qwen2.5-0.5B-Instruct',
                'input_tokens' => 42,
                'output_tokens' => 18,
                'finish_reason' => 'stop',
            ]),
        ]);

        $conversation = $this->withHeaders($headers)->postJson('/api/v1/assistant/conversations', [])->assertCreated()->json('data.id');

        $this->withHeaders($headers)->postJson("/api/v1/assistant/conversations/{$conversation}/messages", [
            'message' => 'How do I greet someone formally in Khmer?',
        ])->assertCreated()
            ->assertJsonPath('data.assistant_message.content', 'Formal Khmer greetings use ជំរាបសួរ.')
            ->assertJsonPath('data.assistant_message.metadata.provider', 'local')
            ->assertJsonPath('data.assistant_message.metadata.model', 'Qwen/Qwen2.5-0.5B-Instruct')
            ->assertJsonPath('data.assistant_message.tokens', 60);
    }

    public function test_local_ocr_stt_and_tts_providers_work_keyless(): void
    {
        $this->enableLocalEngine();

        Http::fake([
            '127.0.0.1:8010/ocr' => Http::response([
                'text' => 'Hello LinguaAI',
                'blocks' => [[
                    'text' => 'Hello LinguaAI',
                    'bbox' => ['x' => 35, 'y' => 266, 'width' => 113, 'height' => 83],
                    'confidence' => 0.92,
                ]],
                'detected_language' => 'en',
                'provider' => 'local',
                'model' => 'tesseract-5',
            ]),
            '127.0.0.1:8010/transcribe' => Http::response([
                'text' => 'Hello world',
                'language' => 'en',
                'duration_seconds' => 2.5,
                'segments' => [],
                'provider' => 'local',
                'model' => 'faster-whisper-base',
            ]),
            '127.0.0.1:8010/synthesize' => Http::response('RIFFFAKEWAV', 200, [
                'Content-Type' => 'audio/wav',
                'X-Audio-Format' => 'wav',
                'X-Local-TTS-Model' => 'piper:en_US-lessac-medium',
            ]),
        ]);

        $ocr = app(LocalOcrProvider::class)->extract(__FILE__, 'image/png', ['en']);
        $this->assertSame('Hello LinguaAI', $ocr->text);
        $this->assertSame('en', $ocr->language);
        $this->assertSame(0.035, $ocr->blocks[0]['bbox']['x']);
        $this->assertSame('tesseract-5', $ocr->model);

        $stt = app(LocalSpeechToTextProvider::class)->transcribe(__FILE__, 'en');
        $this->assertSame('Hello world', $stt->text);
        $this->assertSame('en', $stt->language);
        $this->assertSame('faster-whisper-base', $stt->model);
        $this->assertSame(0.0, $stt->costUsd);

        $tts = app(LocalTextToSpeechProvider::class)->synthesize('Hello world', 'en', 'alloy');
        $this->assertSame('RIFFFAKEWAV', $tts->audio);
        $this->assertSame('audio/wav', $tts->mimeType);
        $this->assertSame('local', $tts->provider);
        $this->assertSame(0.0, $tts->costUsd);
    }

    public function test_document_translation_reports_the_local_model_label(): void
    {
        $this->enableLocalEngine();
        $user = $this->makeUser();
        $headers = $this->bearer($user);

        Http::fake([
            '127.0.0.1:8010/translate-batch' => Http::response([
                'translations' => ['សួស្តី ពិភពលោក'],
                'provider' => 'local',
                'model' => 'facebook/nllb-200-distilled-600M',
                'input_tokens' => 0,
                'output_tokens' => 0,
                'units' => 12,
            ]),
        ]);

        $this->withHeaders($headers)->post('/api/v1/documents/translate', [
            'file' => Fixtures::upload('hello.txt', 'Hello world'),
            'target_language' => 'km',
            'source_language' => 'en',
        ], ['Accept' => 'application/json'])->assertStatus(202)
            ->assertJsonPath('data.translation.provider', 'local')
            ->assertJsonPath('data.translation.model', 'facebook/nllb-200-distilled-600M');
    }
}
