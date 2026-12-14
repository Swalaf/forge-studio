<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\User;
use App\Services\VirusScanning\ClamAvScanner;
use App\Services\VirusScanning\DisabledVirusScanner;
use App\Services\VirusScanning\ScanResult;
use App\Services\VirusScanning\VirusScanner;
use App\Services\VirusScanning\VirusScannerUnavailable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class UploadVirusScanTest extends TestCase
{
    use RefreshDatabase;

    public function test_scanner_is_disabled_by_default_and_clamav_when_enabled(): void
    {
        $this->assertInstanceOf(DisabledVirusScanner::class, app(VirusScanner::class));

        config()->set('services.clamav.enabled', true);
        config()->set('services.clamav.socket', 'tcp://127.0.0.1:3310');

        $this->assertInstanceOf(ClamAvScanner::class, app(VirusScanner::class));
    }

    public function test_clean_studio_release_is_scanned_then_stored(): void
    {
        Storage::fake('local');
        $scanned = [];
        $this->app->instance(VirusScanner::class, $this->scanner(function (string $path) use (&$scanned) {
            $scanned[] = file_get_contents($path);

            return ScanResult::clean();
        }));
        $admin = User::factory()->create(['role' => 'admin']);
        $product = $this->studioProduct($admin);

        $this->actingAs($admin)->post(route('admin.products.versions.store', $product), [
            'version' => '1.1.0', 'type' => 'minor',
            'release_zip' => UploadedFile::fake()->createWithContent('release.zip', 'clean release'),
        ])->assertSessionHasNoErrors();

        $this->assertSame(['clean release'], $scanned);
        Storage::disk('local')->assertExists('products/'.$product->id.'/1-1-0.zip');
        $this->assertSame('1.1.0', $product->fresh()->current_version);
    }

    public function test_infected_studio_release_is_rejected_and_not_published(): void
    {
        Storage::fake('local');
        $this->app->instance(VirusScanner::class, $this->scanner(fn () => ScanResult::infected('Eicar-Test-Signature')));
        $admin = User::factory()->create(['role' => 'admin']);
        $product = $this->studioProduct($admin);

        $this->actingAs($admin)->post(route('admin.products.versions.store', $product), [
            'version' => '1.1.0', 'type' => 'minor',
            'release_zip' => UploadedFile::fake()->create('release.zip', 10, 'application/zip'),
        ])->assertSessionHasErrors([
            'release_zip' => 'The file was rejected because the virus scanner found malware (Eicar-Test-Signature).',
        ]);

        Storage::disk('local')->assertMissing('products/'.$product->id.'/1-1-0.zip');
        $this->assertSame('1.0.0', $product->fresh()->current_version);
        $this->assertSame(0, $product->versions()->count());
    }

    public function test_infected_zip_does_not_create_an_author_draft(): void
    {
        Storage::fake('local');
        $this->app->instance(VirusScanner::class, $this->scanner(fn () => ScanResult::infected('Win.Trojan.Agent')));
        $author = User::factory()->create(['role' => 'author']);

        $this->actingAs($author)->post(route('author.products.store'), [
            'title' => 'Orbit', 'price_cents' => 2900,
            'release_zip' => UploadedFile::fake()->create('orbit.zip', 10, 'application/zip'),
        ])->assertSessionHasErrors('release_zip');

        $this->assertSame(0, Product::count());
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_infected_author_submission_stays_out_of_review(): void
    {
        Storage::fake('local');
        $this->app->instance(VirusScanner::class, $this->scanner(fn () => ScanResult::infected('Eicar-Test-Signature')));
        $author = User::factory()->create(['role' => 'author']);
        $product = Product::create([
            'author_id' => $author->id, 'title' => 'Orbit', 'slug' => 'orbit',
            'price_cents' => 2900, 'current_version' => '1.0.0', 'status' => 'draft',
        ]);

        $this->actingAs($author)->post(route('author.products.submit-version', $product), [
            'version' => '1.0.0', 'type' => 'new',
            'release_zip' => UploadedFile::fake()->create('orbit.zip', 10, 'application/zip'),
        ])->assertSessionHasErrors('release_zip');

        $this->assertSame('draft', $product->fresh()->status);
        $this->assertSame(0, $product->versions()->count());
        Storage::disk('local')->assertMissing($product->downloadPath());
    }

    public function test_upload_is_refused_when_the_scanner_cannot_give_a_verdict(): void
    {
        Storage::fake('local');
        $this->app->instance(VirusScanner::class, $this->scanner(fn () => throw new VirusScannerUnavailable('clamd is down')));
        $author = User::factory()->create(['role' => 'author']);

        $this->actingAs($author)->post(route('author.products.store'), [
            'title' => 'Orbit', 'price_cents' => 2900,
            'release_zip' => UploadedFile::fake()->create('orbit.zip', 10, 'application/zip'),
        ])->assertSessionHasErrors([
            'release_zip' => 'The file could not be checked for viruses, so it was not accepted. Please try again in a few minutes.',
        ]);

        $this->assertSame(0, Product::count());
    }

    public function test_non_zip_is_rejected_without_being_scanned(): void
    {
        $this->app->instance(VirusScanner::class, $this->scanner(fn () => $this->fail('A non-ZIP upload should not reach the scanner.')));
        $author = User::factory()->create(['role' => 'author']);

        $this->actingAs($author)->post(route('author.products.store'), [
            'title' => 'Orbit', 'price_cents' => 2900,
            'release_zip' => UploadedFile::fake()->create('orbit.exe', 10, 'application/x-msdownload'),
        ])->assertSessionHasErrors('release_zip');

        $this->assertSame(0, Product::count());
    }

    public function test_readiness_check_requires_scanning_in_production(): void
    {
        config()->set('services.clamav.enabled', false);

        $this->assertSame(1, Artisan::call('app:production-readiness-check'));
        $this->assertStringContainsString('CLAMAV_ENABLED must be true', Artisan::output());
    }

    public function test_readiness_check_reports_an_unreachable_clamd(): void
    {
        $socket = 'unix://'.sys_get_temp_dir().'/missing-clamd-'.uniqid().'.sock';
        config()->set('services.clamav.enabled', true);
        config()->set('services.clamav.socket', $socket);
        config()->set('services.clamav.timeout', 1);

        $this->assertSame(1, Artisan::call('app:production-readiness-check'));
        $output = Artisan::output();
        $this->assertStringContainsString('ClamAV did not answer at '.$socket, $output);
        $this->assertStringNotContainsString('CLAMAV_ENABLED must be true', $output);
    }

    /**
     * @param  callable(string): ScanResult  $verdict
     */
    private function scanner(callable $verdict): VirusScanner
    {
        return new class($verdict) implements VirusScanner
        {
            /** @var callable(string): ScanResult */
            private $verdict;

            public function __construct(callable $verdict)
            {
                $this->verdict = $verdict;
            }

            public function scan(string $path): ScanResult
            {
                return ($this->verdict)($path);
            }
        };
    }

    private function studioProduct(User $admin): Product
    {
        return Product::create([
            'author_id' => $admin->id, 'title' => 'Studio Toolkit', 'slug' => 'studio-toolkit',
            'price_cents' => 8900, 'current_version' => '1.0.0', 'status' => 'draft',
            'is_studio_original' => true,
        ]);
    }
}
