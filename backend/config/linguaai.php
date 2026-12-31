<?php

return [
    'version' => '1.0.0',

    /*
    |--------------------------------------------------------------------------
    | AI provider endpoints & default models (overridable from Admin > Providers)
    |--------------------------------------------------------------------------
    */
    'local' => [
        'url' => env('LOCAL_AI_URL', 'http://127.0.0.1:8010'),
        'timeout' => (int) env('LOCAL_AI_TIMEOUT', 180),
        'connect_timeout' => (int) env('LOCAL_AI_CONNECT_TIMEOUT', 5),
        'health_cache_seconds' => (int) env('LOCAL_AI_HEALTH_CACHE_SECONDS', 30),
    ],

    'storage' => [
        // Private disk used for all uploaded and generated files (never public).
        'disk' => env('PRIVATE_FILESYSTEM_DISK', 'private'),
        'signed_url_ttl_minutes' => (int) env('SIGNED_URL_TTL_MINUTES', 60),
    ],

    'openai' => [
        'api_key' => env('OPENAI_API_KEY'),
        'base_url' => env('OPENAI_BASE_URL', 'https://api.openai.com/v1'),
        'organization' => env('OPENAI_ORGANIZATION'),
        'translation_model' => env('OPENAI_TRANSLATION_MODEL', 'gpt-4o-mini'),
        'assistant_model' => env('OPENAI_ASSISTANT_MODEL', 'gpt-4o-mini'),
        'vision_model' => env('OPENAI_VISION_MODEL', 'gpt-4o-mini'),
        'stt_model' => env('OPENAI_STT_MODEL', 'whisper-1'),
        'tts_model' => env('OPENAI_TTS_MODEL', 'gpt-4o-mini-tts'),
        'timeout' => (int) env('OPENAI_TIMEOUT', 90),
        'connect_timeout' => (int) env('OPENAI_CONNECT_TIMEOUT', 10),
    ],

    'google' => [
        'api_key' => env('GOOGLE_TRANSLATE_API_KEY'),
        'endpoint' => env('GOOGLE_TRANSLATE_ENDPOINT', 'https://translation.googleapis.com/language/translate/v2'),
        'timeout' => (int) env('GOOGLE_TRANSLATE_TIMEOUT', 30),
    ],

    // Order in which providers are tried. Local AI is keyless and tried first;
    // cloud providers are used automatically only when their keys are configured.
    'translation_providers' => ['local', 'openai', 'google'],

    'tts' => [
        'default_voice' => env('TTS_DEFAULT_VOICE', 'alloy'),
        'format' => env('TTS_FORMAT', 'mp3'),
        'max_chars' => (int) env('TTS_MAX_CHARS', 4000),
        'voices' => ['alloy', 'ash', 'coral', 'echo', 'fable', 'onyx', 'nova', 'sage', 'shimmer'],
    ],

    'stt' => [
        'max_upload_kb' => (int) env('VOICE_MAX_UPLOAD_KB', 25600),
        'max_duration_seconds' => (int) env('VOICE_MAX_DURATION_SECONDS', 300),
        'allowed_mimes' => ['audio/mpeg', 'audio/mp3', 'audio/wav', 'audio/x-wav', 'audio/wave', 'audio/webm', 'audio/ogg', 'audio/mp4', 'audio/m4a', 'audio/x-m4a', 'audio/flac', 'video/webm'],
        'allowed_extensions' => ['mp3', 'wav', 'webm', 'ogg', 'm4a', 'mp4', 'flac'],
    ],

    'ocr' => [
        'max_upload_kb' => (int) env('IMAGE_MAX_UPLOAD_KB', 10240),
        'allowed_mimes' => ['image/jpeg', 'image/png', 'image/webp'],
        'allowed_extensions' => ['jpg', 'jpeg', 'png', 'webp'],
        'max_dimension' => (int) env('IMAGE_MAX_DIMENSION', 8000),
    ],

    'documents' => [
        'max_upload_kb' => (int) env('DOCUMENT_MAX_UPLOAD_KB', 51200),
        'allowed_extensions' => ['pdf', 'docx', 'txt', 'pptx', 'xlsx'],
        'mime_map' => [
            'pdf' => ['application/pdf'],
            'docx' => ['application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'application/zip'],
            'xlsx' => ['application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'application/zip'],
            'pptx' => ['application/vnd.openxmlformats-officedocument.presentationml.presentation', 'application/zip'],
            'txt' => ['text/plain'],
        ],
        'max_uncompressed_mb' => (int) env('DOCUMENT_MAX_UNCOMPRESSED_MB', 200),
        'max_zip_entries' => (int) env('DOCUMENT_MAX_ZIP_ENTRIES', 5000),
        'chunk_size' => (int) env('DOCUMENT_CHUNK_SIZE', 30),
        'queue' => env('DOCUMENT_QUEUE', 'documents'),
        'max_segments' => (int) env('DOCUMENT_MAX_SEGMENTS', 5000),
        'job_timeout' => (int) env('DOCUMENT_JOB_TIMEOUT', 1800),
    ],

    'limits' => [
        'text_max_chars' => (int) env('TRANSLATE_MAX_CHARS', 10000),
        'assistant_message_max_chars' => (int) env('ASSISTANT_MESSAGE_MAX_CHARS', 6000),
        'assistant_history_messages' => (int) env('ASSISTANT_HISTORY_MESSAGES', 20),
    ],

    /*
    | Default platform settings. Values stored in `system_settings` override these.
    */
    'defaults' => [
        'features' => [
            'text_translation' => true,
            'voice_translation' => true,
            'image_translation' => true,
            'document_translation' => true,
            'ai_assistant' => true,
            'guest_access' => true,
            'text_to_speech' => true,
            'registration' => true,
        ],
        'quotas' => [
            'guest' => [
                'text_translation' => 10,
                'image_translation' => 4,
                'voice_translation' => 4,
                'text_to_speech' => 10,
            ],
            'user' => [
                'text_translation' => 150,
                'image_translation' => 30,
                'voice_translation' => 40,
                'text_to_speech' => 100,
                'document_translation' => 10,
                'assistant' => 120,
            ],
        ],
        'retention' => [
            'history_days' => 365,
            'guest_data_days' => 7,
            'documents_days' => 90,
            'conversations_days' => 365,
            'usage_logs_days' => 365,
            'audit_logs_days' => 365,
        ],
        'security' => [
            'malware_scanner' => env('MALWARE_SCANNER', 'builtin'),
            'clamav_host' => env('CLAMAV_HOST', '127.0.0.1'),
            'clamav_port' => (int) env('CLAMAV_PORT', 3310),
            'require_strong_passwords' => true,
        ],
    ],

    /*
    | Cost estimates in USD used for usage monitoring. Update to match your
    | provider contracts. Per 1M tokens unless noted otherwise.
    */
    'pricing' => [
        'openai' => [
            'gpt-4o-mini' => ['input' => 0.15, 'output' => 0.60],
            'gpt-4o' => ['input' => 2.50, 'output' => 10.00],
            'gpt-4.1-mini' => ['input' => 0.40, 'output' => 1.60],
            'whisper-1' => ['per_minute' => 0.006],
            'gpt-4o-mini-tts' => ['per_1m_chars' => 12.00],
            'tts-1' => ['per_1m_chars' => 15.00],
            'default_chat' => ['input' => 0.50, 'output' => 1.50],
            'default_vision' => ['input' => 0.50, 'output' => 1.50],
        ],
        'google' => [
            'per_1m_chars' => 20.00,
        ],
    ],
];
