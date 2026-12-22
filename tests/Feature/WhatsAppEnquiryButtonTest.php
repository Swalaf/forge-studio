<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\Setting;
use App\Models\User;
use App\Support\Contact;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class WhatsAppEnquiryButtonTest extends TestCase
{
    use RefreshDatabase;

    public function test_storefront_pages_show_the_floating_enquiry_button(): void
    {
        foreach (['/', '/market'] as $uri) {
            $this->get($uri)
                ->assertOk()
                ->assertSee('href="https://wa.me/2349017317245?text=', false)
                ->assertSee('class="wa-chat"', false)
                ->assertSee('target="_blank"', false)
                ->assertSee('rel="noopener noreferrer"', false)
                ->assertSee('aria-label="Chat with us on WhatsApp (opens in a new tab)"', false)
                ->assertSee('Any questions? Chat with us');
        }
    }

    public function test_product_pages_prefill_an_enquiry_about_that_product(): void
    {
        $product = Product::create([
            'author_id' => User::factory()->create(['role' => 'author'])->id,
            'title' => 'MiniMail & Co', 'slug' => 'minimail', 'price_cents' => 2000, 'status' => 'live',
        ]);

        $this->get(route('market.show', $product))->assertOk()
            ->assertSee(rawurlencode('I have an enquiry about MiniMail & Co.'), false);
    }

    public function test_admin_can_change_the_number_and_local_numbers_are_converted(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($admin)->put(route('admin.settings.update'), ['whatsapp_number' => '0803 123 4567'])
            ->assertSessionHasNoErrors();
        $this->assertSame('2348031234567', Setting::get(Contact::SETTING));

        auth()->logout();
        $this->get('/')->assertSee('href="https://wa.me/2348031234567?text=', false);

        $this->actingAs($admin)->put(route('admin.settings.update'), ['whatsapp_number' => '12'])
            ->assertSessionHasErrors('whatsapp_number');
    }

    public function test_env_number_is_used_when_no_setting_and_hidden_when_empty(): void
    {
        config(['services.whatsapp.number' => '+234 801 234 5678']);
        $this->get('/')->assertSee('href="https://wa.me/2348012345678?text=', false);

        config(['services.whatsapp.number' => '']);
        Contact::forget();
        $this->get('/')->assertDontSee('class="wa-chat"', false);
    }

    public function test_the_admin_console_does_not_show_the_button(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($admin)->get('/admin')->assertOk()->assertDontSee('class="wa-chat"', false);
    }
}
