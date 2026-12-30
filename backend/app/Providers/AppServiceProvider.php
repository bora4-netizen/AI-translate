<?php

namespace App\Providers;

use App\Services\AI\Contracts\AssistantProvider;
use App\Services\AI\Contracts\LanguageDetector;
use App\Services\AI\Contracts\OcrProvider;
use App\Services\AI\Contracts\SpeechToTextProvider;
use App\Services\AI\Contracts\TextToSpeechProvider;
use App\Services\AI\OpenAIAssistantProvider;
use App\Services\AI\OpenAILanguageDetector;
use App\Services\AI\OpenAISpeechToTextProvider;
use App\Services\AI\OpenAITextToSpeechProvider;
use App\Services\AI\OpenAIVisionOcrProvider;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // Default provider implementations. Tests (or future vendors) can
        // rebind these contracts without touching business logic.
        $this->app->bind(LanguageDetector::class, OpenAILanguageDetector::class);
        $this->app->bind(OcrProvider::class, OpenAIVisionOcrProvider::class);
        $this->app->bind(SpeechToTextProvider::class, OpenAISpeechToTextProvider::class);
        $this->app->bind(TextToSpeechProvider::class, OpenAITextToSpeechProvider::class);
        $this->app->bind(AssistantProvider::class, OpenAIAssistantProvider::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $actorKey = function (Request $request): string {
            $user = $request->user('sanctum');

            return $user ? 'user:'.$user->id : 'ip:'.$request->ip();
        };

        RateLimiter::for('api', fn (Request $request) => Limit::perMinute(120)->by($actorKey($request)));

        RateLimiter::for('login', function (Request $request) {
            $email = Str::lower((string) $request->input('email'));

            return [
                Limit::perMinute(8)->by($email.'|'.$request->ip()),
                Limit::perMinute(25)->by('ip:'.$request->ip()),
            ];
        });

        RateLimiter::for('register', fn (Request $request) => Limit::perMinute(5)->by($request->ip()));

        RateLimiter::for('translate', fn (Request $request) => Limit::perMinute(40)->by($actorKey($request)));
        RateLimiter::for('tts', fn (Request $request) => Limit::perMinute(20)->by($actorKey($request)));
        RateLimiter::for('detect', fn (Request $request) => Limit::perMinute(60)->by($actorKey($request)));
        RateLimiter::for('voice', fn (Request $request) => Limit::perMinute(20)->by($actorKey($request)));
        RateLimiter::for('image', fn (Request $request) => Limit::perMinute(20)->by($actorKey($request)));
        RateLimiter::for('documents', fn (Request $request) => Limit::perMinute(12)->by($actorKey($request)));
        RateLimiter::for('assistant', fn (Request $request) => Limit::perMinute(30)->by($actorKey($request)));
        RateLimiter::for('feedback', fn (Request $request) => Limit::perMinute(5)->by($actorKey($request)));
    }
}
