<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class AiSystemPrompt extends Model
{
    protected $fillable = ['ai_assistant_id', 'version', 'content', 'is_active', 'created_by'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    public function assistant(): BelongsTo
    {
        return $this->belongsTo(AiAssistant::class, 'ai_assistant_id');
    }

    public function evaluations(): HasMany
    {
        return $this->hasMany(AiPromptEvaluation::class, 'ai_system_prompt_id');
    }

    public function latestEvaluation(): HasOne
    {
        return $this->hasOne(AiPromptEvaluation::class, 'ai_system_prompt_id')->latestOfMany();
    }
}
