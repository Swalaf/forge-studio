<?php

namespace App\Console\Commands;

use App\Models\AuditLog;
use App\Services\Blog\ArticleChecker;
use App\Services\Blog\DraftWriter;
use App\Services\Blog\IndexNow;
use Illuminate\Console\Command;
use RuntimeException;

class WriteBlogDrafts extends Command
{
    protected $signature = 'blog:write-draft';

    protected $description = 'Write the next blog draft (needs GEMINI_API_KEY), and publish it if that is switched on';

    public function handle(DraftWriter $writer, ArticleChecker $checker, IndexNow $indexNow): int
    {
        if ($writer->isConfigured() && $writer->publishesByItself()) {
            $writer->planKeywords();
        }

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

        // A draft that fails a check, such as an unconfirmed fact, waits for the owner.
        if ($writer->publishesByItself() && $checker->problems($article) === []) {
            $article->forceFill(['status' => 'approved', 'publish_at' => now(), 'approved_at' => now()])->save();
            AuditLog::record('article.approved', $article, ['automatic' => true]);
            $indexNow->submit($article->url());
            $this->info("Published: {$article->title}");

            return self::SUCCESS;
        }

        $this->info("Draft ready for review: {$article->title}");

        return self::SUCCESS;
    }
}
