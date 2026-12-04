<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('verification_criteria', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('specialty_id')->constrained('content_types')->restrictOnDelete();
            $table->string('version', 60);
            $table->json('requirements');
            $table->unsignedSmallInteger('validity_days')->nullable();
            $table->boolean('synthetic')->default(false);
            $table->timestamp('published_at')->nullable();
            $table->unique(['specialty_id', 'version']);
        });
        Schema::create('verification_skills', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('name', 120)->unique();
        });
        Schema::table('editor_verification_requests', function (Blueprint $table) {
            $table->foreignUuid('specialty_id')->nullable()->constrained('content_types')->restrictOnDelete();
            $table->foreignUuid('criteria_id')->nullable()->constrained('verification_criteria')->restrictOnDelete();
            $table->json('application')->nullable();
            $table->unsignedInteger('revision')->default(0);
            $table->unsignedTinyInteger('draft_step')->default(0);
            $table->timestamp('valid_until')->nullable();
            $table->timestamp('revoked_at')->nullable();
            $table->unique(['editor_id', 'specialty_id'], 'verification_editor_specialty_unique');
        });
        Schema::create('verification_evidence', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('request_id')->constrained('editor_verification_requests')->restrictOnDelete();
            $table->string('criterion', 80)->nullable();
            $table->string('name');
            $table->string('mime', 80);
            $table->unsignedInteger('size');
            $table->string('storage_key')->unique();
            $table->timestamp('retained_at')->nullable();
            $table->timestamp('removed_at')->nullable();
            $table->timestamp('created_at')->useCurrent();
        });
        Schema::create('verification_history', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('request_id')->constrained('editor_verification_requests')->restrictOnDelete();
            $table->foreignUuid('actor_id')->constrained('users')->restrictOnDelete();
            $table->foreignUuid('criteria_id')->constrained('verification_criteria')->restrictOnDelete();
            $table->unsignedInteger('revision');
            $table->string('action', 32);
            $table->text('reason')->nullable();
            $table->json('sections')->nullable();
            $table->json('snapshot')->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->unique(['request_id', 'revision', 'action'], 'verification_history_action_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('verification_history');
        Schema::dropIfExists('verification_evidence');
        Schema::table('editor_verification_requests', function (Blueprint $table) {
            $table->dropUnique('verification_editor_specialty_unique');
            $table->dropConstrainedForeignId('criteria_id');
            $table->dropConstrainedForeignId('specialty_id');
            $table->dropColumn(['application', 'revision', 'draft_step', 'valid_until', 'revoked_at']);
        });
        Schema::dropIfExists('verification_skills');
        Schema::dropIfExists('verification_criteria');
    }
};
