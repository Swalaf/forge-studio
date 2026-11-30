<?php

namespace App\Console\Commands;

use App\Services\Licensing\LicenseSigner;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('license:keygen')]
#[Description('Generate the Ed25519 key pair used to sign licence-server responses')]
class LicenseKeygen extends Command
{
    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        if (config('licensing.signing_secret_key')) {
            $this->warn('A signing key is already configured. Replacing it invalidates the public key embedded in every script you have already sold.');
        }

        $pair = LicenseSigner::generateKeyPair();

        $this->line('Add these to the server .env (keep the secret key private):');
        $this->newLine();
        $this->line('LICENSE_SIGNING_SECRET_KEY='.$pair['secret']);
        $this->line('LICENSE_SIGNING_PUBLIC_KEY='.$pair['public']);
        $this->newLine();
        $this->line('Embed only the PUBLIC key in the scripts you sell (ForgeLicenseClient $publicKey).');

        return self::SUCCESS;
    }
}
