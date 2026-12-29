<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\Review;
use App\Models\ReviewImport;
use App\Models\ReviewImportRow;
use App\Models\Ticket;
use App\Models\User;
use App\Services\Reviews\Import\FeedbackAssistant;
use App\Services\Reviews\Import\FeedbackReader;
use App\Services\Reviews\Import\WhatsAppParser;
use App\Services\Reviews\Import\YouTubeComments;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;
use ZipArchive;

class ReviewImportTest extends TestCase
{
    use RefreshDatabase;

    private Product $desk;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        config(['services.gemini.key' => null, 'services.openrouter.key' => null]);
        $author = User::factory()->create(['role' => 'author']);
        foreach (['SwiftDesk', 'SwiftCart'] as $title) {
            $product = Product::create(['author_id' => $author->id, 'title' => $title, 'slug' => strtolower($title), 'price_cents' => 1500, 'status' => 'live']);
            $title === 'SwiftDesk' && $this->desk = $product;
        }
        $this->actingAs(User::factory()->create(['role' => 'admin']));
    }

    private function import(array $data): ReviewImport
    {
        $this->post(route('admin.review-imports.store'), $data)->assertSessionHasNoErrors()->assertRedirect();

        return ReviewImport::latest('id')->first();
    }

    public function test_ratings_are_taken_only_when_the_customer_gave_one(): void
    {
        $cases = [
            'Great script, 5/5' => 5, 'I give it 4 out of 5' => 4, 'five stars from me' => 5, '⭐⭐⭐ okay' => 3, '1 star, it broke' => 1, '★★★★☆' => 4,
            'Excellent, best script ever!' => null, 'I would give 5 stars if it had an app' => null, '4.5 stars' => null, '9/10' => null,
            'Paid on 5/5/2024' => null, 'between 4-5 stars' => null, 'not even 1 star' => null, '3/5 for support, 5/5 for code' => null, 'I bought 5 licences' => null,
        ];
        foreach ($cases as $text => $expected) {
            $this->assertSame($expected, FeedbackReader::rating($text), $text);
        }
        $this->assertSame([5, 4, null, null, null], array_map(FeedbackReader::ratingCell(...), ['5', '4.0', '4.5', '9', '']));
    }

    public function test_a_csv_is_previewed_then_published_without_a_verified_badge_or_private_details(): void
    {
        $csv = "Review;Name;Email;Product;Rating;Date\n"
            ."Swift Desk saved us hours, call me on +234 803 123 4567;Ada Obi;ada@example.com;;5;2024-05-31\n"
            ."Setup was hard and slow;Musa Bello;;SwiftCart;;03/04/2024\n"
            ."Setup was hard and slow!;Musa Bello;;SwiftCart;;\n"
            ."Nice work;;;;7;\n";
        $import = $this->import(['source' => 'csv', 'file' => UploadedFile::fake()->createWithContent('old.csv', $csv)]);

        $rows = $import->rows()->orderBy('id')->get();
        $this->assertSame(['waiting', 'waiting', 'skipped', 'waiting'], $rows->pluck('status')->all());
        $this->assertSame([5, null, null, null], $rows->pluck('rating')->all());
        $this->assertSame([$this->desk->id, 'SwiftDesk'], [$rows[0]->product_id, $rows[0]->product->title]);
        $this->assertSame('Swift Desk saved us hours, call me on [number]', $rows[0]->body);
        // 3 April or 4 March: unclear dates are left out.
        $this->assertSame(['2024-05-31', null], [$rows[0]->reviewed_on->toDateString(), $rows[1]->reviewed_on]);
        $this->assertDatabaseCount('reviews', 0);
        $this->assertStringNotContainsString('Ada', (string) DB::table('review_import_rows')->value('author_name'));
        $this->get(route('admin.review-imports.show', $import))->assertOk()->assertSee('Needs a script')->assertSee('+234 803 123 4567');

        $this->post(route('admin.review-imports.bulk', $import), ['action' => 'publish_all'])->assertSessionHasErrors('permission');
        $this->post(route('admin.review-imports.bulk', $import), ['action' => 'publish_all', 'names' => 'initials', 'permission' => 1])->assertSessionHas('status', '2 published.');
        $this->post(route('admin.review-imports.bulk', $import), ['action' => 'publish_all', 'permission' => 1]);

        $this->assertDatabaseCount('reviews', 2);
        $review = Review::where('product_id', $this->desk->id)->sole();
        $this->assertSame(['csv', false, 'A. O.', 5], [$review->source, $review->is_verified, $review->display_name, $review->rating]);
        $this->assertSame([1, '5.00'], [$this->desk->refresh()->rating_count, $this->desk->rating_avg]);
        auth()->logout();
        $this->get(route('market.show', $this->desk))->assertSee('Earlier customer feedback')->assertDontSee('Verified purchase')->assertDontSee('803 123')->assertDontSee('ada@example.com')->assertDontSee('Obi');
    }

    public function test_importing_the_same_file_again_adds_no_duplicates(): void
    {
        $file = fn () => UploadedFile::fake()->createWithContent('a.csv', "review,product\nWorks great for our team,SwiftDesk\n");
        $this->import(['source' => 'csv', 'file' => $file()]);
        $again = $this->import(['source' => 'csv', 'file' => $file()]);

        $this->assertSame(['skipped', 'Already in another import'], [$again->rows()->sole()->status, $again->rows()->sole()->duplicate_note]);
    }

    public function test_an_excel_file_is_read_with_its_dates(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'x');
        $zip = new ZipArchive;
        $zip->open($path, ZipArchive::OVERWRITE | ZipArchive::CREATE);
        $ns = 'xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"';
        $zip->addFromString('xl/sharedStrings.xml', "<sst $ns><si><t>Review</t></si><si><t>Stars</t></si><si><t>Date</t></si><si><r><t>SwiftDesk is </t></r><r><t>solid</t></r></si></sst>");
        $zip->addFromString('xl/styles.xml', "<styleSheet $ns><cellXfs><xf numFmtId=\"0\"/><xf numFmtId=\"14\"/></cellXfs></styleSheet>");
        $zip->addFromString('xl/worksheets/sheet1.xml', "<worksheet $ns><sheetData><row><c r=\"A1\" t=\"s\"><v>0</v></c><c r=\"B1\" t=\"s\"><v>1</v></c><c r=\"D1\" t=\"s\"><v>2</v></c></row><row><c r=\"A2\" t=\"s\"><v>3</v></c><c r=\"B2\"><v>4</v></c><c r=\"D2\" s=\"1\"><v>45443</v></c></row></sheetData></worksheet>");
        $zip->close();

        $row = $this->import(['source' => 'csv', 'file' => new UploadedFile($path, 'old.xlsx', null, null, true)])->rows()->sole();
        $this->assertSame(['SwiftDesk is solid', 4, '2024-05-31', $this->desk->id], [$row->body, $row->rating, $row->reviewed_on->toDateString(), $row->product_id]);

        $this->post(route('admin.review-imports.store'), ['source' => 'csv', 'file' => UploadedFile::fake()->createWithContent('evil.php', '<?php')])->assertSessionHasErrors('file');
        $bad = $this->import(['source' => 'csv', 'file' => UploadedFile::fake()->createWithContent('a.csv', "colour,size\nred,5\n")]);
        $this->assertSame('failed', $bad->status);
        $this->get(route('admin.review-imports.show', $bad))->assertSee('Name one column');
    }

    public function test_whatsapp_chats_from_android_and_iphone_are_read(): void
    {
        $android = "31/05/2024, 14:05 - Messages and calls are end-to-end encrypted. No one can read them.\n31/05/2024, 14:06 - Ada Obi: The SwiftDesk script works great\n31/05/2024, 14:07 - Ada Obi: thank you so much\nreally\n31/05/2024, 14:08 - Swalaf: You are welcome, great to hear\n01/06/2024, 9:15 pm - +234 803 123 4567: <Media omitted>\n01/06/2024, 9:16 pm - +234 803 123 4567: how much is it?\n01/06/2024, 9:17 pm - Ada joined\n";
        $messages = WhatsAppParser::messages($android, ['swalaf']);
        $this->assertCount(2, $messages);
        $this->assertSame(['author' => 'Ada Obi', 'date' => '2024-05-31', 'text' => "The SwiftDesk script works great\nthank you so much\nreally"], $messages[0]);

        $iphone = "\u{200E}[5/31/24, 2:05:10\u{202F}PM] Musa: Very bad support: nobody answered\n";
        $this->assertSame([['author' => 'Musa', 'date' => '2024-05-31', 'text' => 'Very bad support: nobody answered']], WhatsAppParser::messages($iphone));

        $import = $this->import(['source' => 'whatsapp', 'own_names' => 'Swalaf', 'file' => UploadedFile::fake()->createWithContent('chat.txt', $android)]);
        $this->assertSame([1, 1], [$import->rows()->count(), $import->skipped_count]);
        $this->assertSame([null, $this->desk->id], [$import->rows()->sole()->rating, $import->rows()->sole()->product_id]);
    }

    public function test_youtube_comments_are_read_from_a_paste_and_by_link(): void
    {
        $pasted = "@musa-b\n2 months ago (edited)\nThis script is awesome\nthanks sir\n\n12\n\nReply\n\n@ada.o\n1 year ago\nIt does not work for me\nReply\n1 reply\n";
        $this->assertSame([['author' => '@musa-b', 'text' => "This script is awesome\nthanks sir"], ['author' => '@ada.o', 'text' => 'It does not work for me']], YouTubeComments::pasted($pasted));

        config(['services.youtube.key' => 'k']);
        Http::preventStrayRequests();
        Http::fake(['www.googleapis.com/*' => Http::response(['items' => [['snippet' => ['topLevelComment' => ['id' => 'c1', 'snippet' => ['textOriginal' => 'SwiftCart is great, 5 stars', 'authorDisplayName' => '@musa', 'publishedAt' => '2024-05-31T10:00:00Z']]]]]])]);
        $row = $this->import(['source' => 'youtube', 'link' => 'https://youtu.be/abcdefghijk'])->rows()->sole();
        $this->assertSame([5, '2024-05-31', 'https://www.youtube.com/watch?v=abcdefghijk&lc=c1'], [$row->rating, $row->reviewed_on->toDateString(), $row->contact]);
    }

    public function test_support_tickets_give_only_the_customers_opinions(): void
    {
        $customer = User::factory()->create(['role' => 'customer', 'name' => 'Ada Obi']);
        $ticket = Ticket::create(['opener_id' => $customer->id, 'product_id' => $this->desk->id, 'subject' => 'Help', 'priority' => 'normal', 'status' => 'open']);
        $ticket->messages()->create(['author_id' => $customer->id, 'body' => 'How do I change the logo?']);
        $ticket->messages()->create(['author_id' => auth()->id(), 'body' => 'Glad it works great now']);
        $ticket->messages()->create(['author_id' => $customer->id, 'body' => 'Thank you Forge, the support is excellent']);

        $this->assertSame('Thank you Forge, the support is excellent', $this->import(['source' => 'support'])->rows()->sole()->body);
    }

    public function test_a_rating_added_by_hand_must_be_confirmed(): void
    {
        $import = $this->import(['source' => 'manual', 'review_text' => 'Good script for my shop', 'author' => 'Musa']);
        $row = $import->rows()->sole();
        $form = ['body' => $row->body, 'status' => 'waiting', 'product_id' => $this->desk->id, 'rating' => 5];

        $this->put(route('admin.review-imports.rows.update', [$import, $row]), $form)->assertSessionHasErrors('rating_confirmed');
        $this->put(route('admin.review-imports.rows.update', [$import, $row]), $form + ['rating_confirmed' => 1])->assertSessionHasNoErrors();
        $this->assertSame([5, 'Good script for my shop'], [$row->refresh()->rating, $row->source_text]);
    }

    public function test_ai_sees_no_private_details_and_cannot_change_the_meaning_or_add_ratings(): void
    {
        config(['services.gemini.key' => 'g', 'services.openrouter.key' => 'o', 'services.openrouter.model' => 'some/model']);
        Http::preventStrayRequests();
        Http::fake([
            'generativelanguage.googleapis.com/*' => Http::response([], 429),
            'openrouter.ai/*' => function ($request) {
                $ids = array_column(json_decode($request['messages'][1]['content'], true)['messages'], 'id');

                return Http::response(['choices' => [['message' => ['content' => json_encode(['results' => [
                    ['id' => $ids[0], 'is_feedback' => true, 'corrected' => 'The desk script is very good, thanks.', 'product' => 'SwiftDesk', 'rating' => 5],
                    ['id' => $ids[1], 'is_feedback' => true, 'corrected' => 'It does work on my server', 'product' => ''],
                    ['id' => $ids[2], 'is_feedback' => false, 'corrected' => '', 'product' => ''],
                ]])]]]]);
            },
        ]);
        $csv = "Review,Name\n\"The desk scrpt is very good, thanks\",Ada Obi\n\"It does not work on my server\",Musa\n\"Hello Musa call 08031234567 or a@b.com\",Musa Bello\n";
        $rows = $this->import(['source' => 'csv', 'use_ai' => 1, 'file' => UploadedFile::fake()->createWithContent('a.csv', $csv)])->rows()->orderBy('id')->get();

        $this->assertSame(['The desk script is very good, thanks.', 'It does not work on my server'], [$rows[0]->body, $rows[1]->body]);
        $this->assertSame([null, $this->desk->id, 'skipped'], [$rows[0]->rating, $rows[0]->product_id, $rows[2]->status]);
        Http::assertSent(fn ($request) => ! str_contains($request->body(), '08031234567') && ! str_contains($request->body(), 'a@b.com') && ! str_contains($request->body(), 'Musa') && ! str_contains($request->body(), 'Obi'));
        Http::assertSent(fn ($request) => str_contains($request->url(), 'openrouter') && $request['provider']['data_collection'] === 'deny');
    }

    public function test_a_failing_ai_service_leaves_the_rows_for_a_person(): void
    {
        $this->assertFalse(FeedbackAssistant::isConfigured());
        $this->assertFalse(FeedbackAssistant::sameMeaning('I waited 3 days', 'I waited 2 days'));
        $this->assertTrue(FeedbackAssistant::sameMeaning('it dont work well', "It doesn't work well."));
        $this->import(['source' => 'csv', 'use_ai' => 1, 'file' => UploadedFile::fake()->createWithContent('a.csv', "review\nWorks great for our team\n")]);
        $this->assertSame('waiting', ReviewImportRow::sole()->status);
    }
}
