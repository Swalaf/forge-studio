<?php

namespace App\Jobs;

use App\Models\ReviewImport;
use App\Services\Reviews\Import\FeedbackAssistant;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

class CheckReviewImportRows implements ShouldQueue
{
    use Queueable;

    public int $tries = 4;

    public int $timeout = 80;

    /** @param  list<int>  $rowIds */
    public function __construct(public ReviewImport $import, public array $rowIds)
    {
        $this->onQueue('reviews');
    }

    /** @return list<int> */
    public function backoff(): array
    {
        return [60, 300, 1800];
    }

    public function handle(FeedbackAssistant $assistant): void
    {
        $rows = $this->import->rows()->whereKey($this->rowIds)->where('status', 'waiting')->where('ai_checked', false)->orderBy('id')->get();
        if ($rows->isNotEmpty()) {
            $assistant->check($this->import, $rows);
        }
    }

    /** The rows can still be checked by hand. */
    public function failed(?Throwable $exception): void
    {
        $this->import->update(['message' => 'Some rows were not checked by AI. You can still check and publish them yourself.']);
    }
}
