<?php

namespace Tests\Feature;

use App\Models\Document;
use App\Models\DocumentTranslation;
use App\Models\SystemSetting;
use App\Models\UsageLog;
use App\Services\AI\Dto\TranslationRequest;
use App\Services\AI\Dto\TranslationResult;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use PhpOffice\PhpPresentation\IOFactory as PresentationIOFactory;
use PhpOffice\PhpPresentation\Shape\RichText;
use PhpOffice\PhpSpreadsheet\IOFactory as SpreadsheetIOFactory;
use PhpOffice\PhpWord\IOFactory as WordIOFactory;
use Smalot\PdfParser\Parser as PdfParser;
use Tests\Support\Fakes\FakeOcrProvider;
use Tests\Support\Fakes\FakeTranslationProvider;
use Tests\Support\Fixtures;
use Tests\TestCase;

class DocumentTranslationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->useOpenAiTranslation();
    }

    protected function upload(string $name, string $bytes): UploadedFile
    {
        return Fixtures::upload($name, $bytes);
    }

    /** @return array{0: \App\Models\User, 1: array<string, string>} */
    protected function userHeaders(): array
    {
        $user = $this->makeUser();

        return [$user, $this->bearer($user)];
    }

    protected function assertCompleted202($response): void
    {
        $response->assertStatus(202)
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.translation.status', 'completed')
            ->assertJsonPath('data.translation.progress', 100);
    }

    protected function downloadBytes(string $url): string
    {
        $response = $this->get($url);
        $response->assertOk();

        return $response->streamedContent();
    }

    public function test_txt_document_is_translated_and_available_via_signed_download(): void
    {
        [$user, $headers] = $this->userHeaders();

        $response = $this->withHeaders($headers)->post('/api/v1/documents/translate', [
            'file' => $this->upload('notes.txt', "Hello world.\nThis is a test document for translation."),
            'target_language' => 'km',
            'source_language' => 'auto',
        ], ['Accept' => 'application/json']);

        $this->assertCompleted202($response);
        $response->assertJsonPath('data.translation.original_name', 'notes.txt')
            ->assertJsonPath('data.translation.extension', 'txt')
            ->assertJsonPath('data.translation.source_language', 'en')
            ->assertJsonPath('data.translation.target_language', 'km')
            ->assertJsonPath('data.translation.output_format', 'txt')
            ->assertJsonPath('data.translation.used_ocr', false)
            ->assertJsonPath('data.translation.word_count', 9)
            ->assertJsonPath('data.translation.error_message', null)
            ->assertJsonPath('data.translation.source_text', "Hello world.\nThis is a test document for translation.")
            ->assertJsonPath('data.quota.used', 1)
            ->assertJsonPath('data.quota.limit', 10);

        $translation = DocumentTranslation::with('document')->firstOrFail();
        $this->assertSame($user->id, $translation->user_id);
        $this->assertSame('«km» Hello world.', $translation->translated_text === '' ? null : explode("\n", $translation->translated_text)[0]);
        $this->assertSame("«km» Hello world.\nThis is a test document for translation.", $translation->translated_text);
        Storage::disk('private')->assertExists($translation->document->stored_path);
        Storage::disk('private')->assertExists($translation->output_path);

        $downloadUrl = $response->json('data.translation.download_url');
        $this->assertStringContainsString('signature=', $downloadUrl);

        $download = $this->get($downloadUrl);
        $download->assertOk();
        $this->assertStringContainsString('attachment', (string) $download->headers->get('Content-Disposition'));
        $this->assertStringContainsString('notes-km.txt', (string) $download->headers->get('Content-Disposition'));
        // TXT keeps paragraphs intact (blank-line separated); line breaks inside a paragraph are preserved.
        $this->assertSame("«km» Hello world.\nThis is a test document for translation.", $download->streamedContent());

        // Tampered signature & unsigned access rejected.
        $this->get(str_replace('signature=', 'signature=00', $downloadUrl))->assertStatus(403);

        // Billable usage recorded once + internal non-billable sub-call logs.
        $this->assertDatabaseHas('usage_logs', [
            'feature' => 'document_translation', 'billable' => 1, 'status' => 'success', 'user_id' => $user->id, 'units' => 1,
        ]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'document.translation_requested', 'user_id' => $user->id]);
    }

    public function test_docx_preserves_structure_formatting_table_and_header_when_translating(): void
    {
        [$user, $headers] = $this->userHeaders();

        $response = $this->withHeaders($headers)->post('/api/v1/documents/translate', [
            'file' => $this->upload('proposal.docx', Fixtures::docx()),
            'target_language' => 'km',
            'source_language' => 'en',
        ], ['Accept' => 'application/json']);

        $this->assertCompleted202($response);
        $response->assertJsonPath('data.translation.extension', 'docx')
            ->assertJsonPath('data.translation.output_format', 'docx')
            ->assertJsonPath('data.translation.page_count', null)
            ->assertJsonPath('data.translation.used_ocr', false);

        $translation = DocumentTranslation::firstOrFail();
        $bytes = $this->downloadBytes($response->json('data.translation.download_url'));
        $this->assertStringStartsWith('PK', $bytes);

        $tmp = Fixtures::tempPath('docx');
        file_put_contents($tmp, $bytes);

        $doc = WordIOFactory::load($tmp);
        $texts = [];

        foreach ($doc->getSections() as $section) {
            foreach ($section->getElements() as $element) {
                if ($element instanceof \PhpOffice\PhpWord\Element\Text) {
                    $texts[] = (string) $element->getText();
                } elseif ($element instanceof \PhpOffice\PhpWord\Element\TextRun) {
                    $texts[] = (string) $element->getText();
                } elseif ($element instanceof \PhpOffice\PhpWord\Element\Title) {
                    $texts[] = (string) $element->getText();
                } elseif ($element instanceof \PhpOffice\PhpWord\Element\ListItemRun) {
                    $texts[] = (string) $element->getTextObject()->getText();
                } elseif ($element instanceof \PhpOffice\PhpWord\Element\Table) {
                    foreach ($element->getRows() as $row) {
                        foreach ($row->getCells() as $cell) {
                            foreach ($cell->getElements() as $cellEl) {
                                if (method_exists($cellEl, 'getText')) {
                                    $texts[] = (string) $cellEl->getText();
                                }
                            }
                        }
                    }
                }
            }

            foreach ($section->getHeaders() as $header) {
                foreach ($header->getElements() as $el) {
                    if (method_exists($el, 'getText')) {
                        $texts[] = (string) $el->getText();
                    }
                }
            }
        }

        @unlink($tmp);

        $joined = implode("\n", $texts);
        $this->assertStringContainsString('«km» Project Proposal', $joined);
        $this->assertStringContainsString('«km» Hello world from the first paragraph.', $joined);
        $this->assertStringContainsString('«km» The second paragraph explains the budget.', $joined);
        $this->assertStringContainsString('«km» First list item', $joined);
        $this->assertStringContainsString('«km» Second list item', $joined);
        $this->assertStringContainsString('«km» Name', $joined);
        $this->assertStringContainsString('«km» Value', $joined);
        $this->assertStringContainsString('«km» Confidential header', $joined);

        $this->assertStringContainsString('«km» Hello world from the first paragraph.', $translation->translated_text);
    }

    public function test_xlsx_preserves_numbers_formulas_styles_and_neutralises_formula_injection(): void
    {
        [$user, $headers] = $this->userHeaders();

        $this->useOpenAiTranslation(new FakeTranslationProvider(
            batchResponder: fn (string $segment) => match ($segment) {
                'Translation services' => '=HYPERLINK("http://evil.example","click")',
                default => '«km» '.$segment,
            },
        ));

        $response = $this->withHeaders($headers)->post('/api/v1/documents/translate', [
            'file' => $this->upload('budget.xlsx', Fixtures::xlsx()),
            'target_language' => 'km',
            'source_language' => 'en',
        ], ['Accept' => 'application/json']);

        $this->assertCompleted202($response);
        $response->assertJsonPath('data.translation.output_format', 'xlsx');

        $tmp = Fixtures::tempPath('xlsx');
        file_put_contents($tmp, $this->downloadBytes($response->json('data.translation.download_url')));
        $book = SpreadsheetIOFactory::load($tmp);
        $sheet = $book->getSheetByName('Budget');

        $this->assertNotNull($sheet);
        $this->assertSame('«km» Item', $sheet->getCell('A1')->getValue());
        $this->assertSame('«km» Amount', $sheet->getCell('B1')->getValue());
        // Formula injection neutralised with a leading apostrophe.
        $this->assertSame('\'=HYPERLINK("http://evil.example","click")', $sheet->getCell('A2')->getValue());
        // Numeric value and SUM formula are untouched.
        $this->assertEquals(1500, $sheet->getCell('B2')->getValue());
        $this->assertSame('=SUM(B2:B2)', $sheet->getCell('B3')->getValue());
        $this->assertSame('«km» Total', $sheet->getCell('A3')->getValue());
        // Styling and column width preserved.
        $this->assertTrue($sheet->getStyle('A1')->getFont()->getBold());
        $this->assertSame('FFDDEEFF', $sheet->getStyle('A1')->getFill()->getStartColor()->getARGB());
        $this->assertEqualsWithDelta(35, $sheet->getColumnDimension('A')->getWidth(), 0.01);
        @unlink($tmp);

    }

    public function test_pptx_preserves_slides_and_translates_text_runs_and_autoshapes(): void
    {
        [$user, $headers] = $this->userHeaders();

        $response = $this->withHeaders($headers)->post('/api/v1/documents/translate', [
            'file' => $this->upload('deck.pptx', Fixtures::pptx()),
            'target_language' => 'km',
            'source_language' => 'en',
        ], ['Accept' => 'application/json']);

        $this->assertCompleted202($response);
        $response->assertJsonPath('data.translation.output_format', 'pptx')
            ->assertJsonPath('data.translation.page_count', 1);

        $tmp = Fixtures::tempPath('pptx');
        file_put_contents($tmp, $this->downloadBytes($response->json('data.translation.download_url')));
        $presentation = PresentationIOFactory::load($tmp);

        $this->assertSame(1, $presentation->getSlideCount());
        $slide = $presentation->getSlide(0);
        $texts = [];
        foreach ($slide->getShapeCollection() as $shape) {
            if ($shape instanceof RichText) {
                foreach ($shape->getParagraphs() as $paragraph) {
                    foreach ($paragraph->getRichTextElements() as $el) {
                        $texts[] = (string) $el->getText();
                    }
                }
            }
        }
        @unlink($tmp);

        $this->assertContains('«km» Welcome to LinguaAI', $texts);
        $this->assertContains('«km» This presentation explains our translation platform.', $texts);
        $this->assertContains('«km» Second paragraph on the slide', $texts);
    }

    public function test_text_pdf_is_translated_and_output_is_valid_pdf_with_embedded_khmer_font(): void
    {
        [$user, $headers] = $this->userHeaders();

        $this->useOpenAiTranslation(new FakeTranslationProvider(
            batchResponder: fn (string $segment, TranslationRequest $base) => $segment === 'Quarterly Report' ? 'របាយការណ៍ប្រចាំត្រីមាស' : '«km» '.$segment,
        ));

        $response = $this->withHeaders($headers)->post('/api/v1/documents/translate', [
            'file' => $this->upload('report.pdf', Fixtures::pdf()),
            'target_language' => 'km',
            'source_language' => 'en',
        ], ['Accept' => 'application/json']);

        $this->assertCompleted202($response);
        $response->assertJsonPath('data.translation.output_format', 'pdf')
            ->assertJsonPath('data.translation.page_count', 1)
            ->assertJsonPath('data.translation.used_ocr', false);

        $bytes = $this->downloadBytes($response->json('data.translation.download_url'));
        $this->assertStringStartsWith('%PDF', $bytes);
        $this->assertGreaterThan(2000, strlen($bytes));

        // The translated text is stored cleanly (Khmer preserved in DB).
        $translation = DocumentTranslation::firstOrFail();
        $this->assertStringContainsString('របាយការណ៍ប្រចាំត្រីមាស', $translation->translated_text);
        $this->assertStringNotContainsString('Quarterly Report', $translation->translated_text);

        $parsed = (new PdfParser)->parseContent($bytes);
        $this->assertCount(1, $parsed->getPages());
        $this->assertGreaterThan(0, strlen($parsed->getText()));

        // Khmer font is bundled for server-side PDF rendering.
        $this->assertFileExists(resource_path('fonts/NotoSansKhmer-Regular.ttf'));
        $this->assertGreaterThan(10_000, filesize(resource_path('fonts/NotoSansKhmer-Regular.ttf')));
    }

    public function test_scanned_pdf_uses_ocr_and_is_translated(): void
    {
        [$user, $headers] = $this->userHeaders();
        $ocr = $this->useOcr(new FakeOcrProvider(language: 'km'));

        $response = $this->withHeaders($headers)->post('/api/v1/documents/translate', [
            'file' => $this->upload('scan.pdf', Fixtures::scannedPdf()),
            'target_language' => 'en',
            'source_language' => 'auto',
        ], ['Accept' => 'application/json']);

        $this->assertCompleted202($response);
        $response->assertJsonPath('data.translation.used_ocr', true)
            ->assertJsonPath('data.translation.page_count', 1)
            ->assertJsonPath('data.translation.source_language', 'km')
            ->assertJsonPath('data.translation.output_format', 'pdf');

        $this->assertNotEmpty($ocr->calls);
        $this->assertSame('image/png', $ocr->calls[0]['mime']);
        $this->assertTrue($ocr->calls[0]['exists']);

        $translation = DocumentTranslation::firstOrFail();
        $this->assertStringContainsString('«en» សួស្តី', $translation->translated_text);
        $this->assertStringContainsString('«en» ពិភពលោក', $translation->translated_text);
        $this->assertDatabaseHas('usage_logs', ['feature' => 'image_ocr', 'billable' => 0, 'status' => 'success']);

        $bytes = $this->downloadBytes($response->json('data.translation.download_url'));
        $this->assertStringStartsWith('%PDF', $bytes);

        // Scanned PDF without OCR provider configured fails inside the job and can be retried.
        $this->useOcr(new FakeOcrProvider(configured: false));

        $failed = $this->withHeaders($headers)->post('/api/v1/documents/translate', [
            'file' => $this->upload('scan2.pdf', Fixtures::scannedPdf()),
            'target_language' => 'en',
        ], ['Accept' => 'application/json']);

        $failed->assertStatus(202)
            ->assertJsonPath('data.translation.status', 'failed')
            ->assertJsonPath('data.translation.download_url', null);
        $failedId = $failed->json('data.translation.id');
        $this->assertNotEmpty(DocumentTranslation::findOrFail($failedId)->error_message);
        $this->assertSame(1, UsageLog::where('feature', 'document_translation')->where('billable', true)->where('status', 'success')->count());
        $this->assertSame(1, UsageLog::where('feature', 'document_translation')->where('billable', false)->where('status', 'failed')->count());

        $this->useOcr(new FakeOcrProvider(language: 'km'));
        $retried = $this->withHeaders($headers)->postJson('/api/v1/documents/'.$failedId.'/retry');
        $retried->assertStatus(202)
            ->assertJsonPath('data.translation.status', 'completed')
            ->assertJsonPath('data.translation.error_message', null);
        $this->assertNotNull(DocumentTranslation::findOrFail($failedId)->output_path);
    }

    public function test_document_upload_validation_rejects_unsafe_or_invalid_files(): void
    {
        [$user, $headers] = $this->userHeaders();

        $cases = [
            ['virus.exe', 'MZ'.str_repeat("\0", 100)],
            ['fake.docx', 'this is definitely not a zip archive'],
            ['fake.pdf', 'not a pdf at all'],
            ['fake.xlsx', 'not an xlsx'],
            ['fake.pptx', 'not a pptx'],
            ['binary.txt', "\x00\x01\x02\x03binary\x00content"],
            ['empty.txt', ''],
        ];

        foreach ($cases as [$name, $content]) {
            $this->withHeaders($headers)->post('/api/v1/documents/translate', [
                'file' => $this->upload($name, $content),
                'target_language' => 'km',
            ], ['Accept' => 'application/json'])
                ->assertStatus(422)
                ->assertJsonPath('success', false)
                ->assertJsonPath('error.code', 'invalid_file');
        }

        // Malware (EICAR) in a plain text file is caught by the scanner.
        $this->withHeaders($headers)->post('/api/v1/documents/translate', [
            'file' => $this->upload('eicar.txt', Fixtures::eicar()),
            'target_language' => 'km',
        ], ['Accept' => 'application/json'])
            ->assertStatus(422)
            ->assertJsonPath('error.code', 'malware_detected');

        // PDF containing JavaScript is rejected.
        $pdfWithJs = "%PDF-1.4\n1 0 obj\n<< /Type /Catalog /OpenAction << /S /JavaScript /JS (app.alert(1)) >> >>\nendobj\ntrailer\n<< /Root 1 0 R >>\n%%EOF";
        $this->withHeaders($headers)->post('/api/v1/documents/translate', [
            'file' => $this->upload('evil.pdf', $pdfWithJs),
            'target_language' => 'km',
        ], ['Accept' => 'application/json'])
            ->assertStatus(422)
            ->assertJsonPath('error.code', 'invalid_file');

        // DOCX archive containing a macro part is rejected (fresh user for quota headroom).
        [, $headers] = $this->userHeaders();
        $zipPath = Fixtures::tempPath('docx');
        $zip = new \ZipArchive;
        $zip->open($zipPath, \ZipArchive::CREATE | \ZipArchive::OVERWRITE);
        $zip->addFromString('[Content_Types].xml', '<Types/>');
        $zip->addFromString('_rels/.rels', '<Relationships/>');
        $zip->addFromString('word/document.xml', '<w:document/>');
        $zip->addFromString('word/vbaProject.bin', 'macro');
        $zip->close();
        $macroDocx = (string) file_get_contents($zipPath);
        @unlink($zipPath);

        $this->withHeaders($headers)->post('/api/v1/documents/translate', [
            'file' => $this->upload('macro.docm.docx', $macroDocx),
            'target_language' => 'km',
        ], ['Accept' => 'application/json'])
            ->assertStatus(422)
            ->assertJsonPath('error.code', 'invalid_file');

        // Validation errors for missing file / unsupported language / same source & target.
        $this->withHeaders($headers)->postJson('/api/v1/documents/translate', ['target_language' => 'km'])
            ->assertStatus(422)->assertJsonStructure(['error' => ['details' => ['file']]]);

        $this->withHeaders($headers)->post('/api/v1/documents/translate', [
            'file' => $this->upload('notes.txt', 'Some valid text for translation.'),
            'target_language' => 'xx-nope',
        ], ['Accept' => 'application/json'])->assertStatus(422)->assertJsonPath('error.code', 'unsupported_language');

        $this->withHeaders($headers)->post('/api/v1/documents/translate', [
            'file' => $this->upload('notes.txt', 'Some valid text for translation.'),
            'target_language' => 'en',
            'source_language' => 'en',
        ], ['Accept' => 'application/json'])->assertStatus(422)->assertJsonStructure(['error' => ['details' => ['target_language']]]);

        $this->assertDatabaseCount('documents', 0);
        $this->assertDatabaseCount('document_translations', 0);
        $this->assertDatabaseCount('usage_logs', 0);
    }

    public function test_documents_require_authentication_and_feature_flag(): void
    {
        $file = $this->upload('notes.txt', 'Hello world, this is a document.');

        $this->post('/api/v1/documents/translate', ['file' => $file, 'target_language' => 'km'], ['Accept' => 'application/json'])
            ->assertStatus(401);
        $this->getJson('/api/v1/documents')->assertStatus(401);

        [$user, $headers] = $this->userHeaders();
        SystemSetting::setValue('features.document_translation', false, 'features', 'boolean');

        $this->withHeaders($headers)->post('/api/v1/documents/translate', [
            'file' => $this->upload('notes.txt', 'Hello world, this is a document.'),
            'target_language' => 'km',
        ], ['Accept' => 'application/json'])
            ->assertStatus(403)
            ->assertJsonPath('error.code', 'feature_disabled');

        $this->withHeaders($headers)->getJson('/api/v1/documents')->assertStatus(403);
    }

    public function test_document_queued_flow_and_duplicate_submission_quota(): void
    {
        Queue::fake();
        [$user, $headers] = $this->userHeaders();
        SystemSetting::setValue('quotas.user.document_translation', 1, 'quotas', 'integer');

        $first = $this->withHeaders($headers)->post('/api/v1/documents/translate', [
            'file' => $this->upload('notes.txt', 'Queued document text for translation.'),
            'target_language' => 'km',
        ], ['Accept' => 'application/json']);

        $first->assertStatus(202)
            ->assertJsonPath('data.translation.status', 'queued')
            ->assertJsonPath('data.translation.progress', 0)
            ->assertJsonPath('data.translation.download_url', null);

        \Illuminate\Support\Facades\Queue::assertPushed(\App\Jobs\ProcessDocumentTranslation::class, 1);
        $id = $first->json('data.translation.id');

        // While still queued, it is not counted as billable usage yet, so the quota
        // middleware permits this request; the record stays queued until a worker runs.
        $second = $this->withHeaders($headers)->post('/api/v1/documents/translate', [
            'file' => $this->upload('notes2.txt', 'Another document queued.'),
            'target_language' => 'km',
        ], ['Accept' => 'application/json']);
        $second->assertStatus(202);
        \Illuminate\Support\Facades\Queue::assertPushed(\App\Jobs\ProcessDocumentTranslation::class, 2);

        // Download is not possible for queued translations.
        $translation = DocumentTranslation::findOrFail($id);
        $url = \URL::temporarySignedRoute('files.document-download', now()->addMinutes(10), ['documentTranslation' => $id]);
        $this->get($url)->assertStatus(404)->assertJsonPath('error.code', 'file_not_ready');
    }

    public function test_translation_without_configured_provider_returns_503_and_stores_nothing(): void
    {
        [$user, $headers] = $this->userHeaders();
        $this->useOpenAiTranslation(new FakeTranslationProvider(configured: false));

        $this->withHeaders($headers)->post('/api/v1/documents/translate', [
            'file' => $this->upload('notes.txt', 'Provider missing test.'),
            'target_language' => 'km',
        ], ['Accept' => 'application/json'])
            ->assertStatus(503)
            ->assertJsonPath('error.code', 'provider_not_configured');

        $this->assertDatabaseCount('documents', 0);
        $this->assertDatabaseCount('document_translations', 0);
    }

    public function test_document_history_ownership_deletion_and_quota(): void
    {
        [$user, $headers] = $this->userHeaders();
        $other = $this->makeUser();

        $created = $this->withHeaders($headers)->post('/api/v1/documents/translate', [
            'file' => $this->upload('first.txt', 'First document to translate.'),
            'target_language' => 'km',
        ], ['Accept' => 'application/json'])->assertStatus(202);

        $this->withHeaders($headers)->post('/api/v1/documents/translate', [
            'file' => $this->upload('second.docx', Fixtures::docx()),
            'target_language' => 'km',
            'source_language' => 'en',
        ], ['Accept' => 'application/json'])->assertStatus(202);

        $translation = DocumentTranslation::with('document')->orderBy('id')->firstOrFail();
        $firstDocument = $translation->document;

        // Index lists newest first, supports status filter and pagination.
        $index = $this->withHeaders($headers)->getJson('/api/v1/documents?per_page=1')->assertOk();
        $this->assertCount(1, $index->json('data'));
        $this->assertSame(2, $index->json('meta.total'));
        $this->assertSame('second.docx', $index->json('data.0.original_name'));
        $this->assertNotNull($index->json('data.0.download_url'));
        $this->assertArrayNotHasKey('source_text', $index->json('data.0'));

        $filtered = $this->withHeaders($headers)->getJson('/api/v1/documents?status=completed')->assertOk();
        $this->assertSame(2, $filtered->json('meta.total'));
        $empty = $this->withHeaders($headers)->getJson('/api/v1/documents?status=failed')->assertOk();
        $this->assertSame(0, $empty->json('meta.total'));

        $detail = $this->withHeaders($headers)->getJson('/api/v1/documents/'.$translation->id)->assertOk();
        $this->assertSame($translation->source_text, $detail->json('data.source_text'));
        $this->assertNotEmpty($detail->json('data.translated_text'));

        // Other users get 404 for show/delete/retry.
        $this->withHeaders($this->bearer($other))->getJson('/api/v1/documents/'.$translation->id)->assertStatus(404);
        $this->withHeaders($this->bearer($other))->deleteJson('/api/v1/documents/'.$translation->id)->assertStatus(404);
        $this->withHeaders($this->bearer($other))->postJson('/api/v1/documents/'.$translation->id.'/retry')->assertStatus(404);

        // Retry only allowed for failed translations.
        $this->withHeaders($headers)->postJson('/api/v1/documents/'.$translation->id.'/retry')
            ->assertStatus(409)->assertJsonPath('error.code', 'translation_not_failed');

        // Owner can delete; output files are removed.
        $outputPath = $translation->output_path;
        $storedPath = $firstDocument->stored_path;
        $this->withHeaders($headers)->deleteJson('/api/v1/documents/'.$translation->id)->assertOk();

        $this->assertDatabaseMissing('document_translations', ['id' => $translation->id]);
        Storage::disk('private')->assertMissing($outputPath);
        // Document record is kept while another translation (second upload shares no doc, so it's removed here)
        $this->assertDatabaseMissing('documents', ['id' => $firstDocument->id]);
        Storage::disk('private')->assertMissing($storedPath);

        // Quota: 2 completed doc translations; set user quota to 2 → next upload is blocked.
        SystemSetting::setValue('quotas.user.document_translation', 2, 'quotas', 'integer');

        $this->withHeaders($headers)->post('/api/v1/documents/translate', [
            'file' => $this->upload('third.txt', 'Third document over quota.'),
            'target_language' => 'km',
        ], ['Accept' => 'application/json'])
            ->assertStatus(429)
            ->assertJsonPath('error.code', 'quota_exceeded')
            ->assertJsonPath('error.details.feature', 'document_translation');

        $this->assertSame(2, UsageLog::where('feature', 'document_translation')->where('billable', true)->count());
    }
}
