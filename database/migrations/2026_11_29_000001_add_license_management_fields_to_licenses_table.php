<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('licenses', function (Blueprint $table) {
            // Licences can now be issued manually by the seller, without an order or a buyer account.
            $table->foreignId('order_item_id')->nullable()->change();
            $table->foreignId('customer_id')->nullable()->change();

            $table->string('licensee_name')->nullable()->after('customer_id');
            $table->string('licensee_email')->nullable()->after('licensee_name');
            $table->string('purchase_reference')->nullable()->after('licensee_email');

            $table->string('term')->default('lifetime')->after('license_type'); // lifetime | annual | monthly | custom
            $table->timestamp('expires_at')->nullable()->after('term');
            $table->unsignedInteger('max_activations')->nullable()->default(1)->after('expires_at'); // null = unlimited
            $table->unsignedSmallInteger('grace_days')->default(7)->after('max_activations');
            $table->boolean('allow_reactivation')->default(true)->after('grace_days');
            $table->boolean('updates_access')->default(true)->after('allow_reactivation');

            $table->timestamp('suspended_at')->nullable()->after('status');
            $table->string('suspension_reason')->nullable()->after('suspended_at');
            $table->timestamp('revoked_at')->nullable()->after('suspension_reason');
            $table->string('revocation_reason')->nullable()->after('revoked_at');
            $table->text('notes')->nullable()->after('revocation_reason');

            $table->index('status');
            $table->index('licensee_email');
        });

        Schema::create('license_activations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('license_id')->constrained()->cascadeOnDelete();
            $table->string('domain');
            $table->string('instance_id', 100)->nullable();
            $table->string('token_hash', 64)->unique();
            $table->boolean('is_development')->default(false);
            $table->string('ip_address', 45)->nullable();
            $table->string('user_agent')->nullable();
            $table->string('product_version', 40)->nullable();
            $table->timestamp('activated_at');
            $table->timestamp('last_checked_at')->nullable();
            $table->timestamp('deactivated_at')->nullable();
            $table->string('deactivation_reason')->nullable();
            $table->timestamps();

            $table->index(['license_id', 'deactivated_at']);
            $table->index(['license_id', 'domain']);
        });

        Schema::create('license_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('license_id')->constrained()->cascadeOnDelete();
            $table->foreignId('license_activation_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('event', 60);
            $table->string('domain')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->json('meta')->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['license_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('license_events');
        Schema::dropIfExists('license_activations');

        Schema::table('licenses', function (Blueprint $table) {
            $table->dropIndex(['status']);
            $table->dropIndex(['licensee_email']);
            $table->dropColumn([
                'licensee_name', 'licensee_email', 'purchase_reference', 'term', 'expires_at',
                'max_activations', 'grace_days', 'allow_reactivation', 'updates_access',
                'suspended_at', 'suspension_reason', 'revoked_at', 'revocation_reason', 'notes',
            ]);
        });
    }
};
