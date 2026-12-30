<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Resources\UserResource;
use App\Services\LanguageRepository;
use App\Services\TranslationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class SettingsController extends ApiController
{
    public function __construct(protected LanguageRepository $languages) {}

    public function show(Request $request): JsonResponse
    {
        $user = $this->authUser($request);

        return $this->ok($this->payload($user->resolvedSettings()));
    }

    public function update(Request $request): JsonResponse
    {
        $user = $this->authUser($request);
        $settings = $user->resolvedSettings();

        $validator = \Illuminate\Support\Facades\Validator::make($request->all(), [
            'preferred_source_language' => ['sometimes', 'required', 'string', 'max:20'],
            'preferred_target_language' => ['sometimes', 'required', 'string', 'max:20'],
            'theme' => ['sometimes', 'required', Rule::in(['light', 'dark', 'system'])],
            'formality_mode' => ['sometimes', 'required', Rule::in(TranslationService::MODES)],
            'auto_speak' => ['sometimes', 'boolean'],
            'save_history' => ['sometimes', 'boolean'],
            'default_voice' => ['sometimes', 'required', Rule::in((array) config('linguaai.tts.voices', []))],
        ]);

        // Validate language codes against the catalogue so all field errors are reported together.
        $languageErrors = [];

        $source = $request->input('preferred_source_language');
        if ($source !== null && ! $validator->errors()->has('preferred_source_language') && strtolower((string) $source) !== 'auto') {
            if (! $this->languages->normalize((string) $source)) {
                $languageErrors['preferred_source_language'] = ['The selected source language is not supported.'];
            }
        }

        $target = $request->input('preferred_target_language');
        if ($target !== null && ! $validator->errors()->has('preferred_target_language')) {
            if (! $this->languages->normalize((string) $target)) {
                $languageErrors['preferred_target_language'] = ['The selected target language is not supported.'];
            }
        }

        if ($validator->fails() || $languageErrors !== []) {
            $messages = $validator->errors();
            foreach ($languageErrors as $field => $fieldMessages) {
                foreach ($fieldMessages as $message) {
                    $messages->add($field, $message);
                }
            }

            throw \Illuminate\Validation\ValidationException::withMessages($messages->toArray());
        }

        $data = $validator->validated();

        if (isset($data['preferred_source_language'])) {
            $data['preferred_source_language'] = strtolower($data['preferred_source_language']) === 'auto'
                ? 'auto'
                : $this->languages->normalize($data['preferred_source_language']);
        }

        if (isset($data['preferred_target_language'])) {
            $data['preferred_target_language'] = $this->languages->normalize($data['preferred_target_language']);
        }

        $settings->fill($data);
        $settings->save();

        return $this->ok($this->payload($settings->fresh()), [
            'user' => (new UserResource($request->user('sanctum')->load('settings')))->resolve(),
        ]);
    }

    protected function payload($settings): array
    {
        return [
            'preferred_source_language' => $settings->preferred_source_language ?? 'auto',
            'preferred_target_language' => $settings->preferred_target_language ?? 'en',
            'theme' => $settings->theme ?? 'system',
            'formality_mode' => $settings->formality_mode ?? 'standard',
            'auto_speak' => (bool) ($settings->auto_speak ?? false),
            'save_history' => (bool) ($settings->save_history ?? true),
            'default_voice' => $settings->default_voice ?? 'alloy',
        ];
    }
}
