<?php

namespace App\Services\AI;

use App\Services\AI\Dto\DetectionResult;

/**
 * Script- and stopword-based language detection that works without any
 * external API. Used as the first pass and as an offline fallback.
 */
class HeuristicLanguageDetector
{
    /** @var array<string, string> script regex => language code */
    protected array $scripts = [
        'km' => '/[\x{1780}-\x{17FF}]/u',
        'th' => '/[\x{0E00}-\x{0E7F}]/u',
        'lo' => '/[\x{0E80}-\x{0EFF}]/u',
        'my' => '/[\x{1000}-\x{109F}]/u',
        'ko' => '/[\x{AC00}-\x{D7AF}\x{1100}-\x{11FF}\x{3130}-\x{318F}]/u',
        'ja' => '/[\x{3040}-\x{30FF}]/u',
        'ar' => '/[\x{0600}-\x{06FF}\x{0750}-\x{077F}]/u',
        'he' => '/[\x{0590}-\x{05FF}]/u',
        'el' => '/[\x{0370}-\x{03FF}]/u',
        'hy' => '/[\x{0530}-\x{058F}]/u',
        'ka' => '/[\x{10A0}-\x{10FF}]/u',
        'hi' => '/[\x{0900}-\x{097F}]/u',
        'bn' => '/[\x{0980}-\x{09FF}]/u',
        'pa' => '/[\x{0A00}-\x{0A7F}]/u',
        'gu' => '/[\x{0A80}-\x{0AFF}]/u',
        'or' => '/[\x{0B00}-\x{0B7F}]/u',
        'ta' => '/[\x{0B80}-\x{0BFF}]/u',
        'te' => '/[\x{0C00}-\x{0C7F}]/u',
        'kn' => '/[\x{0C80}-\x{0CFF}]/u',
        'ml' => '/[\x{0D00}-\x{0D7F}]/u',
        'si' => '/[\x{0D80}-\x{0DFF}]/u',
        'ru' => '/[\x{0400}-\x{04FF}]/u',
        'am' => '/[\x{1200}-\x{137F}]/u',
    ];

    /** @var array<string, array<int, string>> */
    protected array $stopwords = [
        'en' => ['the', 'and', 'is', 'are', 'you', 'to', 'of', 'in', 'that', 'it', 'for', 'with', 'this', 'what', 'how', 'hello', 'please', 'thank', 'thanks', 'i', 'am', 'we', 'they', 'have', 'has', 'was', 'were', 'will', 'would', 'can', 'could', 'not', 'from', 'on', 'at', 'be', 'my', 'your', 'good', 'morning', 'where', 'when', 'who', 'why'],
        'fr' => ['le', 'la', 'les', 'des', 'une', 'est', 'et', 'pour', 'dans', 'que', 'qui', 'avec', 'vous', 'nous', 'je', 'suis', 'ce', 'cette', 'pas', 'plus', 'au', 'aux', 'du', 'un', 'bonjour', 'merci', 'comment', 'allez', 'bien', "s'il", 'plaît', 'où', 'quoi', 'être', 'avoir', 'fait', 'sur', 'mais', 'mon', 'votre', 'votre'],
        'es' => ['el', 'los', 'las', 'una', 'es', 'que', 'y', 'en', 'de', 'por', 'para', 'con', 'hola', 'gracias', 'cómo', 'como', 'está', 'estoy', 'buenos', 'días', 'buenas', 'tardes', 'dónde', 'qué', 'quién', 'pero', 'muy', 'este', 'esta', 'son', 'del', 'al', 'un', 'soy', 'tiene', 'puedo', 'favor'],
        'de' => ['der', 'die', 'das', 'und', 'ist', 'nicht', 'ich', 'ein', 'eine', 'mit', 'für', 'auf', 'sich', 'von', 'zu', 'den', 'dem', 'hallo', 'danke', 'guten', 'tag', 'wie', 'geht', 'bitte', 'wo', 'was', 'wer', 'aber', 'auch', 'wir', 'sie', 'sind', 'haben', 'werden', 'kann', 'mein', 'ihre'],
        'pt' => ['não', 'uma', 'com', 'para', 'você', 'obrigado', 'obrigada', 'que', 'os', 'as', 'do', 'da', 'dos', 'das', 'olá', 'bom', 'dia', 'como', 'está', 'estou', 'onde', 'qual', 'quem', 'mas', 'muito', 'este', 'esta', 'são', 'sou', 'tem', 'posso', 'favor', 'tudo', 'bem'],
        'it' => ['il', 'lo', 'la', 'gli', 'le', 'una', 'che', 'non', 'per', 'con', 'ciao', 'grazie', 'come', 'stai', 'buongiorno', 'dove', 'cosa', 'chi', 'ma', 'molto', 'questo', 'questa', 'sono', 'sei', 'abbiamo', 'essere', 'avere', 'del', 'della', 'dei'],
        'nl' => ['de', 'het', 'een', 'en', 'van', 'is', 'niet', 'ik', 'je', 'jij', 'dat', 'op', 'te', 'met', 'voor', 'zijn', 'hallo', 'dank', 'bedankt', 'goedemorgen', 'hoe', 'gaat', 'waar', 'wat', 'wie', 'maar', 'ook', 'wij', 'zij', 'hebben', 'kan', 'mijn', 'jouw'],
        'id' => ['yang', 'dan', 'tidak', 'saya', 'anda', 'ini', 'itu', 'dengan', 'untuk', 'apa', 'kabar', 'selamat', 'pagi', 'siang', 'malam', 'terima', 'kasih', 'bagaimana', 'di', 'mana', 'dari', 'ke', 'ada', 'adalah', 'akan', 'bisa', 'sudah', 'belum', 'nama'],
        'ms' => ['yang', 'dan', 'tidak', 'saya', 'anda', 'ini', 'itu', 'dengan', 'untuk', 'apa', 'khabar', 'selamat', 'pagi', 'petang', 'malam', 'terima', 'kasih', 'bagaimana', 'di', 'mana', 'dari', 'ke', 'ada', 'ialah', 'akan', 'boleh', 'sudah', 'belum', 'nama'],
        'vi' => ['xin', 'chào', 'cảm', 'ơn', 'bạn', 'tôi', 'không', 'có', 'là', 'và', 'của', 'một', 'những', 'các', 'được', 'trong', 'cho', 'với', 'này', 'đó', 'gì', 'sao', 'thế', 'nào', 'ở', 'đâu', 'khi', 'nhưng', 'rất', 'cũng', 'đã', 'sẽ', 'đang', 'người', 'tạm', 'biệt'],
        'tr' => ['ve', 'bir', 'bu', 'için', 'ile', 'de', 'da', 'ne', 'nasıl', 'merhaba', 'teşekkür', 'ederim', 'evet', 'hayır', 'ben', 'sen', 'o', 'biz', 'siz', 'var', 'yok', 'çok', 'iyi', 'günaydın', 'nerede', 'kim', 'neden', 'ama', 'daha', 'gibi', 'olan', 'değil'],
        'pl' => ['i', 'w', 'nie', 'na', 'się', 'z', 'do', 'że', 'to', 'jest', 'jak', 'co', 'dzień', 'dobry', 'dziękuję', 'proszę', 'cześć', 'gdzie', 'kto', 'dlaczego', 'ale', 'tak', 'bardzo', 'ten', 'ta', 'są', 'być', 'mieć', 'mój', 'twój'],
        'sv' => ['och', 'att', 'det', 'som', 'en', 'ett', 'är', 'jag', 'du', 'inte', 'med', 'för', 'på', 'av', 'till', 'hej', 'tack', 'hur', 'mår', 'bra', 'vad', 'var', 'vem', 'men', 'mycket', 'den', 'har', 'kan', 'ska', 'vill'],
        'da' => ['og', 'at', 'det', 'som', 'en', 'et', 'er', 'jeg', 'du', 'ikke', 'med', 'for', 'på', 'af', 'til', 'hej', 'tak', 'hvordan', 'går', 'godt', 'hvad', 'hvor', 'hvem', 'men', 'meget', 'den', 'har', 'kan', 'skal', 'vil'],
        'no' => ['og', 'at', 'det', 'som', 'en', 'et', 'er', 'jeg', 'du', 'ikke', 'med', 'for', 'på', 'av', 'til', 'hei', 'takk', 'hvordan', 'går', 'bra', 'hva', 'hvor', 'hvem', 'men', 'veldig', 'den', 'har', 'kan', 'skal', 'vil'],
        'fi' => ['ja', 'on', 'ei', 'se', 'että', 'oli', 'minä', 'sinä', 'hän', 'me', 'te', 'he', 'kiitos', 'hei', 'hyvää', 'päivää', 'mitä', 'kuuluu', 'missä', 'kuka', 'miksi', 'mutta', 'hyvin', 'tämä', 'ovat', 'olen', 'voin'],
        'ro' => ['și', 'în', 'este', 'nu', 'cu', 'pe', 'la', 'din', 'pentru', 'ce', 'cum', 'bună', 'mulțumesc', 'unde', 'cine', 'dar', 'foarte', 'acest', 'această', 'sunt', 'ești', 'avem', 'pot', 'eu', 'tu'],
        'cs' => ['a', 'je', 'na', 'se', 'to', 'že', 'v', 'z', 'do', 'jak', 'co', 'dobrý', 'den', 'děkuji', 'prosím', 'ahoj', 'kde', 'kdo', 'proč', 'ale', 'ano', 'velmi', 'ten', 'tato', 'jsou', 'být', 'mít'],
        'sw' => ['na', 'ya', 'wa', 'kwa', 'ni', 'katika', 'za', 'la', 'habari', 'asante', 'jambo', 'vipi', 'nzuri', 'sana', 'habari', 'yako', 'mimi', 'wewe', 'yeye', 'sisi', 'ninyi', 'wao', 'lakini', 'kila', 'hii', 'hiyo'],
        'tl' => ['ang', 'ng', 'sa', 'mga', 'ay', 'ako', 'ikaw', 'siya', 'kami', 'tayo', 'hindi', 'oo', 'salamat', 'kumusta', 'magandang', 'umaga', 'hapon', 'gabi', 'paano', 'saan', 'sino', 'bakit', 'pero', 'napaka', 'ito', 'iyan'],
    ];

    /** @var array<int, string> Traditional-Chinese-only characters (subset) */
    protected array $traditionalChars = ['們', '這', '說', '國', '學', '會', '對', '時', '間', '來', '為', '個', '開', '關', '麼', '樣', '還', '進', '過', '發', '現', '實', '與', '從', '沒', '問', '題', '點', '電', '話', '語', '書', '寫', '讀', '聽', '買', '賣', '車', '東', '歡', '謝', '請', '讓', '應', '該', '覺', '給', '帶', '嗎', '樂', '愛', '見', '邊', '裡', '後', '頭', '體', '師', '醫', '藥', '銀', '錢', '飛', '機', '場', '飯', '館', '麵', '魚', '雞', '豬', '龍', '鳥', '風', '雲', '腦', '網', '際', '資', '訊', '業', '務', '辦', '廳', '號', '樓', '層', '灣', '臺', '萬', '專', '區', '協', '單', '嚴', '團', '圍', '園', '圖', '執', '報', '聲', '處', '備', '複', '雜', '簡', '歷', '陸', '隨', '險', '雙', '難', '陽', '陰', '陣', '隊', '階', '陳', '隻', '雖', '離', '靜', '頁', '頂', '項', '順', '須', '預', '領', '頻', '額', '顏', '願', '類', '顧', '顯', '飲', '養', '餘', '馬', '驗', '鬧', '黨', '齊', '齒', '齡'];

    public function detect(string $text): DetectionResult
    {
        $text = trim($text);

        if ($text === '') {
            return new DetectionResult('en', 0.0, 'fallback');
        }

        $sample = mb_substr($text, 0, 2000);
        $totalLetters = max(1, preg_match_all('/[\p{L}\p{M}]/u', $sample));

        // 1. Japanese kana (must run before Han detection).
        $kana = preg_match_all('/[\x{3040}-\x{30FF}]/u', $sample);
        if ($kana >= 1 && $kana / $totalLetters >= 0.08) {
            return new DetectionResult('ja', 0.95, 'script');
        }

        // 2. Han characters → Simplified vs Traditional Chinese.
        $han = preg_match_all('/[\x{4E00}-\x{9FFF}\x{3400}-\x{4DBF}]/u', $sample);
        if ($han >= 1 && $han / $totalLetters >= 0.3) {
            $traditional = 0;
            foreach ($this->traditionalChars as $char) {
                $traditional += mb_substr_count($sample, $char);
            }

            return $traditional > 0
                ? new DetectionResult('zh-TW', 0.88, 'script')
                : new DetectionResult('zh-CN', 0.9, 'script');
        }

        // 3. Other dominant scripts.
        foreach ($this->scripts as $code => $pattern) {
            if ($code === 'ru') {
                continue; // handled below with ru/uk refinement
            }

            $count = preg_match_all($pattern, $sample);
            if ($count >= 1 && $count / $totalLetters >= 0.3) {
                if ($code === 'ar') {
                    if (preg_match('/[\x{0679}\x{0688}\x{0691}\x{06BA}\x{06BE}\x{06D2}]/u', $sample)) {
                        return new DetectionResult('ur', 0.9, 'script');
                    }
                    if (preg_match('/[\x{067E}\x{0686}\x{0698}\x{06AF}\x{06A9}\x{06CC}]/u', $sample)) {
                        return new DetectionResult('fa', 0.85, 'script');
                    }

                    return new DetectionResult('ar', 0.92, 'script');
                }

                return new DetectionResult($code, 0.93, 'script');
            }
        }

        $cyrillic = preg_match_all('/[\x{0400}-\x{04FF}]/u', $sample);
        if ($cyrillic >= 1 && $cyrillic / $totalLetters >= 0.3) {
            if (preg_match('/[іїєґІЇЄҐ]/u', $sample)) {
                return new DetectionResult('uk', 0.9, 'script');
            }

            return new DetectionResult('ru', 0.9, 'script');
        }

        // 4. Latin script → distinctive diacritics, then stopword scoring.
        // Vietnamese: tone-marked vowels and đ/ơ/ư are distinctive; plain ê/â/ô/ă
        // also appear in French/Romanian, so they are not enough on their own.
        if (preg_match('/[đĐơƠưƯạảấầẩẫậắằẳẵặẹẻẽếềểễệỉịọỏốồổỗộớờởỡợụủứừửữựỳỵỷỹ]/u', $sample)) {
            return new DetectionResult('vi', 0.92, 'script');
        }

        if (preg_match('/[łąęśźżćń]/iu', $sample) && ! preg_match('/[a-z]/i', preg_replace('/[łąęśźżćń]/iu', '', $sample) ?? '')) {
            return new DetectionResult('pl', 0.75, 'script');
        }

        $words = preg_split('/[^\p{L}\']+/u', mb_strtolower($sample), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $words = array_slice($words, 0, 400);
        $wordCount = max(1, count($words));

        $scores = [];
        foreach ($this->stopwords as $lang => $list) {
            $lookup = array_flip($list);
            $hits = 0;
            foreach ($words as $word) {
                if (isset($lookup[$word])) {
                    $hits++;
                }
            }
            $scores[$lang] = $hits;
        }

        // Portuguese vs Spanish: "não", "obrigado", "você" are strong markers.
        $scores['pt'] += 0.5 * preg_match_all('/[ãõç]/u', mb_strtolower($sample));
        // German capitalised nouns & ß/ä/ö/ü
        $scores['de'] += 0.5 * preg_match_all('/[ßäöü]/u', mb_strtolower($sample));
        $scores['fr'] += 0.5 * preg_match_all('/[çèêëîïôûùœ]/u', mb_strtolower($sample));
        $scores['es'] += 0.5 * preg_match_all('/[ñ¿¡]/u', mb_strtolower($sample));

        arsort($scores);
        $codes = array_keys($scores);
        $best = $codes[0];
        $bestScore = $scores[$best];
        $secondScore = $scores[$codes[1]] ?? 0;

        if ($bestScore >= 1.5 && $bestScore > $secondScore) {
            $confidence = min(0.9, 0.5 + 0.1 * $bestScore + 0.05 * ($bestScore - $secondScore));

            return new DetectionResult($best, round($confidence, 2), 'lexical');
        }

        if ($bestScore >= 1 && $bestScore > $secondScore) {
            return new DetectionResult($best, 0.5, 'lexical');
        }

        return new DetectionResult('en', 0.3, 'fallback');
    }
}
