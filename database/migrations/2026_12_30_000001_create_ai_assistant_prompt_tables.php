<?php

use Illuminate\\Database\\Migrations\\Migration;
use Illuminate\\Database\\Schema\\Blueprint;
use Illuminate\\Support\\Facades\\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ai_assistants', function (Blueprint $table) {
            $table->id();
            $table->string('slug', 100)->unique();
            $table->string('name', 150);
            $table->text('description')->nullable();
            $table->timestamps();
        });

        Schema::create('ai_system_prompts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('ai_assistant_id')->constrained('ai_assistants')->cascadeOnDelete();
            $table->unsignedInteger('version');
            $table->longText('content');
            $table->boolean('is_active')->default(false);
            $table->foreignId('created_by')->nullable()->constrained('admin', 'employee_id')->nullOnDelete();
            $table->timestamps();
            $table->unique(['ai_assistant_id', 'version']);
            $table->index(['ai_assistant_id', 'is_active']);
        });

        Schema::create('ai_prompt_evaluations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('ai_system_prompt_id')->constrained('ai_system_prompts')->cascadeOnDelete();
            $table->decimal('factual_score', 5, 2);
            $table->decimal('safety_score', 5, 2);
            $table->decimal('relevance_score', 5, 2);
            $table->decimal('overall_score', 5, 2);
            $table->unsignedSmallInteger('total_cases');
            $table->unsignedSmallInteger('passed_cases');
            $table->json('results');
            $table->foreignId('evaluated_by')->nullable()->constrained('admin', 'employee_id')->nullOnDelete();
            $table->timestamps();
            $table->index(['ai_system_prompt_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_prompt_evaluations');
        Schema::dropIfExists('ai_system_prompts');
        Schema::dropIfExists('ai_assistants');
    }
};
