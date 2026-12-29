<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const CATEGORIES = ['code_quality', 'support', 'documentation', 'installation', 'features', 'customisation', 'value', 'experience'];

    public function up(): void
    {
        Schema::table('reviews', function (Blueprint $table) {
            // Imported feedback has no account, and only a rating if the customer gave one.
            $table->unsignedBigInteger('customer_id')->nullable()->change();
            $table->unsignedTinyInteger('rating')->nullable()->change();
        });

        Schema::table('reviews', function (Blueprint $table) {
            $table->string('display_name', 80)->nullable();
            $table->string('avatar_path')->nullable();
            $table->string('country', 60)->nullable();
            $table->string('title', 150)->nullable();
            $table->string('product_version', 40)->nullable();
            foreach (self::CATEGORIES as $category) {
                $table->unsignedTinyInteger('rating_'.$category)->nullable();
            }
            $table->string('source', 20)->default('purchase');
            $table->boolean('is_verified')->default(false);
            $table->foreignId('license_id')->nullable()->constrained()->nullOnDelete();
            $table->text('original_body')->nullable();
            $table->char('fingerprint', 40)->nullable();
            $table->date('reviewed_on')->nullable();
            $table->unsignedInteger('helpful_count')->default(0);
            $table->unsignedInteger('open_reports_count')->default(0);
            $table->boolean('is_featured')->default(false);
            $table->string('flag_reason', 150)->nullable();
            $table->string('moderation_reason', 40)->nullable();
            $table->string('moderation_note', 500)->nullable();
            $table->foreignId('moderated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('moderated_at')->nullable();
            $table->timestamp('published_at')->nullable();
            $table->timestamp('edited_at')->nullable();
        });

        DB::table('reviews')->update(['published_at' => DB::raw('created_at')]);

        // A badge needs a paid order behind the licence, not just a licence.
        $paid = DB::table('licenses')->join('order_items', 'order_items.id', '=', 'licenses.order_item_id')
            ->join('orders', 'orders.id', '=', 'order_items.order_id')->where('orders.status', 'paid')
            ->whereNotNull('licenses.customer_id')->get(['licenses.id', 'licenses.product_id', 'licenses.customer_id']);
        foreach ($paid as $license) {
            DB::table('reviews')->where('product_id', $license->product_id)->where('customer_id', $license->customer_id)
                ->update(['is_verified' => true, 'license_id' => $license->id]);
        }
        DB::table('reviews')->where('is_verified', false)->update(['source' => 'licence']);

        $this->detachOlderDuplicates();

        Schema::table('reviews', function (Blueprint $table) {
            $table->unique(['product_id', 'customer_id']);
            $table->index(['product_id', 'status', 'published_at']);
            $table->index(['status', 'is_featured', 'published_at']);
            $table->index(['product_id', 'fingerprint']);
        });

        Schema::create('review_media', function (Blueprint $table) {
            $table->id();
            $table->foreignId('review_id')->constrained()->cascadeOnDelete();
            $table->string('path');
            $table->timestamps();
        });

        Schema::create('review_votes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('review_id')->constrained()->cascadeOnDelete();
            $table->char('voter', 64);
            $table->timestamp('created_at')->nullable();
            $table->unique(['review_id', 'voter']);
        });

        Schema::create('review_reports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('review_id')->constrained()->cascadeOnDelete();
            $table->char('reporter', 64);
            $table->string('reason', 30);
            $table->string('details', 500)->nullable();
            $table->timestamp('resolved_at')->nullable();
            $table->timestamps();
            $table->unique(['review_id', 'reporter']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('review_reports');
        Schema::dropIfExists('review_votes');
        Schema::dropIfExists('review_media');

        // The foreign key on product_id needs an index of its own before these go.
        if (! Schema::hasIndex('reviews', ['product_id'])) {
            Schema::table('reviews', fn (Blueprint $table) => $table->index('product_id'));
        }
        Schema::table('reviews', function (Blueprint $table) {
            $table->dropUnique(['product_id', 'customer_id']);
            $table->dropIndex(['product_id', 'status', 'published_at']);
            $table->dropIndex(['status', 'is_featured', 'published_at']);
            $table->dropIndex(['product_id', 'fingerprint']);
        });
        // customer_id and rating stay nullable: imported feedback cannot satisfy the old rule.
        Schema::table('reviews', function (Blueprint $table) {
            $table->dropConstrainedForeignId('license_id');
            $table->dropConstrainedForeignId('moderated_by');
            $table->dropColumn([
                'display_name', 'avatar_path', 'country', 'title', 'product_version', 'source', 'is_verified', 'original_body',
                'fingerprint', 'reviewed_on', 'helpful_count', 'open_reports_count', 'is_featured', 'flag_reason',
                'moderation_reason', 'moderation_note', 'moderated_at', 'published_at', 'edited_at',
                ...array_map(fn (string $category) => 'rating_'.$category, self::CATEGORIES),
            ]);
        });
    }

    /** Before, one customer could post several reviews of a script. The newest counts; older ones are kept, hidden. */
    private function detachOlderDuplicates(): void
    {
        $pairs = DB::table('reviews')->select('product_id', 'customer_id')->selectRaw('max(id) as newest')
            ->groupBy('product_id', 'customer_id')->havingRaw('count(*) > 1')->get();

        foreach ($pairs as $pair) {
            DB::table('reviews')->where('product_id', $pair->product_id)->where('customer_id', $pair->customer_id)
                ->where('id', '<', $pair->newest)
                ->update(['status' => 'rejected', 'moderation_reason' => 'duplicate', 'moderation_note' => 'Older review by customer #'.$pair->customer_id, 'customer_id' => null]);
        }
    }
};
