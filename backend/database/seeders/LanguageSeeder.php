<?php

namespace Database\Seeders;

use App\Models\Language;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Cache;

class LanguageSeeder extends Seeder
{
    /**
     * Curated set of languages (code, English name, native name, direction,
     * script, flag emoji, popular on landing page).
     *
     * @return array<int, array{0: string, 1: string, 2: string, 3: string, 4: string, 5: string, 6: bool}>
     */
    public static function languages(): array
    {
        return [
            // code, name, native_name, direction, script, flag, popular
            ['en', 'English', 'English', 'ltr', 'Latin', '🇬🇧', true],
            ['km', 'Khmer', 'ភាសាខ្មែរ', 'ltr', 'Khmer', '🇰🇭', true],
            ['zh-CN', 'Chinese (Simplified)', '简体中文', 'ltr', 'Han (Simplified)', '🇨🇳', true],
            ['th', 'Thai', 'ไทย', 'ltr', 'Thai', '🇹🇭', true],
            ['vi', 'Vietnamese', 'Tiếng Việt', 'ltr', 'Latin', '🇻🇳', true],
            ['ja', 'Japanese', '日本語', 'ltr', 'Japanese', '🇯🇵', true],
            ['ko', 'Korean', '한국어', 'ltr', 'Hangul', '🇰🇷', true],
            ['fr', 'French', 'Français', 'ltr', 'Latin', '🇫🇷', true],
            ['es', 'Spanish', 'Español', 'ltr', 'Latin', '🇪🇸', true],
            ['de', 'German', 'Deutsch', 'ltr', 'Latin', '🇩🇪', true],
            ['lo', 'Lao', 'ພາສາລາວ', 'ltr', 'Lao', '🇱🇦', true],
            ['my', 'Burmese', 'မြန်မာဘာသာ', 'ltr', 'Myanmar', '🇲🇲', true],
            ['zh-TW', 'Chinese (Traditional)', '繁體中文', 'ltr', 'Han (Traditional)', '🇹🇼', true],
            ['id', 'Indonesian', 'Bahasa Indonesia', 'ltr', 'Latin', '🇮🇩', true],
            ['ms', 'Malay', 'Bahasa Melayu', 'ltr', 'Latin', '🇲🇾', false],
            ['tl', 'Filipino', 'Filipino', 'ltr', 'Latin', '🇵🇭', false],
            ['hi', 'Hindi', 'हिन्दी', 'ltr', 'Devanagari', '🇮🇳', true],
            ['ar', 'Arabic', 'العربية', 'rtl', 'Arabic', '🇸🇦', true],
            ['ru', 'Russian', 'Русский', 'ltr', 'Cyrillic', '🇷🇺', true],
            ['pt', 'Portuguese', 'Português', 'ltr', 'Latin', '🇵🇹', true],
            ['it', 'Italian', 'Italiano', 'ltr', 'Latin', '🇮🇹', false],
            ['tr', 'Turkish', 'Türkçe', 'ltr', 'Latin', '🇹🇷', false],
            ['nl', 'Dutch', 'Nederlands', 'ltr', 'Latin', '🇳🇱', false],
            ['pl', 'Polish', 'Polski', 'ltr', 'Latin', '🇵🇱', false],
            ['uk', 'Ukrainian', 'Українська', 'ltr', 'Cyrillic', '🇺🇦', false],
            ['he', 'Hebrew', 'עברית', 'rtl', 'Hebrew', '🇮🇱', false],
            ['fa', 'Persian', 'فارسی', 'rtl', 'Arabic', '🇮🇷', false],
            ['ur', 'Urdu', 'اردو', 'rtl', 'Arabic', '🇵🇰', false],
            ['bn', 'Bengali', 'বাংলা', 'ltr', 'Bengali', '🇧🇩', false],
            ['ta', 'Tamil', 'தமிழ்', 'ltr', 'Tamil', '🇮🇳', false],
            ['te', 'Telugu', 'తెలుగు', 'ltr', 'Telugu', '🇮🇳', false],
            ['mr', 'Marathi', 'मराठी', 'ltr', 'Devanagari', '🇮🇳', false],
            ['gu', 'Gujarati', 'ગુજરાતી', 'ltr', 'Gujarati', '🇮🇳', false],
            ['kn', 'Kannada', 'ಕನ್ನಡ', 'ltr', 'Kannada', '🇮🇳', false],
            ['ml', 'Malayalam', 'മലയാളം', 'ltr', 'Malayalam', '🇮🇳', false],
            ['pa', 'Punjabi', 'ਪੰਜਾਬੀ', 'ltr', 'Gurmukhi', '🇮🇳', false],
            ['si', 'Sinhala', 'සිංහල', 'ltr', 'Sinhala', '🇱🇰', false],
            ['ne', 'Nepali', 'नेपाली', 'ltr', 'Devanagari', '🇳🇵', false],
            ['ka', 'Georgian', 'ქართული', 'ltr', 'Georgian', '🇬🇪', false],
            ['hy', 'Armenian', 'Հայերեն', 'ltr', 'Armenian', '🇦🇲', false],
            ['az', 'Azerbaijani', 'Azərbaycanca', 'ltr', 'Latin', '🇦🇿', false],
            ['kk', 'Kazakh', 'Қазақ тілі', 'ltr', 'Cyrillic', '🇰🇿', false],
            ['uz', 'Uzbek', 'Oʻzbekcha', 'ltr', 'Latin', '🇺🇿', false],
            ['mn', 'Mongolian', 'Монгол', 'ltr', 'Cyrillic', '🇲🇳', false],
            ['sw', 'Swahili', 'Kiswahili', 'ltr', 'Latin', '🇰🇪', false],
            ['am', 'Amharic', 'አማርኛ', 'ltr', 'Ethiopic', '🇪🇹', false],
            ['ha', 'Hausa', 'Hausa', 'ltr', 'Latin', '🇳🇬', false],
            ['yo', 'Yoruba', 'Yorùbá', 'ltr', 'Latin', '🇳🇬', false],
            ['ig', 'Igbo', 'Igbo', 'ltr', 'Latin', '🇳🇬', false],
            ['zu', 'Zulu', 'isiZulu', 'ltr', 'Latin', '🇿🇦', false],
            ['af', 'Afrikaans', 'Afrikaans', 'ltr', 'Latin', '🇿🇦', false],
            ['sq', 'Albanian', 'Shqip', 'ltr', 'Latin', '🇦🇱', false],
            ['bg', 'Bulgarian', 'Български', 'ltr', 'Cyrillic', '🇧🇬', false],
            ['hr', 'Croatian', 'Hrvatski', 'ltr', 'Latin', '🇭🇷', false],
            ['cs', 'Czech', 'Čeština', 'ltr', 'Latin', '🇨🇿', false],
            ['da', 'Danish', 'Dansk', 'ltr', 'Latin', '🇩🇰', false],
            ['et', 'Estonian', 'Eesti', 'ltr', 'Latin', '🇪🇪', false],
            ['fi', 'Finnish', 'Suomi', 'ltr', 'Latin', '🇫🇮', false],
            ['el', 'Greek', 'Ελληνικά', 'ltr', 'Greek', '🇬🇷', false],
            ['hu', 'Hungarian', 'Magyar', 'ltr', 'Latin', '🇭🇺', false],
            ['is', 'Icelandic', 'Íslenska', 'ltr', 'Latin', '🇮🇸', false],
            ['lv', 'Latvian', 'Latviešu', 'ltr', 'Latin', '🇱🇻', false],
            ['lt', 'Lithuanian', 'Lietuvių', 'ltr', 'Latin', '🇱🇹', false],
            ['mk', 'Macedonian', 'Македонски', 'ltr', 'Cyrillic', '🇲🇰', false],
            ['no', 'Norwegian', 'Norsk', 'ltr', 'Latin', '🇳🇴', false],
            ['ro', 'Romanian', 'Română', 'ltr', 'Latin', '🇷🇴', false],
            ['sk', 'Slovak', 'Slovenčina', 'ltr', 'Latin', '🇸🇰', false],
            ['sl', 'Slovenian', 'Slovenščina', 'ltr', 'Latin', '🇸🇮', false],
            ['sr', 'Serbian', 'Српски', 'ltr', 'Cyrillic', '🇷🇸', false],
            ['sv', 'Swedish', 'Svenska', 'ltr', 'Latin', '🇸🇪', false],
            ['be', 'Belarusian', 'Беларуская', 'ltr', 'Cyrillic', '🇧🇾', false],
            ['bs', 'Bosnian', 'Bosanski', 'ltr', 'Latin', '🇧🇦', false],
            ['ca', 'Catalan', 'Català', 'ltr', 'Latin', '🇦🇩', false],
            ['eu', 'Basque', 'Euskara', 'ltr', 'Latin', '🇪🇸', false],
            ['gl', 'Galician', 'Galego', 'ltr', 'Latin', '🇪🇸', false],
            ['cy', 'Welsh', 'Cymraeg', 'ltr', 'Latin', '🇬🇧', false],
            ['ga', 'Irish', 'Gaeilge', 'ltr', 'Latin', '🇮🇪', false],
            ['mt', 'Maltese', 'Malti', 'ltr', 'Latin', '🇲🇹', false],
            ['lb', 'Luxembourgish', 'Lëtzebuergesch', 'ltr', 'Latin', '🇱🇺', false],
            ['ps', 'Pashto', 'پښتو', 'rtl', 'Arabic', '🇦🇫', false],
            ['ckb', 'Kurdish (Sorani)', 'کوردی', 'rtl', 'Arabic', '🇮🇶', false],
        ];
    }

    public function run(): void
    {
        foreach (self::languages() as $index => [$code, $name, $native, $direction, $script, $flag, $popular]) {
            Language::updateOrCreate(
                ['code' => $code],
                [
                    'name' => $name,
                    'native_name' => $native,
                    'direction' => $direction,
                    'script' => $script,
                    'flag_emoji' => $flag,
                    'is_active' => true,
                    'is_popular' => $popular,
                    'sort_order' => $index + 1,
                ],
            );
        }

        Cache::forget('languages.active');
        Cache::forget('languages.active_codes');
    }
}
