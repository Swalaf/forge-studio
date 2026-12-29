<?php

namespace App\Jobs;

use App\Models\ReviewImport;
use App\Services\Reviews\Import\FeedbackAssistant;
use App\Services\Reviews\Import\ImportCollector;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

/** Reads one source into rows, then hands the rows to the AI check in small groups. */
class ProcessReviewImport implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 80;

    public function __construct(public ReviewImport $import)
    {
        $this->onQueue('reviews');
    }

    public function handle(ImportCollector $collector): void
    {
        // Set as the first step, so a job delivered twice does not add the rows twice.
        if (! ReviewImport::whereKey($this->import->id)->where('status', 'queued')->update(['status' => 'reading'])) {
            return;
        }

        try {
            $collector->collect($this->import->refresh());
        } catch (RuntimeException $exception) {
            $this->failed($exception);

            return;
        }

        if ($this->import->option('use_ai') && FeedbackAssistant::isConfigured()) {
            $this->import->rows()->where('status', 'waiting')->orderBy('id')->pluck('id')->chunk(FeedbackAssistant::BATCH)
                ->each(fn ($ids) => CheckReviewImportRows::dispatch($this->import, $ids->values()->all()));
        }
    }

    public function failed(?Throwable $exception): void
    {
        $this->import->rows()->delete();
        $this->import->update([
            'status' => 'failed',
            'message' => $exception instanceof RuntimeException && ! $exception instanceof \PDOException
                ? Str::limit($exception->getMessage(), 480) : 'The source could not be read. Try a smaller file.',
        ]);
    }
}
