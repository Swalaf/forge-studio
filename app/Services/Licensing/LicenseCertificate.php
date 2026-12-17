<?php

namespace App\Services\Licensing;

use App\Models\License;
use App\Support\Pdf\SimplePdf;
use App\Support\Seo;

/**
 * One-page PDF licence certificate the buyer can download and keep with the
 * script: who it is licensed to, the key, its limits and how to activate it.
 */
class LicenseCertificate
{
    private const INK = [15, 18, 34];

    private const MUTED = [100, 108, 124];

    private const LINE = [226, 229, 236];

    private const ACCENT = [79, 70, 229];

    private const SOFT = [244, 245, 250];

    public function render(License $license): string
    {
        $license->loadMissing(['product', 'customer', 'orderItem.order']);
        $site = Seo::siteName();
        $product = $license->product;
        $pdf = new SimplePdf($product->title.' licence certificate');
        $w = SimplePdf::WIDTH;
        $m = 48;

        // Header band
        $pdf->fillRect(0, 0, $w, 118, self::INK);
        $pdf->text($m, 52, strtoupper($site), 'bold', 11, [168, 176, 196]);
        $pdf->text($m, 84, 'Software Licence Certificate', 'bold', 24, [255, 255, 255]);
        $pdf->text($w - $m, 52, 'Issued '.($license->created_at ?? now())->format('d M Y'), 'regular', 10, [168, 176, 196], 'right');
        $pdf->text($w - $m, 84, $license->stateLabel(), 'bold', 12, [255, 255, 255], 'right');

        // Product
        $y = 160;
        $pdf->text($m, $y, 'PRODUCT', 'bold', 8.5, self::MUTED);
        $pdf->text($m, $y + 24, $product->title, 'bold', 20, self::INK);
        $pdf->text($m, $y + 42, trim(($product->author ? 'by '.$product->author->name : '').($product->current_version ? '   ·   version '.$product->current_version : '')), 'regular', 10, self::MUTED);

        // Key box
        $y = 228;
        $pdf->fillRect($m, $y, $w - 2 * $m, 70, self::SOFT);
        $pdf->fillRect($m, $y, 4, 70, self::ACCENT);
        $pdf->text($m + 20, $y + 24, 'LICENCE KEY', 'bold', 8.5, self::MUTED);
        $keySize = SimplePdf::width($license->license_key, 'mono', 18) > ($w - 2 * $m - 40) ? 13 : 18;
        $pdf->text($m + 20, $y + 52, $license->license_key, 'mono', $keySize, self::INK);

        // Details table
        $order = $license->orderItem?->order;
        $rows = array_filter([
            'Licensed to' => $license->holderName(),
            'Email' => $license->holderEmail(),
            'Licence type' => str($license->license_type ?? 'regular')->headline()->value().' licence',
            'Order' => $order?->order_number ?? $license->purchase_reference,
            'Term' => $license->termLabel(),
            'Expires' => $license->expiryLabel(),
            'Installations allowed' => $license->activationLimitLabel().' production domain'.($license->activationLimitLabel() === '1' ? '' : 's').' (localhost and staging are free)',
            'Updates' => $license->updates_access ? 'Included' : 'Not included',
            'Support until' => $license->support_until?->format('d M Y') ?? '—',
        ], fn ($v) => $v !== null && $v !== '');

        $y = 330;
        $colX = $m + 150;
        foreach ($rows as $label => $value) {
            $pdf->text($m, $y, $label, 'regular', 10, self::MUTED);
            $pdf->text($colX, $y, (string) $value, 'bold', 10.5, self::INK);
            $pdf->line($m, $y + 9, $w - $m, $y + 9, self::LINE);
            $y += 25;
        }

        $domains = $license->activations()->whereNull('deactivated_at')->where('is_development', false)->pluck('domain')->filter()->unique()->values();
        if ($domains->isNotEmpty()) {
            $pdf->text($m, $y, 'Activated on', 'regular', 10, self::MUTED);
            $pdf->paragraph($colX, $y, $domains->take(8)->implode(', ').($domains->count() > 8 ? ' and '.($domains->count() - 8).' more' : ''), $w - $m - $colX, 'bold', 10.5, self::INK);
            $y += 25;
        }

        // How to activate
        $y += 14;
        $pdf->text($m, $y, 'How to activate', 'bold', 12, self::INK);
        $y += 20;
        $steps = [
            'Upload and install '.$product->title.' on your server as described in its documentation.',
            'Open the licence / activation screen in the installed script.',
            'Paste the licence key above and click Activate. The key is locked to the domain you activate it on.',
            'Moving to a new domain? Deactivate the old one from your '.$site.' account (Licences) first.',
        ];
        foreach ($steps as $i => $step) {
            $pdf->text($m, $y, ($i + 1).'.', 'bold', 10, self::ACCENT);
            $y = $pdf->paragraph($m + 16, $y, $step, $w - 2 * $m - 16, 'regular', 10, self::INK) + 4;
        }

        // Terms
        $y += 10;
        $pdf->text($m, $y, 'Terms', 'bold', 12, self::INK);
        $y += 18;
        $pdf->paragraph($m, $y, 'This certificate confirms a genuine licence purchased on '.$site.'. The key is for the licensee named above and must not be shared, resold or published. Using the software beyond the installations allowed, or after the licence is suspended, revoked or expired, is not permitted. Keep this certificate with your copy of the script as proof of purchase.', $w - 2 * $m, 'regular', 9.5, self::MUTED);

        // Footer
        $footY = SimplePdf::HEIGHT - 46;
        $pdf->line($m, $footY - 16, $w - $m, $footY - 16, self::LINE);
        $accountUrl = route('account.licenses.show', $license);
        $pdf->text($m, $footY, $site.'  ·  '.preg_replace('#^https?://#', '', url('/')), 'bold', 9, self::INK);
        $pdf->text($w - $m, $footY, 'Manage this licence: '.preg_replace('#^https?://#', '', $accountUrl), 'regular', 8.5, self::ACCENT, 'right');
        $pdf->link($m + 200, $footY - 12, $w - 2 * $m - 200, 16, $accountUrl);

        return $pdf->output();
    }

    public function filename(License $license): string
    {
        $key = substr(preg_replace('/[^A-Z0-9]/i', '', $license->license_key), -5);

        return 'Licence-'.str($license->product->slug ?? 'product')->slug().'-'.$key.'.pdf';
    }
}
