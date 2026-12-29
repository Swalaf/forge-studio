<?php

namespace App\Services\Reviews\Import;

use Illuminate\Support\Carbon;
use RuntimeException;
use ZipArchive;

/** Reads the text file that WhatsApp's "Export chat" makes, on Android or iPhone. */
class WhatsAppParser
{
    private const MAX_BYTES = 20 * 1024 * 1024;

    private const LINE = '/^\[?(\d{1,4})[\/.\-](\d{1,2})[\/.\-](\d{1,4}),?\s+(\d{1,2})[:.](\d{2})(?:[:.]\d{2})?\s*([ap]\.?\s?m\.?)?\]?\s*(?:[-–]\s*)?([^:]{1,80}):\s(.*)$/iu';

    private const NOTICE = '/^(<media omitted>|.*\bomitted$|this message was deleted\.?|you deleted this message\.?|missed (voice|video) call.*|null|.*\(file attached\).*|<attached: .*|messages and calls are end-to-end encrypted.*)$/iu';

    public static function read(string $path, string $extension): string
    {
        if (strtolower($extension) !== 'zip') {
            return (string) file_get_contents($path, length: self::MAX_BYTES);
        }

        $zip = new ZipArchive;
        if ($zip->open($path, ZipArchive::RDONLY) !== true) {
            throw new RuntimeException('The ZIP could not be opened.');
        }
        try {
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $stat = $zip->statIndex($i);
                if (str_ends_with(strtolower($stat['name']), '.txt') && $stat['size'] <= self::MAX_BYTES) {
                    return (string) $zip->getFromIndex($i);
                }
            }
        } finally {
            $zip->close();
        }

        throw new RuntimeException('The ZIP has no chat text file. In WhatsApp, use "Export chat" and "Without media".');
    }

    /**
     * Messages of one person within two minutes are one message.
     *
     * @param  list<string>  $ownNames  the names of our side, whose messages are left out
     * @return list<array{author: string, date: ?string, text: string}>
     */
    public static function messages(string $chat, array $ownNames = [], string $dateOrder = 'dmy'): array
    {
        $chat = preg_replace('/[\x{200E}\x{200F}\x{202A}-\x{202E}\x{FEFF}]/u', '', mb_scrub($chat));
        $chat = preg_replace('/[\x{00A0}\x{202F}]/u', ' ', $chat);
        $own = array_map(fn (string $name) => mb_strtolower(trim($name)), [...$ownNames, 'You']);

        $messages = [];
        $open = false;
        foreach (preg_split('/\R/u', $chat) as $line) {
            if (preg_match(self::LINE, $line, $match)) {
                $messages[] = ['parts' => [$match[1], $match[2], $match[3]], 'minute' => self::minute($match), 'author' => trim($match[7], " ~\t"), 'text' => trim($match[8])];
                $open = true;
            } elseif (preg_match('/^\[?\d{1,4}[\/.\-]\d{1,2}[\/.\-]\d{1,4},?\s+\d{1,2}[:.]\d{2}/u', $line)) {
                // A notice such as "Ada joined the group" has a time but no sender.
                $open = false;
            } elseif ($open) {
                $messages[array_key_last($messages)]['text'] .= "\n".$line;
            }
        }

        // A first number above 12 proves the day comes first, and the other way round.
        foreach ($messages as $message) {
            if (strlen($message['parts'][0]) < 4) {
                if ((int) $message['parts'][0] > 12) {
                    $dateOrder = 'dmy';
                    break;
                }
                if ((int) $message['parts'][1] > 12) {
                    $dateOrder = 'mdy';
                    break;
                }
            }
        }

        $kept = [];
        $previous = null;
        foreach ($messages as $message) {
            $date = self::date($message['parts'], $dateOrder);
            $isOwn = in_array(mb_strtolower($message['author']), $own, true);
            $text = trim($message['text']);
            if ($isOwn || $text === '' || preg_match(self::NOTICE, $text)) {
                $previous = null;

                continue;
            }
            if ($previous && $previous['author'] === $message['author'] && $previous['date'] === $date && abs($message['minute'] - $previous['minute']) <= 2) {
                $kept[array_key_last($kept)]['text'] .= "\n".$text;
            } else {
                $kept[] = ['author' => $message['author'], 'date' => $date, 'text' => $text];
            }
            $previous = ['author' => $message['author'], 'date' => $date, 'minute' => $message['minute']];
        }

        return $kept;
    }

    /** @param  array<int, string>  $match */
    private static function minute(array $match): int
    {
        $hour = (int) $match[4];
        $half = strtolower($match[6][0] ?? '');
        if ($half !== '') {
            $hour = $hour % 12 + ($half === 'p' ? 12 : 0);
        }

        return $hour * 60 + (int) $match[5];
    }

    /** @param  array{0: string, 1: string, 2: string}  $parts */
    private static function date(array $parts, string $order): ?string
    {
        [$year, $month, $day] = match (true) {
            strlen($parts[0]) === 4 => [$parts[0], $parts[1], $parts[2]],
            $order === 'mdy' => [$parts[2], $parts[0], $parts[1]],
            default => [$parts[2], $parts[1], $parts[0]],
        };
        $year = strlen($year) === 2 ? '20'.$year : $year;

        return checkdate((int) $month, (int) $day, (int) $year) && $year <= now()->year
            ? Carbon::createStrict((int) $year, (int) $month, (int) $day)->toDateString() : null;
    }
}
