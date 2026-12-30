<?php

namespace Tests\Feature;

use App\Models\AiAssistant;
use App\Models\Admin;
use App\Services\AI\ActiveSystemPromptProvider;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ActiveSystemPromptProviderTest extends TestCase
{
    use RefreshDatabase;

    public function test_activation_keeps_only_one_active_prompt_per_assistant(): void
    {
        $admin = Admin::factory()->create();
        $assistant = AiAssistant::query()->create([
            'slug' => 'employee-assistant-test',
            'name' => 'Employee Assistant Test',
        ]);

        $first = $assistant->prompts()->create([
            'version' => 1,
            'content' => 'First test system prompt content.',
            'created_by' => $admin->getKey(),
            'is_active' => true,
        ]);

        $second = $assistant->prompts()->create([
            'version' => 2,
            'content' => 'Second test system prompt content.',
            'created_by' => $admin->getKey(),
            'is_active' => false,
        ]);

        app(ActiveSystemPromptProvider::class)->activate($second);

        $this->assertDatabaseHas('ai_system_prompts', [
            'id' => $first->getKey(),
            'is_active' => false,
        ]);
        $this->assertDatabaseHas('ai_system_prompts', [
            'id' => $second->getKey(),
            'is_active' => true,
        ]);
        $this->assertSame($second->getKey(), app(ActiveSystemPromptProvider::class)->get('employee-assistant-test')->getKey());
    }
}
