<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Master rates are defaults only: orders copy them onto their lines, so later rate changes never alter history.
        Schema::create('products', function (Blueprint $table) {
            $table->id();
            $table->foreignId('workspace_id')->constrained()->restrictOnDelete();
            $table->string('code', 30);
            $table->string('name', 150);
            $table->string('composition')->nullable();
            $table->string('category', 100)->nullable();
            $table->string('pack_size', 50)->nullable();
            $table->string('unit', 30);
            $table->string('hsn_code', 10)->nullable();
            $table->decimal('mrp', 12, 2)->default(0);
            $table->decimal('stockist_rate', 12, 2)->default(0);
            $table->decimal('retailer_rate', 12, 2)->default(0);
            $table->decimal('gst_rate', 5, 2)->default(0);
            $table->string('scheme', 100)->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['workspace_id', 'code']);
            $table->index(['workspace_id', 'name']);
            $table->index(['workspace_id', 'category']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('products');
    }
};
