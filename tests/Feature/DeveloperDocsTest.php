<?php

namespace Tests\Feature;

use App\Services\Licensing\LicenseSigner;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DeveloperDocsTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_can_read_the_licensing_guide_with_this_sites_public_key(): void
    {
        $pair = LicenseSigner::generateKeyPair();
        config()->set('licensing.signing_secret_key', $pair['secret']);
        config()->set('licensing.signing_public_key', $pair['public']);

        $this->get(route('developers.licensing'))
            ->assertOk()
            ->assertSee('Connect your script to Forge licensing')
            ->assertSee('Requirements for your buyers')
            ->assertSee('missingRequirements()')
            ->assertSee($pair['public'])
            ->assertDontSee($pair['secret']);
    }

    public function test_guide_explains_when_no_signing_key_is_configured_yet(): void
    {
        config()->set('licensing.signing_secret_key', null);
        config()->set('licensing.signing_public_key', null);

        $this->get(route('developers.licensing'))->assertOk()->assertSee('Not published yet');
    }

    public function test_the_guide_is_linked_from_the_site_menu_and_the_author_dashboard(): void
    {
        $this->get(route('developers.licensing'))->assertOk()->assertSee('Licensing guide');

        $author = \App\Models\User::factory()->create(['role' => 'author']);
        $this->actingAs($author)->get(route('author.overview'))
            ->assertOk()->assertSee(route('developers.licensing'), false);
    }

    public function test_anyone_can_download_the_licence_client(): void
    {
        $url = route('developers.licensing.client');

        // Nginx hands any path ending in .php to PHP-FPM as a script file, which 404s.
        $this->assertStringEndsNotWith('.php', $url);
        $this->get($url)->assertOk()->assertDownload('ForgeLicenseClient.php');
    }
}
