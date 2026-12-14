<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('doctors', function (Blueprint $table) {
            $table->id();
            $table->foreignId('workspace_id')->constrained()->restrictOnDelete();
            $table->string('code', 30);
            $table->string('name', 120);
            $table->string('speciality', 100)->nullable();
            $table->string('qualification', 100)->nullable();
            $table->string('clinic_name', 150)->nullable();
            $table->string('phone', 20)->nullable();
            $table->string('email', 190)->nullable();
            $table->string('address')->nullable();
            $table->string('city', 100)->nullable();
            $table->string('pincode', 10)->nullable();
            $table->foreignId('territory_id')->nullable()->constrained()->nullOnDelete();
            $table->char('category', 1)->nullable();
            $table->unsignedTinyInteger('visit_frequency')->nullable()->comment('Planned visits per month');
            $table->json('visiting_days')->nullable();
            $table->time('visit_time_from')->nullable();
            $table->time('visit_time_to')->nullable();
            $table->foreignId('preferred_stockist_id')->nullable()->constrained('customers')->nullOnDelete();
            $table->text('notes')->nullable();
            // Maintained by the visits module.
            $table->timestamp('last_visit_at')->nullable();
            $table->date('next_visit_date')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['workspace_id', 'code']);
            $table->index(['workspace_id', 'name']);
            $table->index(['workspace_id', 'territory_id']);
            $table->index(['workspace_id', 'next_visit_date']);
        });

        Schema::create('doctor_product', function (Blueprint $table) {
            $table->id();
            $table->foreignId('doctor_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->timestamps();

            $table->unique(['doctor_id', 'product_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('doctor_product');
        Schema::dropIfExists('doctors');
    }
};
