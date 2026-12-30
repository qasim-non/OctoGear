<?php

namespace App\Services\AI;

use App\Models\AiAssistant;
use App\Models\AiSystemPrompt;
use Illuminate\Support\Facades\DB;
use RuntimeException;

final class ActiveSystemPromptProvider
{
    public function get(string $assistantSlug): AiSystemPrompt
    {
        $prompt = AiSystemPrompt::query()
            ->where('is_active', true)
            ->whereHas('assistant', fn ($query) => $query->where('slug', $assistantSlug))
            ->first();

        if (! $prompt) {
            throw new RuntimeException("No active system prompt is configured for [{$assistantSlug}].");
        }

        return $prompt;
    }

    public function activate(AiSystemPrompt $prompt): void
    {
        DB::transaction(function () use ($prompt): void {
            AiAssistant::query()
                ->whereKey($prompt->ai_assistant_id)
                ->lockForUpdate()
                ->firstOrFail();

            AiSystemPrompt::query()
                ->where('ai_assistant_id', $prompt->ai_assistant_id)
                ->where('is_active', true)
                ->update(['is_active' => false]);

            AiSystemPrompt::query()
                ->whereKey($prompt->getKey())
                ->update(['is_active' => true]);
        });
    }
}
