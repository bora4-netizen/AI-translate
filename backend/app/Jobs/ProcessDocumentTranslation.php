<?php

namespace App\Jobs;

use App\Models\DocumentTranslation;
use App\Services\DocumentTranslationService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Throwable;

class ProcessDocumentTranslation implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;

    public int $timeout;

    public function __construct(public int $translationId)
    {
        $this->timeout = (int) config('linguaai.documents.job_timeout', 1800);
        $this->onQueue((string) config('linguaai.documents.queue', 'documents'));
    }

    public function handle(DocumentTranslationService $service): void
    {
        $service->process($this->translationId);
    }

    public function failed(?Throwable $e): void
    {
        $translation = DocumentTranslation::find($this->translationId);

        if ($translation && ! $translation->isTerminal()) {
            $translation->update([
                'status' => DocumentTranslation::STATUS_FAILED,
                'error_message' => 'The translation job failed unexpectedly. Please try again.',
                'completed_at' => now(),
            ]);
        }
    }
}
