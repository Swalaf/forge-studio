<?php

namespace App\View\Components;

use App\Models\Product;
use App\Services\Licensing\LicenseSigner;
use Illuminate\View\Component;
use Illuminate\View\View;
use RuntimeException;

/**
 * Everything an author needs to connect a product to the licence server,
 * shown as soon as the draft exists: slug, server URL, public key and a
 * ready-to-paste client configuration.
 */
class LicensingDetails extends Component
{
    public string $serverUrl;

    public ?string $publicKey;

    public function __construct(public Product $product, LicenseSigner $signer)
    {
        $this->serverUrl = rtrim(url('/'), '/');

        try {
            $key = $signer->publicKey();
        } catch (RuntimeException) {
            $key = null;
        }

        $this->publicKey = $key ? base64_encode($key) : null;
    }

    public function shouldRender(): bool
    {
        return $this->product->exists && ($this->product->listing_type ?? 'software') === 'software';
    }

    public function snippet(): string
    {
        return implode("\n", [
            '$license = new ForgeLicenseClient([',
            "    'server'       => '".$this->serverUrl."',",
            "    'product'      => '".$this->product->slug."',",
            "    'public_key'   => '".($this->publicKey ?? 'PUBLIC_KEY_NOT_CONFIGURED_YET')."',",
            "    'storage_path' => __DIR__.'/storage/license.json',",
            "    'version'      => '".($this->product->current_version ?: '1.0.0')."',",
            ']);',
        ]);
    }

    public function render(): View
    {
        return view('components.licensing-details');
    }
}
