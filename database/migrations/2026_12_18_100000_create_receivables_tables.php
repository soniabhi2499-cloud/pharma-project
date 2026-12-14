<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 5: receipts (payment collection), their allocation to invoices, and opening dues.
 *
 * Receipts are never deleted or edited: a wrong receipt is reversed with a reason. Allocations stay on
 * record after a reversal; the receipt's status says whether they still count.
 */
return new class extends Migration
{
    public function up(): void
    {
        // Opening dues are recorded as individual "opening" invoices: no lines, only the amount still owed.
        Schema::table('invoices', function (Blueprint $table) {
            $table->boolean('is_opening')->default(false)->after('dispatch_id');
        });

        Schema::create('receipts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('workspace_id')->constrained()->restrictOnDelete();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->string('receipt_number', 40);
            $table->foreignId('customer_id')->constrained()->restrictOnDelete();
            $table->date('receipt_date');
            $table->decimal('amount', 14, 2);
            $table->string('mode', 20); // cash, upi, bank_transfer, cheque
            $table->string('reference', 100)->nullable(); // UTR / cheque no. / UPI ref
            $table->date('instrument_date')->nullable(); // cheque date
            $table->string('bank', 100)->nullable();
            $table->text('notes')->nullable();
            $table->decimal('allocated_amount', 14, 2)->default(0);
            $table->decimal('unallocated_amount', 14, 2)->default(0);
            $table->string('status', 20)->default('active'); // active, reversed
            $table->timestamp('reversed_at')->nullable();
            $table->string('reversal_reason', 255)->nullable();
            // One key per opened form, so a double-submitted form records a single receipt.
            $table->string('idempotency_key', 64)->nullable();
            $table->unsignedInteger('lock_version')->default(0);
            $table->timestamps();

            $table->unique(['workspace_id', 'receipt_number']);
            $table->unique(['workspace_id', 'idempotency_key']);
            $table->index(['workspace_id', 'customer_id', 'receipt_date']);
            $table->index(['workspace_id', 'receipt_date']);
        });

        Schema::create('receipt_allocations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('receipt_id')->constrained()->restrictOnDelete();
            $table->foreignId('invoice_id')->constrained()->restrictOnDelete();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->decimal('amount', 14, 2);
            // The receipt date for allocations made with the receipt; the day of allocation for advances applied later.
            $table->date('allocated_on');
            $table->timestamp('created_at')->useCurrent();

            $table->index(['invoice_id', 'allocated_on']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('receipt_allocations');
        Schema::dropIfExists('receipts');
        Schema::table('invoices', fn (Blueprint $table) => $table->dropColumn('is_opening'));
    }
};
