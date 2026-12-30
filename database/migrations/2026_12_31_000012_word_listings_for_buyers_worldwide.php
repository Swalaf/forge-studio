<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /** Exact sentences in our own listings that spoke to one region only. Edited listings are left alone. */
    private const WORDING = [
        'It suits Nigerian and African merchants, agencies building stores for clients' => 'It suits merchants anywhere in the world, agencies building stores for clients',
        'Built for Africa, ready for the world. Paystack and Kora for local cards, bank transfer and USSD-friendly flows; Stripe for international customers; Naira (₦) out of the box, with any currency configurable.' => 'Sell in your own currency, wherever you are. Stripe for customers around the world, with Paystack and Kora for cards, bank transfer and USSD across Africa. The currency starts as Naira (₦) and you can change it to any other in the settings.',
        'Replies in English, Pidgin, Yoruba, Hausa, Igbo or whatever language the customer uses' => 'Replies in whatever language the customer uses, from English, Spanish, French and Arabic to Yoruba and Hausa',
    ];

    public function up(): void
    {
        $this->reword(self::WORDING);

        // This listing only repeated its name where the one-line summary goes.
        DB::table('products')->where('is_studio_original', true)->where('title', 'swiftcart')->where('tagline', 'swiftcart')
            ->update(['tagline' => 'Your own online store for physical and digital products, with no monthly platform fee.']);
    }

    public function down(): void
    {
        $this->reword(array_flip(self::WORDING));
    }

    /**
     * @param  array<string, string>  $wording
     */
    private function reword(array $wording): void
    {
        foreach (DB::table('products')->where('is_studio_original', true)->whereNotNull('description')->get(['id', 'description']) as $product) {
            $description = strtr($product->description, $wording);

            if ($description !== $product->description) {
                DB::table('products')->where('id', $product->id)->update(['description' => $description]);
            }
        }
    }
};
