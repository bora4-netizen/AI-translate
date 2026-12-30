<?php

namespace Tests\Feature;

use App\Exceptions\ProviderRequestException;
use App\Models\ImageTranslation;
use App\Models\SystemSetting;
use App\Services\AI\Dto\OcrResult;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\Support\Fakes\FakeOcrProvider;
use Tests\Support\Fakes\FakeTranslationProvider;
use Tests\Support\Fixtures;
use Tests\TestCase;

class ImageTranslationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->useOpenAiTranslation(new FakeTranslationProvider(
            batchResponder: fn (string $segment, $base) => match ($segment) {
                'សួស្តី' => 'Hello',
                'ពិភពលោក' => 'World',
                default => '«'.$base->targetLanguage.'» '.$segment,
            },
        ));
    }

    protected function uploadPng(string $name = 'menu.png'): \Illuminate\Http\UploadedFile
    {
        return Fixtures::upload($name, Fixtures::pngBytes(240, 160));
    }

    public function test_guest_can_translate_khmer_image_text_and_receive_rendered_svg(): void
    {
        $ocr = $this->useOcr(new FakeOcrProvider(language: 'km'));

        $response = $this->post('/api/v1/images/translate', [
            'image' => $this->uploadPng(),
            'target_language' => 'en',
            'source_language' => 'auto',
        ], ['Accept' => 'application/json']);

        $response->assertCreated()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.image.status', 'completed')
            ->assertJsonPath('data.image.source_language', 'km')
            ->assertJsonPath('data.image.target_language', 'en')
            ->assertJsonPath('data.image.width', 240)
            ->assertJsonPath('data.image.height', 160)
            ->assertJsonPath('data.image.source_text', "សួស្តី\nពិភពលោក")
            ->assertJsonPath('data.image.translated_text', "Hello\nWorld")
            ->assertJsonPath('data.image.blocks.0.text', 'សួស្តី')
            ->assertJsonPath('data.image.blocks.0.translated_text', 'Hello')
            ->assertJsonPath('data.image.blocks.1.translated_text', 'World')
            ->assertJsonPath('data.image.blocks.0.bbox.x', 0.1)
            ->assertJsonPath('data.quota.used', 1)
            ->assertJsonPath('data.quota.limit', 4);

        $this->assertCount(1, $ocr->calls);
        $this->assertTrue($ocr->calls[0]['exists']);
        $this->assertSame('image/png', $ocr->calls[0]['mime']);

        $record = ImageTranslation::firstOrFail();
        $this->assertNull($record->user_id);
        Storage::disk('private')->assertExists($record->original_path);
        Storage::disk('private')->assertExists($record->translated_image_path);

        // Original signed URL serves exactly the uploaded bytes.
        $original = $this->get($response->json('data.image.original_url'));
        $original->assertOk();
        $this->assertSame(Fixtures::pngBytes(240, 160), $original->streamedContent());

        // Translated SVG embeds original image + white boxes + translated text in the right positions.
        $svgResponse = $this->get($response->json('data.image.translated_image_url'));
        $svgResponse->assertOk();
        $this->assertStringContainsString('image/svg+xml', $svgResponse->headers->get('Content-Type'));
        $this->assertStringContainsString("default-src 'none'", (string) $svgResponse->headers->get('Content-Security-Policy'));

        $svg = $svgResponse->streamedContent();
        $this->assertStringContainsString('<svg', $svg);
        $this->assertStringContainsString('viewBox="0 0 240 160"', $svg);
        $this->assertStringContainsString('data:image/png;base64,'.base64_encode(Fixtures::pngBytes(240, 160)), $svg);
        $this->assertStringContainsString('Hello', $svg);
        $this->assertStringContainsString('World', $svg);
        $this->assertStringContainsString('Kantumruy Pro', $svg);
        $this->assertStringContainsString('clipPath', $svg);

        // Unsigned/tampered URLs rejected.
        $this->get(str_replace('signature=', 'signature=00', $response->json('data.image.translated_image_url')))->assertStatus(403);
        $this->get('/api/v1/files/images/'.$record->id.'/original')->assertStatus(403);

        // Usage logs: one billable image translation + non-billable OCR and batch sub-calls.
        $this->assertDatabaseHas('usage_logs', ['feature' => 'image_translation', 'billable' => 1, 'status' => 'success', 'units' => 2]);
        $this->assertDatabaseHas('usage_logs', ['feature' => 'image_ocr', 'billable' => 0, 'status' => 'success']);
        $this->assertDatabaseCount('usage_logs', 3);
    }

    public function test_detected_source_equal_to_target_keeps_original_text_without_translation_call(): void
    {
        $fake = new FakeTranslationProvider;
        $this->useOpenAiTranslation($fake);
        $this->useOcr(new FakeOcrProvider(language: 'km'));

        // Auto-detected Khmer → target Khmer: nothing to translate, no provider call.
        $response = $this->post('/api/v1/images/translate', [
            'image' => $this->uploadPng(),
            'target_language' => 'km',
            'source_language' => 'auto',
        ], ['Accept' => 'application/json']);

        $response->assertCreated()
            ->assertJsonPath('data.image.source_language', 'km')
            ->assertJsonPath('data.image.translated_text', "សួស្តី\nពិភពលោក");
        $this->assertSame([], $fake->batchCalls);

        // Explicit same source and target is rejected.
        $this->post('/api/v1/images/translate', [
            'image' => $this->uploadPng(),
            'target_language' => 'km',
            'source_language' => 'km',
        ], ['Accept' => 'application/json'])
            ->assertStatus(422)->assertJsonStructure(['error' => ['details' => ['target_language']]]);
    }

    public function test_explicit_source_language_is_passed_as_ocr_hint(): void
    {
        $ocr = $this->useOcr(new FakeOcrProvider(language: 'th', blocks: [
            ['id' => 1, 'text' => 'สวัสดี', 'bbox' => ['x' => 0.1, 'y' => 0.1, 'width' => 0.4, 'height' => 0.2], 'confidence' => 0.9],
        ]));

        $this->post('/api/v1/images/translate', [
            'image' => $this->uploadPng(),
            'target_language' => 'en',
            'source_language' => 'th',
        ], ['Accept' => 'application/json'])->assertCreated()
            ->assertJsonPath('data.image.source_language', 'th')
            ->assertJsonPath('data.image.translated_text', '«en» สวัสดี');

        $this->assertSame(['th'], $ocr->calls[0]['hints']);
    }

    public function test_image_validation_rejects_invalid_uploads_malware_and_unsupported_languages(): void
    {
        $this->useOcr();

        // Not an image at all
        $this->post('/api/v1/images/translate', [
            'image' => Fixtures::upload('photo.png', 'this is text, not a png'),
            'target_language' => 'en',
        ], ['Accept' => 'application/json'])
            ->assertStatus(422)->assertJsonPath('error.code', 'invalid_file');

        // Extension misleading: PNG bytes named .jpg
        $this->post('/api/v1/images/translate', [
            'image' => Fixtures::upload('photo.jpg', Fixtures::pngBytes()),
            'target_language' => 'en',
        ], ['Accept' => 'application/json'])
            ->assertStatus(422)->assertJsonPath('error.code', 'invalid_file');

        // Too small (1x1)
        $this->post('/api/v1/images/translate', [
            'image' => Fixtures::upload('tiny.png', Fixtures::pngBytes(1, 1)),
            'target_language' => 'en',
        ], ['Accept' => 'application/json'])
            ->assertStatus(422)->assertJsonPath('error.code', 'invalid_file');

        // Malware signature embedded in otherwise valid PNG
        $this->post('/api/v1/images/translate', [
            'image' => Fixtures::upload('infected.png', Fixtures::pngBytes().Fixtures::eicar()),
            'target_language' => 'en',
        ], ['Accept' => 'application/json'])
            ->assertStatus(422)->assertJsonPath('error.code', 'malware_detected');

        // Missing file / bad language
        $this->postJson('/api/v1/images/translate', ['target_language' => 'en'])
            ->assertStatus(422)->assertJsonStructure(['error' => ['details' => ['image']]]);

        $this->post('/api/v1/images/translate', [
            'image' => $this->uploadPng(),
            'target_language' => 'not-a-language',
        ], ['Accept' => 'application/json'])
            ->assertStatus(422)->assertJsonPath('error.code', 'unsupported_language');

        $this->post('/api/v1/images/translate', [
            'image' => $this->uploadPng(),
            'target_language' => 'en',
            'source_language' => 'en',
        ], ['Accept' => 'application/json'])
            ->assertStatus(422)->assertJsonStructure(['error' => ['details' => ['target_language']]]);

        $this->assertDatabaseCount('image_translations', 0);
        $this->assertDatabaseCount('usage_logs', 0);
    }

    public function test_image_translation_returns_503_when_ocr_or_translation_is_not_configured(): void
    {
        $this->useOcr(new FakeOcrProvider(configured: false));

        $this->post('/api/v1/images/translate', [
            'image' => $this->uploadPng(),
            'target_language' => 'en',
        ], ['Accept' => 'application/json'])
            ->assertStatus(503)->assertJsonPath('error.code', 'provider_not_configured');

        // OCR configured but no translation provider configured
        $this->useOcr();
        $this->useOpenAiTranslation(new FakeTranslationProvider(configured: false));

        $this->post('/api/v1/images/translate', [
            'image' => $this->uploadPng(),
            'target_language' => 'en',
        ], ['Accept' => 'application/json'])
            ->assertStatus(503)->assertJsonPath('error.code', 'provider_not_configured');

        $this->assertDatabaseCount('image_translations', 0);
    }

    public function test_no_text_detected_and_provider_failure_mark_record_failed_without_charging_quota(): void
    {
        $this->useOcr(new FakeOcrProvider(blocks: []));

        $this->post('/api/v1/images/translate', [
            'image' => $this->uploadPng(),
            'target_language' => 'en',
        ], ['Accept' => 'application/json'])
            ->assertStatus(422)->assertJsonPath('error.code', 'no_text_found');

        $record = ImageTranslation::firstOrFail();
        $this->assertSame('failed', $record->status);
        $this->assertStringContainsString('No readable text', $record->error_message);
        $this->assertDatabaseHas('image_translations', ['status' => 'failed']);
        $this->assertDatabaseMissing('usage_logs', ['feature' => 'image_translation', 'billable' => 1]);

        // Provider failure during translation surfaces as 502 and fails the record.
        $failing = new FakeTranslationProvider;
        $failing->throwOnBatch = new ProviderRequestException('openai', 'Translation upstream error.', 502);
        $this->useOpenAiTranslation($failing);
        $this->useOcr(new FakeOcrProvider);

        $this->post('/api/v1/images/translate', [
            'image' => $this->uploadPng(),
            'target_language' => 'en',
        ], ['Accept' => 'application/json'])
            ->assertStatus(502)->assertJsonPath('error.code', 'provider_error');

        $this->assertSame(2, ImageTranslation::where('status', 'failed')->count());
        $this->assertDatabaseMissing('usage_logs', ['feature' => 'image_translation', 'billable' => 1]);

        // Quota was never consumed for failed billable calls.
        $response = $this->post('/api/v1/images/translate', [
            'image' => $this->uploadPng(),
            'target_language' => 'en',
        ], ['Accept' => 'application/json']);
        // still fails (same fake) but quota used should stay 0
        $this->assertDatabaseMissing('usage_logs', ['feature' => 'image_translation', 'billable' => 1]);
    }

    public function test_image_quota_is_enforced_for_guests(): void
    {
        $this->useOcr();
        SystemSetting::setValue('quotas.guest.image_translation', 1, 'quotas', 'integer');

        $this->post('/api/v1/images/translate', [
            'image' => $this->uploadPng(), 'target_language' => 'en',
        ], ['Accept' => 'application/json'])->assertCreated();

        $this->post('/api/v1/images/translate', [
            'image' => $this->uploadPng(), 'target_language' => 'en',
        ], ['Accept' => 'application/json'])
            ->assertStatus(429)
            ->assertJsonPath('error.code', 'quota_exceeded')
            ->assertJsonPath('error.path', null)
            ->assertJsonPath('error.details.feature', 'image_translation');
    }

    public function test_authenticated_image_history_is_owner_scoped_and_deletion_removes_files(): void
    {
        $this->useOcr();
        $user = $this->makeUser();
        $other = $this->makeUser();

        $created = $this->withHeaders($this->bearer($user))->post('/api/v1/images/translate', [
            'image' => $this->uploadPng('receipt.png'), 'target_language' => 'en',
        ], ['Accept' => 'application/json'])->assertCreated();

        $record = ImageTranslation::firstOrFail();
        $this->assertSame($user->id, $record->user_id);
        $this->assertDatabaseHas('usage_logs', ['feature' => 'image_translation', 'user_id' => $user->id, 'billable' => 1]);

        $list = $this->withHeaders($this->bearer($user))->getJson('/api/v1/images')->assertOk();
        $this->assertCount(1, $list->json('data'));
        $this->assertSame('receipt.png', $list->json('data.0.original_name'));

        $this->withHeaders($this->bearer($user))->getJson('/api/v1/images/'.$record->id)
            ->assertOk()->assertJsonPath('data.id', $record->id);

        $this->withHeaders($this->bearer($other))->getJson('/api/v1/images/'.$record->id)->assertStatus(404);
        $this->withHeaders($this->bearer($other))->deleteJson('/api/v1/images/'.$record->id)->assertStatus(404);

        $this->withHeaders($this->bearer($user))->deleteJson('/api/v1/images/'.$record->id)->assertOk();
        $this->assertDatabaseMissing('image_translations', ['id' => $record->id]);
        Storage::disk('private')->assertMissing($record->original_path);
        Storage::disk('private')->assertMissing($record->translated_image_path);

        // Signed URLs issued before deletion no longer resolve.
        $this->get($created->json('data.image.original_url'))->assertStatus(404);
    }

    public function test_rtl_translation_output_is_rendered_with_rtl_direction(): void
    {
        $this->useOcr(new FakeOcrProvider(
            language: 'en',
            blocks: [['id' => 1, 'text' => 'Welcome', 'bbox' => ['x' => 0.2, 'y' => 0.2, 'width' => 0.5, 'height' => 0.2], 'confidence' => 0.99]],
        ));
        $this->useOpenAiTranslation(new FakeTranslationProvider(
            batchResponder: fn () => 'مرحبا بكم',
        ));

        $response = $this->post('/api/v1/images/translate', [
            'image' => Fixtures::upload('rtl.png', Fixtures::pngBytes(400, 200)),
            'target_language' => 'ar',
            'source_language' => 'en',
        ], ['Accept' => 'application/json'])->assertCreated();


        $svg = $this->get($response->json('data.image.translated_image_url'))->streamedContent();
        $this->assertStringContainsString('direction="rtl"', $svg);
        $this->assertStringContainsString('text-anchor="end"', $svg);
        $this->assertStringContainsString('مرحبا بكم', $svg);
    }
}
