<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('workspaces', function (Blueprint $table) {
            $table->string('order_prefix', 10)->default('SO')->after('default_credit_days');
        });

        // Gap-free running numbers per workspace, document type and financial year (e.g. 26-27).
        Schema::create('document_sequences', function (Blueprint $table) {
            $table->id();
            $table->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $table->string('type', 30);
            $table->string('period', 10);
            $table->unsignedInteger('last_number')->default(0);
            $table->timestamps();

            $table->unique(['workspace_id', 'type', 'period']);
        });

        Schema::create('orders', function (Blueprint $table) {
            $table->id();
            $table->foreignId('workspace_id')->constrained()->restrictOnDelete();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            // Assigned when the order is confirmed; drafts have none.
            $table->string('order_number', 40)->nullable();
            $table->foreignId('customer_id')->constrained()->restrictOnDelete();
            // Optional references. A doctor reference records demand only; it is not a prescription or a sale.
            $table->foreignId('doctor_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('visit_id')->nullable()->constrained()->nullOnDelete();
            $table->date('order_date');
            $table->date('expected_dispatch_date')->nullable();
            $table->string('status', 30)->default('draft');
            $table->text('remarks')->nullable();

            // Totals are always recomputed on the server from the lines.
            $table->decimal('gross_total', 14, 2)->default(0);
            $table->decimal('discount_total', 14, 2)->default(0);
            $table->decimal('taxable_total', 14, 2)->default(0);
            $table->decimal('tax_total', 14, 2)->default(0);
            $table->decimal('grand_total', 14, 2)->default(0);
            $table->decimal('cancelled_total', 14, 2)->default(0);
            $table->decimal('net_total', 14, 2)->default(0);

            $table->timestamp('confirmed_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->timestamp('delivered_at')->nullable();
            $table->unsignedInteger('lock_version')->default(0);
            $table->timestamps();

            $table->unique(['workspace_id', 'order_number']);
            $table->index(['workspace_id', 'status']);
            $table->index(['workspace_id', 'customer_id', 'order_date']);
            $table->index(['workspace_id', 'order_date']);
        });

        Schema::create('order_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->constrained()->restrictOnDelete();
            $table->unsignedSmallInteger('sequence');
            // Snapshot of the product at booking, so later master changes never alter the order.
            $table->string('product_code', 30);
            $table->string('product_name', 150);
            $table->string('pack_size', 50)->nullable();
            $table->string('unit', 30);
            $table->decimal('mrp', 12, 2)->default(0);

            $table->unsignedInteger('qty');
            $table->unsignedInteger('free_qty')->default(0);
            $table->decimal('rate', 12, 2);
            $table->decimal('discount_percent', 5, 2)->default(0);
            $table->decimal('gross_amount', 14, 2);
            $table->decimal('discount_amount', 14, 2);
            $table->decimal('taxable_amount', 14, 2);
            $table->decimal('gst_rate', 5, 2);
            $table->decimal('tax_amount', 14, 2);
            $table->decimal('line_total', 14, 2);

            $table->unsignedInteger('cancelled_qty')->default(0);
            $table->unsignedInteger('cancelled_free_qty')->default(0);
            // Maintained by the dispatch module.
            $table->unsignedInteger('dispatched_qty')->default(0);
            $table->unsignedInteger('dispatched_free_qty')->default(0);
            $table->decimal('net_amount', 14, 2);
            $table->timestamps();

            $table->unique(['order_id', 'product_id']);
        });

        // Each cancellation of unfulfilled quantity is kept; line totals are never overwritten.
        Schema::create('order_line_cancellations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_line_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->unsignedInteger('qty');
            $table->unsignedInteger('free_qty')->default(0);
            $table->decimal('amount', 14, 2);
            $table->string('reason', 255);
            $table->timestamp('created_at')->useCurrent();
        });

        Schema::create('order_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('event', 40);
            $table->string('description', 500)->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['order_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('order_events');
        Schema::dropIfExists('order_line_cancellations');
        Schema::dropIfExists('order_lines');
        Schema::dropIfExists('orders');
        Schema::dropIfExists('document_sequences');
        Schema::table('workspaces', fn (Blueprint $table) => $table->dropColumn('order_prefix'));
    }
};
