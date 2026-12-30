<?php

namespace App\Services;

use App\Models\Language;
use App\Services\AI\Dto\DetectionResult;
use App\Services\AI\HeuristicLanguageDetector;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

class LanguageDetectionService
{
    public function __construct(
        protected HeuristicLanguageDetector $heuristic,
        protected ProviderRegistry $registry,
        protected LanguageRepository $languages,
    ) {}

    /**
     * Detect the language of a piece of text. Script/stopword heuristics run
     * first; the configured AI detector is consulted only when the heuristic
     * result is ambiguous, and failures gracefully fall back to the heuristic.
     */
    public function detect(string $text, bool $allowAi = true): DetectionResult
    {
        $text = trim($text);

        if ($text === '') {
            return new DetectionResult('en', 0.0, 'fallback');
        }

        $cacheKey = 'langdetect:'.sha1(mb_substr($text, 0, 1500));
        $cached = Cache::get($cacheKey);

        if (is_array($cached)) {
            return new DetectionResult($cached['language'], $cached['confidence'], $cached['method']);
        }

        $result = $this->heuristic->detect($text);

        // Refine Chinese variants with character-set evidence from the full text.
        if (in_array($result->language, ['zh-CN', 'zh-TW'], true)) {
            $result = $this->refineChinese($text, $result);
        }

        $aiDetector = $this->registry->languageDetector();

        if ($allowAi && $result->confidence < 0.7 && $aiDetector->isConfigured()) {
            try {
                $ai = $aiDetector->detect($text);
                if ($ai->confidence >= $result->confidence) {
                    $result = $ai;
                }
            } catch (\Throwable $e) {
                Log::info('AI language detection failed; using heuristic result', ['error' => $e->getMessage()]);
            }
        }

        // Never return an inactive/unknown language code.
        if (! $this->languages->exists($result->language)) {
            $fallback = $this->languages->exists('en') ? 'en' : (Language::query()->where('is_active', true)->value('code') ?? 'en');
            $result = new DetectionResult($fallback, min($result->confidence, 0.3), 'fallback');
        }

        Cache::put($cacheKey, [
            'language' => $result->language,
            'confidence' => $result->confidence,
            'method' => $result->method,
        ], 3600);

        return $result;
    }

    protected function refineChinese(string $text, DetectionResult $result): DetectionResult
    {
        $traditional = ['們', '這', '說', '國', '學', '會', '對', '時', '間', '來', '為', '個', '開', '關', '麼', '樣', '還', '進', '過', '發', '現', '實', '與', '從', '沒', '問', '題', '點', '電', '話', '語', '書', '寫', '讀', '聽', '買', '賣', '車', '東', '歡', '謝', '請', '讓', '應', '該', '覺', '給', '帶', '嗎', '樂', '愛', '見', '邊', '裡', '後', '頭', '體', '師', '醫', '藥', '銀', '錢', '飛', '機', '場', '飯', '館', '麵', '魚', '雞', '豬', '龍', '鳥', '風', '雲', '腦', '網', '際', '資', '訊', '業', '務', '辦', '廳', '號', '樓', '層'];
        $simplified = ['们', '这', '说', '国', '学', '会', '对', '时', '间', '来', '为', '个', '开', '关', '么', '样', '还', '进', '过', '发', '现', '实', '与', '从', '没', '问', '题', '点', '电', '话', '语', '书', '写', '读', '听', '买', '卖', '车', '东', '欢', '谢', '请', '让', '应', '该', '觉', '给', '带', '吗', '乐', '爱', '见', '边', '里', '后', '头', '体', '师', '医', '药', '银', '钱', '飞', '机', '场', '饭', '馆', '面', '鱼', '鸡', '猪', '龙', '鸟', '风', '云', '脑', '网', '际', '资', '讯', '业', '务', '办', '厅', '号', '楼', '层'];

        $t = 0;
        foreach ($traditional as $char) {
            $t += mb_substr_count($text, $char);
        }

        $s = 0;
        foreach ($simplified as $char) {
            $s += mb_substr_count($text, $char);
        }

        if ($t > $s) {
            return new DetectionResult('zh-TW', 0.92, 'script');
        }

        if ($s > $t) {
            return new DetectionResult('zh-CN', 0.92, 'script');
        }

        return $result;
    }
}
