<?php

namespace Tests\Unit;

use App\Exceptions\FileValidationException;
use App\Services\Security\FileValidationService;
use App\Services\Security\MalwareScanService;
use App\Models\SystemSetting;
use App\Services\SettingsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Support\Fixtures;
use Tests\TestCase;
use ZipArchive;

class FileValidationServiceTest extends TestCase
{
    use RefreshDatabase;

    protected FileValidationService $validator;

    protected function setUp(): void
    {
        parent::setUp();
        $this->validator = new FileValidationService;
    }

    /** @return array{0: string, 1: string} */
    protected function docxBytes(): array
    {
        $tmp = Fixtures::tempPath('docx');
        file_put_contents($tmp, Fixtures::docx());
        $bytes = (string) file_get_contents($tmp);
        @unlink($tmp);

        return [$bytes, $tmp];
    }

    protected function addZipEntry(string $bytes, string $name, string $content = 'x'): string
    {
        $path = Fixtures::tempPath('zip');
        file_put_contents($path, $bytes);
        $zip = new ZipArchive;
        $this->assertTrue($zip->open($path));
        $zip->addFromString($name, $content);
        $zip->close();
        $out = (string) file_get_contents($path);
        @unlink($path);

        return $out;
    }

    public function test_valid_png_is_accepted_and_dimensions_returned(): void
    {
        $file = UploadedFile::fake()->createWithContent('photo.png', Fixtures::pngBytes(64, 40));

        $result = $this->validator->validateImage($file);

        $this->assertSame('image/png', $result['mime']);
        $this->assertSame('png', $result['extension']);
        $this->assertSame(64, $result['width']);
        $this->assertSame(40, $result['height']);
    }

    public function test_image_with_mismatched_extension_is_rejected(): void
    {
        $file = UploadedFile::fake()->createWithContent('photo.jpg', Fixtures::pngBytes());

        $this->expectException(FileValidationException::class);
        $this->expectExceptionMessage('extension does not match');
        $this->validator->validateImage($file);
    }

    public function test_unsupported_image_extension_is_rejected(): void
    {
        $file = UploadedFile::fake()->createWithContent('diagram.svg', '<svg></svg>');

        try {
            $this->validator->validateImage($file);
            $this->fail('Expected FileValidationException');
        } catch (FileValidationException $e) {
            $this->assertSame('invalid_file', $e->errorCode);
            $this->assertStringContainsString('Unsupported image format', $e->getMessage());
        }
    }

    public function test_non_image_content_with_png_extension_is_rejected(): void
    {
        $file = UploadedFile::fake()->createWithContent('fake.png', 'this is not an image at all');

        $this->expectException(FileValidationException::class);
        $this->validator->validateImage($file);
    }

    public function test_valid_wav_audio_is_accepted_and_corrupt_audio_is_rejected(): void
    {
        $wav = Fixtures::wavBytes(8000) . str_repeat("\x00", 200);
        $file = UploadedFile::fake()->createWithContent('voice.wav', $wav);

        $result = $this->validator->validateAudio($file);
        $this->assertSame('wav', $result['extension']);

        $bad = UploadedFile::fake()->createWithContent('voice.wav', str_repeat('not-a-wav-file', 20));
        $this->expectException(FileValidationException::class);
        $this->validator->validateAudio($bad);
    }

    public function test_valid_txt_document_is_accepted_and_binary_or_empty_txt_rejected(): void
    {
        $ok = UploadedFile::fake()->createWithContent('notes.txt', "Hello world\nThis is a plain text document.");
        $result = $this->validator->validateDocument($ok);
        $this->assertSame('txt', $result['extension']);

        foreach (["binary\x00\x01\x02content", "   \n  "] as $i => $content) {
            try {
                $this->validator->validateDocument(UploadedFile::fake()->createWithContent("bad{$i}.txt", $content));
                $this->fail('Expected rejection for case '.$i);
            } catch (FileValidationException $e) {
                $this->assertSame('invalid_file', $e->errorCode);
            }
        }
    }

    public function test_valid_docx_is_accepted(): void
    {
        [$bytes] = $this->docxBytes();
        $file = UploadedFile::fake()->createWithContent('report.docx', $bytes);

        $result = $this->validator->validateDocument($file);

        $this->assertSame('docx', $result['extension']);
    }

    public function test_office_document_with_macro_is_rejected(): void
    {
        [$bytes] = $this->docxBytes();
        $evil = $this->addZipEntry($bytes, 'word/vbaProject.bin', 'macro');

        $file = UploadedFile::fake()->createWithContent('macro.docm.docx', $evil);

        try {
            $this->validator->validateDocument($file);
            $this->fail('Expected macro rejection');
        } catch (FileValidationException $e) {
            $this->assertStringContainsString('macros', $e->getMessage());
        }
    }

    public function test_office_document_with_zip_slip_path_is_rejected(): void
    {
        [$bytes] = $this->docxBytes();
        $evil = $this->addZipEntry($bytes, '../../evil.php', '<?php echo 1;');

        $file = UploadedFile::fake()->createWithContent('slip.docx', $evil);

        try {
            $this->validator->validateDocument($file);
            $this->fail('Expected zip-slip rejection');
        } catch (FileValidationException $e) {
            $this->assertStringContainsString('unsafe file paths', $e->getMessage());
        }
    }

    public function test_office_document_missing_required_part_is_rejected(): void
    {
        $path = Fixtures::tempPath('docx');
        $zip = new ZipArchive;
        $zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE);
        $zip->addFromString('hello.txt', 'not a real docx');
        $zip->close();
        $bytes = (string) file_get_contents($path);
        @unlink($path);

        $file = UploadedFile::fake()->createWithContent('missing.docx', $bytes);

        try {
            $this->validator->validateDocument($file);
            $this->fail('Expected invalid docx rejection');
        } catch (FileValidationException $e) {
            $this->assertStringContainsString('not a valid DOCX', $e->getMessage());
        }
    }

    public function test_pdf_with_javascript_is_rejected(): void
    {
        $pdf = "%PDF-1.4\n1 0 obj\n<< /OpenAction << /S /JavaScript /JS (alert('xss')) >> >>\nendobj\n%%EOF";
        $file = UploadedFile::fake()->createWithContent('evil.pdf', $pdf);

        try {
            $this->validator->validateDocument($file);
            $this->fail('Expected active content rejection');
        } catch (FileValidationException $e) {
            $this->assertStringContainsString('JavaScript', $e->getMessage());
        }
    }

    public function test_legitimate_pdf_is_accepted(): void
    {
        $file = UploadedFile::fake()->createWithContent('report.pdf', Fixtures::pdf());
        $result = $this->validator->validateDocument($file);

        $this->assertSame('pdf', $result['extension']);
        $this->assertSame('application/pdf', $result['mime']);
    }

    public function test_builtin_malware_scanner_detects_eicar_and_passes_clean_files(): void
    {
        $service = new MalwareScanService(new SettingsService);

        $clean = Fixtures::tempPath('txt');
        file_put_contents($clean, 'just a normal document');
        $result = $service->scanOrFail($clean);
        $this->assertTrue($result->clean);
        $this->assertSame('builtin', $result->scanner);
        @unlink($clean);

        $infected = Fixtures::tempPath('txt');
        file_put_contents($infected, "prefix\n".Fixtures::eicar()."\nsuffix");
        try {
            $service->scanOrFail($infected);
            $this->fail('EICAR should be rejected');
        } catch (\App\Exceptions\ApiException $e) {
            $this->assertSame('malware_detected', $e->errorCode);
            $this->assertSame(422, $e->status);
            $this->assertArrayHasKey('threat', $e->details);
        } finally {
            @unlink($infected);
        }
    }

    public function test_clamav_mode_fails_closed_when_scanner_unreachable(): void
    {
        SystemSetting::setValue('security.malware_scanner', 'clamav', 'security', 'string');
        SystemSetting::setValue('security.clamav_host', '127.0.0.1', 'security', 'string');
        SystemSetting::setValue('security.clamav_port', 1, 'security', 'integer');

        $service = new MalwareScanService(new SettingsService);
        $file = Fixtures::tempPath('txt');
        file_put_contents($file, 'clean content');

        try {
            $service->scanOrFail($file);
            $this->fail('Unreachable ClamAV should fail closed');
        } catch (\App\Exceptions\ApiException $e) {
            $this->assertSame('scan_unavailable', $e->errorCode);
            $this->assertSame(503, $e->status);
        }

        // Fail-open falls back to the built-in signature scanner.
        SystemSetting::setValue('security.malware_scan_fail_open', true, 'security', 'boolean');
        $result = $service->scanOrFail($file);
        $this->assertTrue($result->clean);
        $this->assertSame('builtin', $result->scanner);
        @unlink($file);
    }
}
