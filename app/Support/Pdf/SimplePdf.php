<?php

namespace App\Support\Pdf;

/**
 * Tiny dependency-free PDF writer for one-page documents such as the licence
 * certificate: text in the built-in Helvetica / Courier fonts, filled
 * rectangles and lines. Coordinates are in points from the TOP-left corner
 * of an A4 page (595 x 842). Text is encoded as Windows-1252.
 */
class SimplePdf
{
    public const WIDTH = 595.28;

    public const HEIGHT = 841.89;

    private const FONTS = ['regular' => 'F1', 'bold' => 'F2', 'mono' => 'F3'];

    private string $ops = '';

    private array $links = [];

    public function __construct(private string $title = 'Document') {}

    public function fillRect(float $x, float $y, float $w, float $h, array $rgb): static
    {
        $this->ops .= sprintf("%s rg %.2F %.2F %.2F %.2F re f\n", $this->color($rgb), $x, self::HEIGHT - $y - $h, $w, $h);

        return $this;
    }

    public function strokeRect(float $x, float $y, float $w, float $h, array $rgb, float $width = 1): static
    {
        $this->ops .= sprintf("%s RG %.2F w %.2F %.2F %.2F %.2F re S\n", $this->color($rgb), $width, $x, self::HEIGHT - $y - $h, $w, $h);

        return $this;
    }

    public function line(float $x1, float $y1, float $x2, float $y2, array $rgb, float $width = 0.75): static
    {
        $this->ops .= sprintf("%s RG %.2F w %.2F %.2F m %.2F %.2F l S\n", $this->color($rgb), $width, $x1, self::HEIGHT - $y1, $x2, self::HEIGHT - $y2);

        return $this;
    }

    /** Draw text with its baseline at $y. $align: left | center | right (x is the anchor). */
    public function text(float $x, float $y, string $text, string $font = 'regular', float $size = 11, array $rgb = [0, 0, 0], string $align = 'left'): static
    {
        $encoded = self::encode($text);
        if ($align !== 'left') {
            $w = self::width($text, $font, $size);
            $x -= $align === 'center' ? $w / 2 : $w;
        }
        $this->ops .= sprintf("BT %s rg /%s %.2F Tf %.2F %.2F Td (%s) Tj ET\n",
            $this->color($rgb), self::FONTS[$font] ?? 'F1', $size, $x, self::HEIGHT - $y, self::escape($encoded));

        return $this;
    }

    /** Wrap text to $maxWidth and draw it; returns the y below the last line. */
    public function paragraph(float $x, float $y, string $text, float $maxWidth, string $font = 'regular', float $size = 10, array $rgb = [0, 0, 0], float $leading = 1.45): float
    {
        foreach (self::wrap($text, $font, $size, $maxWidth) as $line) {
            $this->text($x, $y, $line, $font, $size, $rgb);
            $y += $size * $leading;
        }

        return $y;
    }

    /** Make a rectangle clickable (top-left coordinates). */
    public function link(float $x, float $y, float $w, float $h, string $url): static
    {
        $this->links[] = [$x, self::HEIGHT - $y - $h, $x + $w, self::HEIGHT - $y, $url];

        return $this;
    }

    public static function wrap(string $text, string $font, float $size, float $maxWidth): array
    {
        $lines = [];
        foreach (preg_split('/\R/', $text) as $paragraph) {
            $line = '';
            foreach (preg_split('/\s+/', trim($paragraph)) as $word) {
                $try = $line === '' ? $word : $line.' '.$word;
                if ($line !== '' && self::width($try, $font, $size) > $maxWidth) {
                    $lines[] = $line;
                    $line = $word;
                } else {
                    $line = $try;
                }
            }
            $lines[] = $line;
        }

        return $lines;
    }

    public static function width(string $text, string $font, float $size): float
    {
        if ($font === 'mono') {
            return strlen(self::encode($text)) * 600 * $size / 1000;
        }
        $table = $font === 'bold' ? self::BOLD : self::REGULAR;
        $sum = 0;
        foreach (str_split(self::encode($text)) as $ch) {
            $o = ord($ch);
            $sum += ($o >= 32 && $o <= 126) ? $table[$o - 32] : 556;
        }

        return $sum * $size / 1000;
    }

    public function output(): string
    {
        $content = $this->ops;
        $objects = [];
        $objects[1] = '<< /Type /Catalog /Pages 2 0 R >>';
        $objects[2] = '<< /Type /Pages /Kids [3 0 R] /Count 1 >>';
        $annotRefs = [];
        $next = 9;
        foreach ($this->links as [$x1, $y1, $x2, $y2, $url]) {
            $objects[$next] = sprintf('<< /Type /Annot /Subtype /Link /Rect [%.2F %.2F %.2F %.2F] /Border [0 0 0] /A << /S /URI /URI (%s) >> >>', $x1, $y1, $x2, $y2, self::escape($url));
            $annotRefs[] = "{$next} 0 R";
            $next++;
        }
        $objects[3] = sprintf('<< /Type /Page /Parent 2 0 R /MediaBox [0 0 %.2F %.2F] /Resources << /Font << /F1 5 0 R /F2 6 0 R /F3 7 0 R >> >> /Contents 4 0 R%s >>',
            self::WIDTH, self::HEIGHT, $annotRefs ? ' /Annots ['.implode(' ', $annotRefs).']' : '');
        $objects[4] = '<< /Length '.strlen($content)." >>\nstream\n".$content."endstream";
        $objects[5] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>';
        $objects[6] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold /Encoding /WinAnsiEncoding >>';
        $objects[7] = '<< /Type /Font /Subtype /Type1 /BaseFont /Courier-Bold /Encoding /WinAnsiEncoding >>';
        $objects[8] = sprintf('<< /Title (%s) /Producer (SimplePdf) /CreationDate (D:%s) >>', self::escape(self::encode($this->title)), gmdate('YmdHis').'Z');
        ksort($objects);

        $pdf = "%PDF-1.4\n%\xE2\xE3\xCF\xD3\n";
        $offsets = [];
        foreach ($objects as $num => $body) {
            $offsets[$num] = strlen($pdf);
            $pdf .= "{$num} 0 obj\n{$body}\nendobj\n";
        }
        $xref = strlen($pdf);
        $count = max(array_keys($objects)) + 1;
        $pdf .= "xref\n0 {$count}\n0000000000 65535 f \n";
        for ($i = 1; $i < $count; $i++) {
            $pdf .= isset($offsets[$i]) ? sprintf("%010d 00000 n \n", $offsets[$i]) : "0000000000 65535 f \n";
        }
        $pdf .= "trailer\n<< /Size {$count} /Root 1 0 R /Info 8 0 R >>\nstartxref\n{$xref}\n%%EOF\n";

        return $pdf;
    }

    private function color(array $rgb): string
    {
        return sprintf('%.3F %.3F %.3F', $rgb[0] / 255, $rgb[1] / 255, $rgb[2] / 255);
    }

    private static function encode(string $text): string
    {
        $text = strtr($text, ['→' => '->', '✓' => '+', '…' => '...']);
        $out = @iconv('UTF-8', 'Windows-1252//TRANSLIT', $text);

        return $out === false ? preg_replace('/[^\x20-\x7E]/', '?', $text) : $out;
    }

    private static function escape(string $s): string
    {
        return str_replace(['\\', '(', ')', "\r", "\n"], ['\\\\', '\\(', '\\)', '', ' '], $s);
    }

    private const REGULAR = [278, 278, 355, 556, 556, 889, 667, 191, 333, 333, 389, 584, 278, 333, 278, 278, 556, 556, 556, 556, 556, 556, 556, 556, 556, 556, 278, 278, 584, 584, 584, 556, 1015, 667, 667, 722, 722, 667, 611, 778, 722, 278, 500, 667, 556, 833, 722, 778, 667, 778, 722, 667, 611, 722, 667, 944, 667, 667, 611, 278, 278, 278, 469, 556, 333, 556, 556, 500, 556, 556, 278, 556, 556, 222, 222, 500, 222, 833, 556, 556, 556, 556, 333, 500, 278, 556, 500, 722, 500, 500, 500, 334, 260, 334, 584];

    private const BOLD = [278, 333, 474, 556, 556, 889, 722, 238, 333, 333, 389, 584, 278, 333, 278, 278, 556, 556, 556, 556, 556, 556, 556, 556, 556, 556, 333, 333, 584, 584, 584, 611, 975, 722, 722, 722, 722, 667, 611, 778, 722, 278, 556, 722, 611, 833, 722, 778, 667, 778, 722, 667, 611, 722, 667, 944, 667, 667, 611, 333, 278, 333, 584, 556, 333, 556, 611, 556, 611, 556, 333, 611, 611, 278, 278, 556, 278, 889, 611, 611, 611, 611, 389, 556, 333, 611, 556, 778, 556, 556, 500, 389, 280, 389, 584];
}
