<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 6: follow-up tasks. System tasks are created by the follow-up engine from visits, orders,
 * dispatches and invoices; custom tasks are created by users. dedupe_key stops the engine from raising
 * the same reminder twice for the same source and due date.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tasks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('workspace_id')->constrained()->restrictOnDelete();
            $table->string('type', 30); // visit_due, dispatch_followup, collection_followup, custom
            $table->string('title', 200);
            $table->text('notes')->nullable();
            // Who should act. Null = anyone in the team.
            $table->foreignId('assigned_to')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete(); // null = follow-up engine
            $table->nullableMorphs('source'); // doctor, customer, order, dispatch, invoice
            $table->date('due_date');
            // The day the task shows up as due: the due date, or the snooze date.
            $table->date('remind_on');
            $table->string('status', 20)->default('open'); // open, snoozed, completed, cancelled
            $table->timestamp('completed_at')->nullable();
            $table->foreignId('completed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('resolution', 255)->nullable();
            $table->string('dedupe_key', 120)->nullable();
            $table->timestamps();

            $table->unique(['workspace_id', 'dedupe_key']);
            $table->index(['workspace_id', 'status', 'remind_on']);
            $table->index(['workspace_id', 'assigned_to', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tasks');
    }
};
