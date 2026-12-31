<?php

use App\Http\Controllers\Api\V1\Admin\AuditLogController;
use App\Http\Controllers\Api\V1\Admin\FeedbackController as AdminFeedbackController;
use App\Http\Controllers\Api\V1\Admin\HealthController as AdminHealthController;
use App\Http\Controllers\Api\V1\Admin\LanguageController as AdminLanguageController;
use App\Http\Controllers\Api\V1\Admin\OverviewController as AdminOverviewController;
use App\Http\Controllers\Api\V1\Admin\ProviderController as AdminProviderController;
use App\Http\Controllers\Api\V1\Admin\SettingController as AdminSettingController;
use App\Http\Controllers\Api\V1\Admin\UsageController as AdminUsageController;
use App\Http\Controllers\Api\V1\Admin\UserController as AdminUserController;
use App\Http\Controllers\Api\V1\AssistantController;
use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\ConfigController;
use App\Http\Controllers\Api\V1\DashboardController;
use App\Http\Controllers\Api\V1\DocumentController;
use App\Http\Controllers\Api\V1\FavoriteController;
use App\Http\Controllers\Api\V1\FeedbackController;
use App\Http\Controllers\Api\V1\FileController;
use App\Http\Controllers\Api\V1\ImageController;
use App\Http\Controllers\Api\V1\LanguageUnderstandingController;
use App\Http\Controllers\Api\V1\SettingsController;
use App\Http\Controllers\Api\V1\TranslationController;
use App\Http\Controllers\Api\V1\VoiceController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Public endpoints
|--------------------------------------------------------------------------
*/
Route::get('health', [ConfigController::class, 'health']);
Route::get('config', [ConfigController::class, 'config']);
Route::get('languages', [ConfigController::class, 'languages']);
Route::post('detect', [ConfigController::class, 'detect'])->middleware('throttle:detect');

/*
|--------------------------------------------------------------------------
| Authentication
|--------------------------------------------------------------------------
*/
Route::post('auth/register', [AuthController::class, 'register'])->middleware('throttle:register');
Route::post('auth/login', [AuthController::class, 'login'])->middleware('throttle:login');

Route::middleware('auth:sanctum')->group(function () {
    Route::get('auth/me', [AuthController::class, 'me'])->middleware('account.active');
    Route::post('auth/logout', [AuthController::class, 'logout']);
    Route::patch('auth/profile', [AuthController::class, 'updateProfile'])->middleware('account.active');
    Route::post('auth/change-password', [AuthController::class, 'changePassword'])->middleware('account.active');
    Route::delete('auth/account', [AuthController::class, 'deleteAccount']);
});

/*
|--------------------------------------------------------------------------
| Public tools with optional authentication
| - Text translation, TTS, Voice and Image tools work for guests with
|   IP-based quotas, and for signed-in users with their account quota.
|--------------------------------------------------------------------------
*/
Route::post('translations', [TranslationController::class, 'translate'])
    ->middleware(['feature:text_translation', 'quota:text_translation', 'throttle:translate']);

Route::post('text-to-speech', [TranslationController::class, 'speak'])
    ->middleware(['feature:text_to_speech', 'quota:text_to_speech', 'throttle:tts']);

Route::post('voice/translate', [VoiceController::class, 'translate'])
    ->middleware(['feature:voice_translation', 'quota:voice_translation', 'throttle:voice']);

Route::post('images/translate', [ImageController::class, 'translate'])
    ->middleware(['feature:image_translation', 'quota:image_translation', 'throttle:image']);

Route::post('feedback', [FeedbackController::class, 'store'])->middleware('throttle:feedback');
Route::post('language/explain', [LanguageUnderstandingController::class, 'explain'])
    ->middleware('throttle:detect');

// AI assistant (available with or without an account)
Route::middleware('feature:ai_assistant')->prefix('assistant')->group(function () {
    Route::get('conversations', [AssistantController::class, 'index']);
    Route::post('conversations', [AssistantController::class, 'store']);
    Route::get('conversations/{conversation}', [AssistantController::class, 'show']);
    Route::patch('conversations/{conversation}', [AssistantController::class, 'update']);
    Route::delete('conversations/{conversation}', [AssistantController::class, 'destroy']);
    Route::post('conversations/{conversation}/messages', [AssistantController::class, 'sendMessage'])
        ->middleware(['quota:assistant', 'throttle:assistant']);
});

/*
|--------------------------------------------------------------------------
| Signed file access (short-lived URLs, no auth header required)
|--------------------------------------------------------------------------
*/
Route::get('files/documents/{documentTranslation}/download', [FileController::class, 'documentDownload'])
    ->name('files.document-download')->middleware('signed');
Route::get('files/images/{imageTranslation}/original', [FileController::class, 'imageOriginal'])
    ->name('files.image-original')->middleware('signed');
Route::get('files/images/{imageTranslation}/translated', [FileController::class, 'imageTranslated'])
    ->name('files.image-translated')->middleware('signed');
Route::get('files/voice/{voiceRecord}/input', [FileController::class, 'voiceInput'])
    ->name('files.voice-input')->middleware('signed');
Route::get('files/voice/{voiceRecord}/output', [FileController::class, 'voiceOutput'])
    ->name('files.voice-output')->middleware('signed');
Route::get('files/tts/{path}', [FileController::class, 'tts'])
    ->where('path', '.*')->name('files.tts')->middleware('signed');

/*
|--------------------------------------------------------------------------
| Authenticated user endpoints
|--------------------------------------------------------------------------
*/
Route::middleware(['auth:sanctum', 'account.active'])->group(function () {
    // Translation history
    Route::get('translations', [TranslationController::class, 'index']);
    Route::get('translations/{translation}', [TranslationController::class, 'show']);
    Route::delete('translations/{translation}', [TranslationController::class, 'destroy']);
    Route::post('translations/{translation}/favorite', [TranslationController::class, 'favorite']);
    Route::delete('translations/{translation}/favorite', [TranslationController::class, 'unfavorite']);

    // Favorites
    Route::get('favorites', [FavoriteController::class, 'index']);
    Route::post('favorites', [FavoriteController::class, 'store']);
    Route::patch('favorites/{favorite}', [FavoriteController::class, 'update']);
    Route::delete('favorites/{favorite}', [FavoriteController::class, 'destroy']);

    // Voice history
    Route::get('voice/sessions', [VoiceController::class, 'sessions']);
    Route::get('voice/sessions/{session}', [VoiceController::class, 'show']);
    Route::delete('voice/sessions/{session}', [VoiceController::class, 'destroy']);

    // Image history
    Route::get('images', [ImageController::class, 'index']);
    Route::get('images/{imageTranslation}', [ImageController::class, 'show']);
    Route::delete('images/{imageTranslation}', [ImageController::class, 'destroy']);

    // Documents
    Route::middleware('feature:document_translation')->group(function () {
        Route::post('documents/translate', [DocumentController::class, 'translate'])
            ->middleware(['quota:document_translation', 'throttle:documents']);
        Route::get('documents', [DocumentController::class, 'index']);
        Route::get('documents/{documentTranslation}', [DocumentController::class, 'show']);
        Route::delete('documents/{documentTranslation}', [DocumentController::class, 'destroy']);
        Route::post('documents/{documentTranslation}/retry', [DocumentController::class, 'retry'])
            ->middleware(['quota:document_translation', 'throttle:documents']);
    });

    // Dashboard, settings, feedback history
    Route::get('dashboard', [DashboardController::class, 'index']);
    Route::get('settings', [SettingsController::class, 'show']);
    Route::put('settings', [SettingsController::class, 'update']);
    Route::get('feedback', [FeedbackController::class, 'index']);
});

/*
|--------------------------------------------------------------------------
| Admin panel (RBAC: role=admin + active account)
|--------------------------------------------------------------------------
*/
Route::middleware(['auth:sanctum', 'admin'])->prefix('admin')->group(function () {
    Route::get('overview', [AdminOverviewController::class, 'index']);

    Route::get('users', [AdminUserController::class, 'index']);
    Route::post('users', [AdminUserController::class, 'store']);
    Route::get('users/{user}', [AdminUserController::class, 'show']);
    Route::patch('users/{user}', [AdminUserController::class, 'update']);
    Route::delete('users/{user}', [AdminUserController::class, 'destroy']);
    Route::post('users/{user}/revoke-tokens', [AdminUserController::class, 'revokeTokens']);

    Route::get('languages', [AdminLanguageController::class, 'index']);
    Route::post('languages', [AdminLanguageController::class, 'store']);
    Route::patch('languages/{language}', [AdminLanguageController::class, 'update']);
    Route::delete('languages/{language}', [AdminLanguageController::class, 'destroy']);

    Route::get('providers', [AdminProviderController::class, 'index']);
    Route::put('providers/order', [AdminProviderController::class, 'updateOrder']);
    Route::put('providers/{provider}', [AdminProviderController::class, 'update']);
    Route::post('providers/{provider}/test', [AdminProviderController::class, 'test']);

    Route::get('settings', [AdminSettingController::class, 'index']);
    Route::put('settings/features', [AdminSettingController::class, 'updateFeatures']);
    Route::put('settings/quotas', [AdminSettingController::class, 'updateQuotas']);
    Route::put('settings/retention', [AdminSettingController::class, 'updateRetention']);
    Route::put('settings/security', [AdminSettingController::class, 'updateSecurity']);

    Route::get('usage', [AdminUsageController::class, 'index']);
    Route::get('feedback', [AdminFeedbackController::class, 'index']);
    Route::patch('feedback/{feedback}', [AdminFeedbackController::class, 'update']);
    Route::delete('feedback/{feedback}', [AdminFeedbackController::class, 'destroy']);
    Route::get('audit-logs', [AuditLogController::class, 'index']);

    Route::get('health', [AdminHealthController::class, 'index']);
});
