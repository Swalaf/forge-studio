<?php

namespace App\Services\Reviews\Import;

use App\Models\AuditLog;
use App\Models\Review;
use App\Models\ReviewImport;
use App\Models\ReviewImportRow;
use App\Services\Reviews\ReviewStats;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class ImportPublisher
{
    public const NAMES = ['short' => 'First name and initial, such as Ada O.', 'initials' => 'Initials only, such as A. O.', 'hidden' => 'No name, shown as "Customer"'];

    /**
     * Publishes the chosen rows that have a script. They keep their source label
     * and are never marked as verified purchases.
     *
     * @param  Collection<int, ReviewImportRow>  $rows
     */
    public function publish(ReviewImport $import, Collection $rows, string $names): int
    {
        $products = [];

        $published = DB::transaction(function () use ($import, $rows, $names, &$products): int {
            $count = 0;
            foreach ($rows as $row) {
                // Taken first, so a double click cannot publish a row twice.
                if (! $row->product_id || ! ReviewImportRow::whereKey($row->id)->where('status', 'waiting')->update(['status' => 'published'])) {
                    continue;
                }
                $review = Review::withoutEvents(fn () => tap((new Review([
                    'product_id' => $row->product_id, 'customer_id' => null, 'rating' => $row->rating, 'title' => $row->title, 'body' => $row->body,
                    'display_name' => self::displayName($row->author_name, $names), 'country' => $row->country, 'source' => $import->source,
                    'is_verified' => false, 'reviewed_on' => $row->reviewed_on, 'status' => 'published', 'published_at' => now(),
                    'moderated_by' => auth()->id(), 'moderated_at' => now(),
                ]))->forceFill(['fingerprint' => Review::fingerprintOf($row->body)]))->save());
                ReviewImportRow::whereKey($row->id)->update(['review_id' => $review->id]);
                $products[$row->product_id] = true;
                $count++;
            }

            AuditLog::record('review_import.published', $import, ['rows' => $count, 'names' => $names, 'permission_confirmed' => true]);

            return $count;
        });

        foreach (array_keys($products) as $id) {
            ReviewStats::refresh($id);
        }

        return $published;
    }

    public static function displayName(?string $name, string $style): string
    {
        $name = trim((string) $name, " @\t");
        if ($name === '' || $style === 'hidden') {
            return 'Customer';
        }
        $short = Review::shortName($name);
        if ($style === 'short' || $short === 'Customer') {
            return $short;
        }

        return collect(preg_split('/\s+/u', $name, flags: PREG_SPLIT_NO_EMPTY))->take(2)->map(fn (string $part) => mb_strtoupper(mb_substr($part, 0, 1)).'.')->implode(' ');
    }
}
