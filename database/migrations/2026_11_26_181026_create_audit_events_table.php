<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The audit trail is append-only: rows are inserted and read, never updated
     * or deleted. That is why the table carries no `updated_at` and no soft
     * delete column — a row that can be edited is not evidence.
     */
    public function up(): void
    {
        Schema::create('audit_events', function (Blueprint $table) {
            $table->id();

            $table->string('event', 100);
            $table->string('subject_type');
            $table->unsignedBigInteger('subject_id');

            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();

            // Only the attributes that changed, not a snapshot of the whole row:
            // the log has to stay readable years after the schema has moved on.
            $table->json('before')->nullable();
            $table->json('after')->nullable();

            $table->uuid('request_id')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->string('user_agent', 255)->nullable();

            $table->timestamp('created_at')->useCurrent();

            $table->index(['subject_type', 'subject_id', 'created_at'], 'audit_subject_idx');
            $table->index(['actor_id', 'created_at'], 'audit_actor_idx');
            $table->index(['event', 'created_at'], 'audit_event_idx');
            $table->index('created_at', 'audit_created_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('audit_events');
    }
};
