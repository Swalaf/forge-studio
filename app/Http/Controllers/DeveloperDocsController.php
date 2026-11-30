<?php

namespace App\Http\Controllers;

use App\Services\Licensing\LicenseSigner;
use Illuminate\View\View;
use RuntimeException;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Public documentation for developers who sell scripts on Forge Studio.
 */
class DeveloperDocsController extends Controller
{
    public function licensing(LicenseSigner $signer): View
    {
        try {
            $publicKey = $signer->publicKey();
        } catch (RuntimeException) {
            $publicKey = null;
        }

        return view('developers.licensing', [
            'serverUrl' => rtrim(url('/'), '/'),
            'publicKey' => $publicKey ? base64_encode($publicKey) : null,
        ]);
    }

    /**
     * The drop-in licence client. It holds no secrets, so anyone may download it.
     */
    public function client(): BinaryFileResponse
    {
        return response()->download(resource_path('license-client/ForgeLicenseClient.php'), 'ForgeLicenseClient.php', [
            'Content-Type' => 'text/plain; charset=utf-8',
        ]);
    }
}
