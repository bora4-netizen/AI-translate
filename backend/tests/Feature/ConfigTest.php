<?php

namespace Tests\Feature;

use App\Models\SystemSetting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ConfigTest extends TestCase
{
    use RefreshDatabase;

    public function test_config_endpoint_returns_languages_features_quotas_and_limits(): void
    {
        $response = $this->getJson('/api/v1/config');

        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.app.name', 'LinguaAI')
            ->assertJsonPath('data.quota_plan', 'guest')
            ->assertJsonPath('data.features.text_translation', true)
            ->assertJsonPath('data.quotas.guest.text_translation', 10)
            ->assertJsonPath('data.quotas.user.text_translation', 150)
            ->assertJsonPath('data.limits.text_max_chars', 10000);

        $languages = collect($response->json('data.languages'));
        $this->assertGreaterThanOrEqual(60, $languages->count());
        $khmer = $languages->firstWhere('code', 'km');
        $this->assertSame('Khmer', $khmer['name']);
        $this->assertSame('ភាសាខ្មែរ', $khmer['native_name']);
        $this->assertTrue($khmer['is_popular']);
        $this->assertSame('rtl', $languages->firstWhere('code', 'ar')['direction']);
        $this->assertNotNull($languages->firstWhere('code', 'zh-TW'));
        $this->assertContains('formal', $response->json('data.modes'));
        $this->assertContains('alloy', $response->json('data.voices'));
    }

    public function test_config_reports_usage_for_authenticated_user(): void
    {
        $user = $this->makeUser();

        $response = $this->withHeaders($this->bearer($user))->getJson('/api/v1/config');

        $response->assertOk()
            ->assertJsonPath('data.quota_plan', 'user')
            ->assertJsonPath('data.usage.text_translation.used', 0)
            ->assertJsonPath('data.usage.text_translation.limit', 150);
    }

    public function test_languages_endpoint_returns_only_active_languages_in_order(): void
    {
        \App\Models\Language::where('code', 'zu')->update(['is_active' => false]);
        \Illuminate\Support\Facades\Cache::forget('languages.active');

        $response = $this->getJson('/api/v1/languages')->assertOk();
        $codes = collect($response->json('data'))->pluck('code');

        $this->assertTrue($codes->contains('km'));
        $this->assertFalse($codes->contains('zu'));
        $this->assertSame('en', $codes->first());
    }

    public function test_detect_endpoint_identifies_languages_by_script(): void
    {
        $cases = [
            'សួស្តី តើអ្នកសុខសប្បាយទេ? ខ្ញុំរីករាយណាស់ដែលបានជួបអ្នក។' => 'km',
            'Hello, how are you today? I am very happy to meet you.' => 'en',
            'สวัสดีครับ วันนี้อากาศดีมาก' => 'th',
            'Xin chào, hôm nay bạn có khỏe không?' => 'vi',
            'こんにちは、お元気ですか？今日はいい天気ですね。' => 'ja',
            '안녕하세요, 오늘 날씨가 정말 좋네요.' => 'ko',
            'Привет, как дела? Сегодня отличная погода.' => 'ru',
            'مرحبا، كيف حالك اليوم؟ الطقس جميل جدا.' => 'ar',
        ];

        foreach ($cases as $text => $expected) {
            $response = $this->postJson('/api/v1/detect', ['text' => $text]);
            $response->assertOk();
            $this->assertSame($expected, $response->json('data.language'), "Failed detecting: {$text}");
            $this->assertNotEmpty($response->json('data.name'));
        }
    }

    public function test_detect_distinguishes_simplified_and_traditional_chinese(): void
    {
        $simplified = $this->postJson('/api/v1/detect', ['text' => '我们今天学习中文，这个翻译工具很好用。'])->assertOk();
        $simplified->assertJsonPath('data.language', 'zh-CN');

        $traditional = $this->postJson('/api/v1/detect', ['text' => '我們今天學習中文，這個翻譯工具很好用。'])->assertOk();
        $traditional->assertJsonPath('data.language', 'zh-TW');
    }

    public function test_detect_validates_text(): void
    {
        $this->postJson('/api/v1/detect', ['text' => ''])->assertStatus(422)
            ->assertJsonPath('error.code', 'validation_error');
    }

    public function test_health_endpoint_reports_ok(): void
    {
        // The cache store in tests is the array driver, which works in-process.
        $this->getJson('/api/v1/health')
            ->assertOk()
            ->assertJsonPath('data.status', 'ok')
            ->assertJsonPath('data.checks.database', true)
            ->assertJsonPath('data.checks.cache', true);

        $this->assertTrue(SystemSetting::getValue('features.text_translation', true));
    }
}
