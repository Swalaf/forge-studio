<?php

namespace App\Console\Commands;

use App\Services\Blog\DraftWriter;
use Illuminate\Console\Command;
use RuntimeException;

class WriteBlogDrafts extends Command
{
    protected $signature = 'blog:write-draft';

    protected $description = 'Write the next blog draft for review (needs GEMINI_API_KEY). Never publishes.';

    public function handle(DraftWriter $writer): int
    {
        if (! $writer->isConfigured() || ! $article = $writer->next()) {
            $this->info('Nothing to write.');

            return self::SUCCESS;
        }

        try {
            $writer->write($article);
        } catch (RuntimeException $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }

        $this->info("Draft ready for review: {$article->title}");

        return self::SUCCESS;
    }
}
