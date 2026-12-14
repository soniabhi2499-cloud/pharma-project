<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 4: dispatches, delivery, invoice tracking, returns and credit notes.
 *
 * Records are never deleted or overwritten: a wrong dispatch, invoice, return or credit note is
 * reversed/cancelled with a reason, and the counters it changed are put back.
 */
return new class extends Migration
{
    public function up(): void
    {
        // Running quantities on each order line, maintained by the services.
        Schema::table('order_lines', function (Blueprint $table) {
            $table->unsignedInteger('billed_qty')->default(0)->after('dispatched_free_qty');
            $table->unsignedInteger('billed_free_qty')->default(0)->after('billed_qty');
            $table->unsignedInteger('returned_qty')->default(0)->after('billed_free_qty');
            $table->unsignedInteger('returned_free_qty')->default(0)->after('returned_qty');
            // Returned quantity the customer will get again: it is pending dispatch once more.
            $table->unsignedInteger('replacement_qty')->default(0)->after('returned_free_qty');
            $table->unsignedInteger('replacement_free_qty')->default(0)->after('replacement_qty');
        });

        Schema::create('dispatches', function (Blueprint $table) {
            $table->id();
            $table->foreignId('workspace_id')->constrained()->restrictOnDelete();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->string('dispatch_number', 40);
            $table->foreignId('order_id')->constrained()->restrictOnDelete();
            $table->foreignId('customer_id')->constrained()->restrictOnDelete();
            $table->date('dispatch_date');
            $table->string('reference', 100)->nullable(); // challan / LR / gate pass no.
            $table->string('transporter', 150)->nullable();
            $table->string('tracking_number', 100)->nullable();
            $table->date('expected_delivery_date')->nullable();
            $table->decimal('value', 14, 2)->default(0);
            $table->string('status', 20)->default('in_transit'); // in_transit, delivered, reversed
            $table->date('delivered_on')->nullable();
            $table->string('delivery_remarks', 500)->nullable();
            $table->timestamp('reversed_at')->nullable();
            $table->string('reversal_reason', 255)->nullable();
            $table->text('remarks')->nullable();
            $table->unsignedInteger('lock_version')->default(0);
            $table->timestamps();

            $table->unique(['workspace_id', 'dispatch_number']);
            $table->index(['workspace_id', 'dispatch_date']);
            $table->index(['workspace_id', 'status']);
        });

        Schema::create('dispatch_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('dispatch_id')->constrained()->cascadeOnDelete();
            $table->foreignId('order_line_id')->constrained()->restrictOnDelete();
            $table->unsignedInteger('qty')->default(0);
            $table->unsignedInteger('free_qty')->default(0);
            $table->decimal('amount', 14, 2)->default(0);
            $table->timestamps();

            $table->unique(['dispatch_id', 'order_line_id']);
        });

        // A tracking record of the company's invoice, not a statutory invoice generator.
        Schema::create('invoices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('workspace_id')->constrained()->restrictOnDelete();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->string('invoice_number', 50);
            $table->foreignId('customer_id')->constrained()->restrictOnDelete();
            $table->foreignId('order_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('dispatch_id')->nullable()->constrained()->restrictOnDelete();
            $table->date('invoice_date');
            $table->unsignedSmallInteger('credit_days')->default(0);
            $table->date('due_date');
            $table->decimal('gross_total', 14, 2)->default(0);
            $table->decimal('discount_total', 14, 2)->default(0);
            $table->decimal('taxable_total', 14, 2)->default(0);
            $table->decimal('tax_total', 14, 2)->default(0);
            $table->decimal('round_off', 8, 2)->default(0);
            $table->decimal('total', 14, 2)->default(0);
            // Confirmed credit notes and (Phase 5) payment allocations reduce the balance.
            $table->decimal('credited_amount', 14, 2)->default(0);
            $table->decimal('paid_amount', 14, 2)->default(0);
            $table->decimal('balance', 14, 2)->default(0);
            $table->string('status', 20)->default('active'); // active, cancelled
            $table->timestamp('cancelled_at')->nullable();
            $table->string('cancel_reason', 255)->nullable();
            $table->text('remarks')->nullable();
            $table->unsignedInteger('lock_version')->default(0);
            $table->timestamps();

            // Duplicate numbers are refused among active invoices (a cancelled number may be re-entered).
            $table->index(['workspace_id', 'invoice_number']);
            $table->index(['workspace_id', 'customer_id', 'invoice_date']);
            $table->index(['workspace_id', 'status', 'due_date']);
        });

        Schema::create('invoice_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('invoice_id')->constrained()->cascadeOnDelete();
            $table->foreignId('order_line_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('product_id')->constrained()->restrictOnDelete();
            $table->unsignedSmallInteger('sequence');
            $table->string('product_code', 30);
            $table->string('product_name', 150);
            $table->string('pack_size', 50)->nullable();
            $table->string('unit', 30);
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
            $table->unsignedInteger('returned_qty')->default(0);
            $table->unsignedInteger('returned_free_qty')->default(0);
            $table->timestamps();

            $table->unique(['invoice_id', 'product_id']);
        });

        Schema::create('sales_returns', function (Blueprint $table) {
            $table->id();
            $table->foreignId('workspace_id')->constrained()->restrictOnDelete();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->string('return_number', 40);
            $table->foreignId('customer_id')->constrained()->restrictOnDelete();
            $table->foreignId('invoice_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('order_id')->nullable()->constrained()->restrictOnDelete();
            $table->date('return_date');
            $table->string('reason', 30);
            $table->boolean('replacement')->default(false);
            $table->decimal('value', 14, 2)->default(0);
            $table->string('status', 20)->default('active'); // active, cancelled
            $table->timestamp('cancelled_at')->nullable();
            $table->string('cancel_reason', 255)->nullable();
            $table->text('remarks')->nullable();
            $table->timestamps();

            $table->unique(['workspace_id', 'return_number']);
            $table->index(['workspace_id', 'return_date']);
        });

        Schema::create('sales_return_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('sales_return_id')->constrained()->cascadeOnDelete();
            $table->foreignId('invoice_line_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('order_line_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('product_id')->constrained()->restrictOnDelete();
            $table->string('product_name', 150);
            $table->string('product_code', 30);
            $table->unsignedInteger('qty')->default(0);
            $table->unsignedInteger('free_qty')->default(0);
            $table->decimal('rate', 12, 2);
            $table->decimal('amount', 14, 2)->default(0);
            $table->timestamps();
        });

        // The company's credit note. It reduces the invoice balance only once confirmed.
        Schema::create('credit_notes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('workspace_id')->constrained()->restrictOnDelete();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->string('credit_note_number', 50);
            $table->foreignId('customer_id')->constrained()->restrictOnDelete();
            $table->foreignId('invoice_id')->constrained()->restrictOnDelete();
            $table->foreignId('sales_return_id')->nullable()->constrained()->restrictOnDelete();
            $table->date('credit_date');
            $table->decimal('amount', 14, 2);
            $table->string('reason', 255);
            $table->string('status', 20)->default('pending'); // pending, confirmed, cancelled
            $table->timestamp('confirmed_at')->nullable();
            $table->foreignId('confirmed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('cancelled_at')->nullable();
            $table->string('cancel_reason', 255)->nullable();
            $table->unsignedInteger('lock_version')->default(0);
            $table->timestamps();

            $table->index(['workspace_id', 'credit_note_number']);
            $table->index(['workspace_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('credit_notes');
        Schema::dropIfExists('sales_return_lines');
        Schema::dropIfExists('sales_returns');
        Schema::dropIfExists('invoice_lines');
        Schema::dropIfExists('invoices');
        Schema::dropIfExists('dispatch_lines');
        Schema::dropIfExists('dispatches');
        Schema::table('order_lines', fn (Blueprint $table) => $table->dropColumn([
            'billed_qty', 'billed_free_qty', 'returned_qty', 'returned_free_qty', 'replacement_qty', 'replacement_free_qty',
        ]));
    }
};
