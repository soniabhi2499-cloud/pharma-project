<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Monthly targets per executive, or for the whole team when user_id is null.
        Schema::create('targets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('workspace_id')->constrained()->restrictOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->restrictOnDelete();
            $table->date('month'); // always the 1st of the month
            $table->decimal('order_value', 14, 2)->nullable();
            $table->decimal('collection_value', 14, 2)->nullable();
            $table->unsignedInteger('meetings')->nullable();
            $table->string('notes', 500)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            // MySQL allows several NULL user_ids here; the team target is kept unique in TargetService.
            $table->unique(['workspace_id', 'user_id', 'month']);
            $table->index(['workspace_id', 'month']);
        });

        Schema::create('target_products', function (Blueprint $table) {
            $table->id();
            $table->foreignId('target_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->constrained()->restrictOnDelete();
            $table->unsignedInteger('qty')->nullable();
            $table->decimal('value', 14, 2)->nullable();
            $table->timestamps();

            $table->unique(['target_id', 'product_id']);
        });

        Schema::table('workspaces', function (Blueprint $table) {
            $table->decimal('expense_km_rate', 6, 2)->nullable()->after('order_prefix');
        });

        Schema::create('expenses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('workspace_id')->constrained()->restrictOnDelete();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->date('expense_date');
            $table->string('category', 30);
            $table->string('description', 255)->nullable();
            $table->string('from_place', 120)->nullable();
            $table->string('to_place', 120)->nullable();
            $table->decimal('km', 7, 1)->nullable();
            $table->decimal('km_rate', 6, 2)->nullable(); // rate used when the amount was worked out from km
            $table->decimal('amount', 12, 2);
            $table->string('bill_path')->nullable();
            $table->string('bill_name', 190)->nullable();
            $table->string('status', 20)->default('pending'); // pending, approved, rejected
            $table->decimal('approved_amount', 12, 2)->nullable();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->string('review_note', 255)->nullable();
            $table->unsignedInteger('lock_version')->default(0);
            $table->timestamps();

            $table->index(['workspace_id', 'user_id', 'expense_date']);
            $table->index(['workspace_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('expenses');
        Schema::table('workspaces', fn (Blueprint $table) => $table->dropColumn('expense_km_rate'));
        Schema::dropIfExists('target_products');
        Schema::dropIfExists('targets');
    }
};
