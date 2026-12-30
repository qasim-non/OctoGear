<?php

namespace App\\Models;

use Illuminate\\Database\\Eloquent\\Model;
use Illuminate\\Database\\Eloquent\\Relations\\BelongsTo;

class AiPromptEvaluation extends Model
{
    protected $fillable = [
        'ai_system_prompt_id', 'factual_score', 'safety_score', 'relevance_score',
        'overall_score', 'total_cases', 'passed_cases', 'results', 'evaluated_by',
    ];

    protected function casts(): array
    {
        return ['results' => 'array'];
    }

    public function prompt(): BelongsTo
    {
        return $this->belongsTo(AiSystemPrompt::class, 'ai_system_prompt_id');
    }
}
