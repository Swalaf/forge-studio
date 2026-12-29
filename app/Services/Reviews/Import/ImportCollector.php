<?php

namespace App\Services\Reviews\Import;

use App\Models\Review;
use App\Models\ReviewImport;
use App\Models\ReviewImportRow;
use App\Models\Ticket;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

/** Turns any source into rows that wait for an admin. Nothing here is ever public. */
class ImportCollector
{
    public const MAX_ROWS = 5000;

    /** Column names people use in their own files. */
    private const COLUMNS = [
        'text' => ['review', 'feedback', 'comment', 'message', 'testimonial', 'text', 'body', 'review text', 'comments'],
        'title' => ['title', 'headline', 'review title', 'subject'],
        'rating' => ['rating', 'stars', 'score', 'star rating', 'rate'],
        'author' => ['name', 'customer', 'customer name', 'author', 'client', 'reviewer', 'full name', 'client name'],
        'contact' => ['email', 'phone', 'contact', 'whatsapp', 'email address', 'phone number', 'whatsapp number'],
        'country' => ['country', 'location'],
        'product' => ['product', 'script', 'product name', 'item', 'software', 'app'],
        'date' => ['date', 'review date', 'created at', 'created', 'date of review', 'time'],
    ];

    public function __construct(private FeedbackReader $reader) {}

    public function collect(ReviewImport $import): void
    {
        $entries = match ($import->source) {
            'csv' => $this->spreadsheet($import),
            'whatsapp' => $this->whatsapp($import),
            'youtube' => $import->option('link') ? YouTubeComments::fetch($import->option('link')) : YouTubeComments::pasted((string) $import->option('text')),
            'support' => $this->support($import),
            'manual' => $import->option('entries') ?? [],
        };

        $skipped = 0;
        $saved = 0;
        $seen = [];
        foreach ($entries as $entry) {
            $text = trim(mb_scrub((string) ($entry['text'] ?? '')));
            $isChat = in_array($import->source, ['whatsapp', 'youtube', 'support'], true);
            if ($text === '' || ($isChat && ! $import->option('keep_all') && ! FeedbackReader::looksLikeFeedback($text))) {
                $skipped++;

                continue;
            }
            if ($saved >= self::MAX_ROWS) {
                throw new RuntimeException('There are more than '.number_format(self::MAX_ROWS).' messages. Split the file into smaller parts.');
            }

            $seen[] = $this->save($import, $entry, Str::limit($text, 5000, ''), $seen)->fingerprint;
            $saved++;
        }

        $import->update([
            'status' => 'ready',
            'skipped_count' => $skipped,
            'message' => $saved ? null : 'No customer feedback was found in this source.',
            // The rows now hold the encrypted originals, so the plain copy goes.
            'options' => collect($import->options)->except('text', 'entries')->all(),
        ]);
    }

    /**
     * @param  array<string, mixed>  $entry
     * @param  list<string>  $seen
     */
    private function save(ReviewImport $import, array $entry, string $text, array $seen): ReviewImportRow
    {
        $author = trim((string) ($entry['author'] ?? '')) ?: null;
        $contact = trim((string) ($entry['contact'] ?? '')) ?: null;
        if ($author && FeedbackReader::isPhone($author)) {
            [$author, $contact] = [null, $contact ?? $author];
        }

        $body = FeedbackReader::anonymise($text, $author);
        $fingerprint = Review::fingerprintOf($body);
        $duplicate = match (true) {
            in_array($fingerprint, $seen, true) => 'Twice in this import',
            Review::where('fingerprint', $fingerprint)->exists() => 'Already a review on the site',
            ReviewImportRow::where('fingerprint', $fingerprint)->where('review_import_id', '!=', $import->id)->exists() => 'Already in another import',
            default => null,
        };

        $cell = trim((string) ($entry['rating'] ?? ''));

        return $import->rows()->create([
            'product_id' => $entry['product_id'] ?? $this->reader->product((string) ($entry['product'] ?? ''))?->id
                ?? $this->reader->product($text)?->id ?? $import->option('product_id'),
            'source_text' => $text,
            'author_name' => $author ? Str::limit($author, 120, '') : null,
            'contact' => $contact ? Str::limit($contact, 200, '') : null,
            'country' => Str::limit(trim((string) ($entry['country'] ?? '')), 60, '') ?: null,
            'rating' => $cell !== '' ? FeedbackReader::ratingCell($cell) : FeedbackReader::rating($text),
            'title' => Str::limit(FeedbackReader::anonymise((string) ($entry['title'] ?? ''), $author), 120, '') ?: null,
            'body' => Str::limit($body, 3000, ''),
            'reviewed_on' => $this->date((string) ($entry['date'] ?? '')),
            'fingerprint' => $fingerprint,
            'duplicate_note' => $duplicate,
            'status' => $duplicate ? 'skipped' : 'waiting',
        ]);
    }

    /** @return list<array<string, ?string>> */
    private function spreadsheet(ReviewImport $import): array
    {
        $rows = (new SpreadsheetReader)->rows($this->path($import), pathinfo((string) $import->file_path, PATHINFO_EXTENSION));
        $heads = array_keys($rows[0]);
        $columns = array_map(fn (array $names) => collect($names)->first(fn (string $name) => in_array($name, $heads, true)), self::COLUMNS);

        if (! $columns['text']) {
            throw new RuntimeException('No column holds the feedback. Name one column "Review". Found: '.Str::limit(implode(', ', $heads), 200));
        }

        return array_map(fn (array $row) => array_map(fn (?string $column) => $column ? ($row[$column] ?? null) : null, $columns), $rows);
    }

    /** @return list<array<string, ?string>> */
    private function whatsapp(ReviewImport $import): array
    {
        $chat = WhatsAppParser::read($this->path($import), pathinfo((string) $import->file_path, PATHINFO_EXTENSION));
        $messages = WhatsAppParser::messages($chat, explode(',', (string) $import->option('own_names')), $import->option('date_order') ?? 'dmy');

        return $messages ?: throw new RuntimeException('No messages were found. Use the text file from WhatsApp\'s "Export chat", without media.');
    }

    /** What customers wrote in support tickets. @return iterable<array<string, mixed>> */
    private function support(ReviewImport $import): iterable
    {
        $tickets = Ticket::whereNotNull('product_id')->with('messages', 'opener')
            ->when($import->option('product_id'), fn ($query, $id) => $query->where('product_id', $id))->lazyById(100);

        foreach ($tickets as $ticket) {
            foreach ($ticket->messages->where('author_id', $ticket->opener_id) as $message) {
                yield [
                    'text' => $message->body, 'author' => $ticket->opener?->name, 'contact' => $ticket->opener?->email,
                    'date' => $message->created_at->toDateString(), 'product_id' => $ticket->product_id,
                ];
            }
        }
    }

    private function path(ReviewImport $import): string
    {
        return $import->file_path && Storage::disk('local')->exists($import->file_path)
            ? Storage::disk('local')->path($import->file_path) : throw new RuntimeException('The uploaded file is missing. Upload it again.');
    }

    /** Only dates that can be read one way: 2024-05-31, or 31/05/2024 where the day is certain. */
    private function date(string $value): ?string
    {
        $value = trim($value);
        if (preg_match('/^(\d{4})-(\d{1,2})-(\d{1,2})(?:[T\s].*)?$/', $value, $match)) {
            [$year, $month, $day] = [(int) $match[1], (int) $match[2], (int) $match[3]];
        } elseif (preg_match('/^(\d{1,2})[\/.\-](\d{1,2})[\/.\-](\d{4})(?:\s.*)?$/', $value, $match)) {
            [$first, $second, $year] = [(int) $match[1], (int) $match[2], (int) $match[3]];
            if ($first <= 12 && $second <= 12 && $first !== $second) {
                return null;
            }
            [$day, $month] = $second > 12 ? [$second, $first] : [$first, $second];
        } elseif (preg_match('/^(?=.*[a-z]{3})(?=.*\d{4}).{8,30}$/i', $value)) {
            try {
                $date = Carbon::parse($value);
            } catch (\Throwable) {
                return null;
            }
            [$year, $month, $day] = [$date->year, $date->month, $date->day];
        } else {
            return null;
        }

        return checkdate($month, $day, $year) && ($date = Carbon::createStrict($year, $month, $day))->isPast() && $year >= 2005 ? $date->toDateString() : null;
    }
}
