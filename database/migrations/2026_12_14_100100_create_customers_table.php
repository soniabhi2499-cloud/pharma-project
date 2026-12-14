<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Purchasing parties: stockists and chemists. Orders, invoices and payments are booked against these.
        Schema::create('customers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('workspace_id')->constrained()->restrictOnDelete();
            $table->string('code', 30);
            $table->string('type', 20);
            $table->string('firm_name', 150);
            $table->string('contact_person', 120)->nullable();
            $table->string('phone', 20)->nullable();
            $table->string('alt_phone', 20)->nullable();
            $table->string('email', 190)->nullable();
            $table->string('address')->nullable();
            $table->string('city', 100)->nullable();
            $table->string('pincode', 10)->nullable();
            $table->foreignId('territory_id')->nullable()->constrained()->nullOnDelete();
            $table->string('gstin', 15)->nullable();
            $table->string('drug_licence_no', 100)->nullable();
            $table->unsignedSmallInteger('credit_days')->default(30);
            $table->text('notes')->nullable();
            $table->timestamp('last_visit_at')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['workspace_id', 'code']);
            $table->index(['workspace_id', 'type', 'is_active']);
            $table->index(['workspace_id', 'firm_name']);
            $table->index(['workspace_id', 'territory_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('customers');
    }
};
