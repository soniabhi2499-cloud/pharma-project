<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Daily call report: one row per meeting or attempted meeting with a doctor, stockist or chemist.
        Schema::create('visits', function (Blueprint $table) {
            $table->id();
            $table->foreignId('workspace_id')->constrained()->restrictOnDelete();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            // Exactly one of doctor_id / customer_id is set; contact_type is doctor, stockist or chemist.
            $table->foreignId('doctor_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('customer_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('contact_type', 20);
            $table->dateTime('visited_at');
            $table->string('purpose', 30);
            $table->string('outcome', 30);
            // False for attempts where the contact was not met; those are reported apart from meetings.
            $table->boolean('is_successful');
            $table->text('notes')->nullable();
            $table->date('next_follow_up_date')->nullable();
            $table->timestamp('follow_up_closed_at')->nullable();
            $table->foreignId('follow_up_closed_by_visit_id')->nullable()->constrained('visits')->nullOnDelete();
            $table->decimal('latitude', 10, 7)->nullable();
            $table->decimal('longitude', 10, 7)->nullable();
            $table->unsignedInteger('location_accuracy')->nullable()->comment('Metres');
            $table->timestamps();

            $table->index(['workspace_id', 'visited_at']);
            $table->index(['workspace_id', 'doctor_id', 'visited_at']);
            $table->index(['workspace_id', 'customer_id', 'visited_at']);
            $table->index(['workspace_id', 'next_follow_up_date']);
        });

        Schema::create('visit_products', function (Blueprint $table) {
            $table->id();
            $table->foreignId('visit_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->constrained()->restrictOnDelete();
            $table->unsignedInteger('samples_qty')->default(0);
            // Interest / demand indication only. It is not an order or a prescription.
            $table->string('interest', 10)->nullable();
            $table->unsignedInteger('demand_qty')->nullable()->comment('Indicative units per month');
            $table->timestamps();

            $table->unique(['visit_id', 'product_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('visit_products');
        Schema::dropIfExists('visits');
    }
};
