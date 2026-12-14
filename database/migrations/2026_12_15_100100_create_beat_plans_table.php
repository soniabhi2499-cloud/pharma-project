<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // One plan per user per day; items are the contacts planned for that day, in visiting order.
        Schema::create('beat_plans', function (Blueprint $table) {
            $table->id();
            $table->foreignId('workspace_id')->constrained()->restrictOnDelete();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->date('plan_date');
            $table->foreignId('territory_id')->nullable()->constrained()->nullOnDelete();
            $table->string('notes', 500)->nullable();
            $table->timestamps();

            $table->unique(['workspace_id', 'user_id', 'plan_date']);
        });

        Schema::create('beat_plan_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('workspace_id')->constrained()->restrictOnDelete();
            $table->foreignId('beat_plan_id')->constrained()->cascadeOnDelete();
            $table->foreignId('doctor_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('customer_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('contact_type', 20);
            $table->unsignedSmallInteger('sequence');
            $table->string('status', 20)->default('planned');
            $table->foreignId('visit_id')->nullable()->constrained()->nullOnDelete();
            $table->date('rescheduled_to')->nullable();
            $table->string('remarks', 255)->nullable();
            $table->timestamps();

            $table->index(['beat_plan_id', 'sequence']);
            $table->index(['workspace_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('beat_plan_items');
        Schema::dropIfExists('beat_plans');
    }
};
