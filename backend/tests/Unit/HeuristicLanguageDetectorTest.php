<?php

namespace Tests\Unit;

use App\Services\AI\HeuristicLanguageDetector;
use PHPUnit\Framework\TestCase;

class HeuristicLanguageDetectorTest extends TestCase
{
    protected HeuristicLanguageDetector $detector;

    protected function setUp(): void
    {
        parent::setUp();
        $this->detector = new HeuristicLanguageDetector;
    }

    public function test_empty_or_whitespace_text_falls_back_to_english_with_zero_confidence(): void
    {
        $result = $this->detector->detect('   ');

        $this->assertSame('en', $result->language);
        $this->assertSame(0.0, $result->confidence);
        $this->assertSame('fallback', $result->method);
    }

    public function test_khmer_script_is_detected(): void
    {
        $result = $this->detector->detect('សួស្តី តើអ្នកសុខសប្បាយទេ?');

        $this->assertSame('km', $result->language);
        $this->assertGreaterThan(0.9, $result->confidence);
        $this->assertSame('script', $result->method);
    }

    public function test_khmer_is_not_confused_with_thai_or_lao(): void
    {
        $this->assertSame('th', $this->detector->detect('สวัสดีครับ วันนี้อากาศดีมาก')->language);
        $this->assertSame('lo', $this->detector->detect('ສະບາຍດີ ມື້ນີ້ອາກາດດີຫຼາຍ')->language);
        $this->assertSame('my', $this->detector->detect('မင်္ဂလာပါ ဒီနေ့ ရာသီဥတုကောင်းတယ်')->language);
    }

    public function test_chinese_simplified_and_traditional_are_distinguished(): void
    {
        $simplified = $this->detector->detect('今天天气很好，我们一起去公园散步吧。');
        $this->assertSame('zh-CN', $simplified->language);
        $this->assertSame('script', $simplified->method);

        $traditional = $this->detector->detect('今天天氣很好，我們一起去公園散步吧。');
        $this->assertSame('zh-TW', $traditional->language);
    }

    public function test_japanese_with_kana_beats_han_detection(): void
    {
        $result = $this->detector->detect('こんにちは、今日はいい天気ですね。');

        $this->assertSame('ja', $result->language);
        $this->assertSame('script', $result->method);
    }

    public function test_arabic_persian_and_urdu_are_distinguished(): void
    {
        $this->assertSame('ar', $this->detector->detect('مرحبا، كيف حالك اليوم؟ الطقس جميل جدا.')->language);
        $this->assertSame('fa', $this->detector->detect('سلام، حال شما چطور است؟ امروز هوا خیلی خوب است.')->language);
        $this->assertSame('ur', $this->detector->detect('سلام، آپ کیسے ہیں؟ آج موسم بہت اچھا ہے۔')->language);
    }

    public function test_cyrillic_russian_and_ukrainian_are_distinguished(): void
    {
        $this->assertSame('ru', $this->detector->detect('Привет, как дела? Сегодня отличная погода.')->language);
        $this->assertSame('uk', $this->detector->detect('Привіт, як справи? Сьогодні чудова погода.')->language);
    }

    public function test_vietnamese_diacritics_are_detected(): void
    {
        $result = $this->detector->detect('Xin chào, hôm nay bạn có khỏe không?');

        $this->assertSame('vi', $result->language);
        $this->assertSame('script', $result->method);
    }

    public function test_latin_languages_use_stopword_scoring(): void
    {
        $cases = [
            'en' => 'Hello, how are you today? I am very happy to meet you.',
            'fr' => "Bonjour, comment allez-vous aujourd'hui ? Je suis très content de vous voir.",
            'es' => 'Hola, ¿cómo estás hoy? Estoy muy contento de verte, gracias por favor.',
            'de' => 'Hallo, wie geht es dir heute? Ich bin sehr froh, dich zu sehen, danke bitte.',
            'pt' => 'Olá, como você está hoje? Eu estou muito bem, obrigado, por favor.',
            'it' => 'Ciao, come stai oggi? Sono molto contento di vederti, grazie per favore.',
            'id' => 'Selamat pagi, apa kabar hari ini? Saya sangat senang bisa bertemu dengan anda.',
        ];

        foreach ($cases as $expected => $text) {
            $result = $this->detector->detect($text);
            $this->assertSame($expected, $result->language, "Text: {$text}");
        }
    }

    public function test_unrecognised_latin_text_returns_low_confidence_fallback(): void
    {
        $result = $this->detector->detect('Zyxwv qwerty plmokn');

        $this->assertSame('en', $result->language);
        $this->assertSame('fallback', $result->method);
        $this->assertLessThan(0.5, $result->confidence);
    }
}
