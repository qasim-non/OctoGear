<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\AiAssistant;
use App\Models\AiSystemPrompt;
use App\Models\Admin;
use App\Services\AI\ActiveSystemPromptProvider;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

final class AdminAiSystemPromptController extends Controller
{
    public function index(): JsonResponse
    {
        $assistants = AiAssistant::query()
            ->with(['prompts' => fn ($query) => $query->orderByDesc('version')->with('latestEvaluation')])
            ->orderBy('name')
            ->get();

        return $this->success($assistants);
    }

    public function storeAssistant(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'slug' => ['required', 'string', 'max:100', 'alpha_dash', 'unique:ai_assistants,slug'],
            'name' => ['required', 'string', 'max:150'],
            'description' => ['nullable', 'string', 'max:1000'],
            'system_prompt' => ['required', 'string', 'min:20', 'max:50000'],
        ]);

        /** @var Admin $admin */
        $admin = $request->user();

        $assistant = DB::transaction(function () use ($validated, $admin): AiAssistant {
            $assistant = AiAssistant::query()->create([
                'slug' => $validated['slug'],
                'name' => $validated['name'],
                'description' => $validated['description'] ?? null,
            ]);

            $assistant->prompts()->create([
                'version' => 1,
                'content' => $validated['system_prompt'],
                'created_by' => $admin->getKey(),
                'is_active' => false,
            ]);

            return $assistant->load('prompts');
        });

        return $this->success($assistant, 201);
    }

    public function storePrompt(Request $request, AiAssistant $assistant): JsonResponse
    {
        $validated = $request->validate([
            'content' => ['required', 'string', 'min:20', 'max:50000'],
        ]);

        /** @var Admin $admin */
        $admin = $request->user();

        $prompt = DB::transaction(function () use ($assistant, $validated, $admin): AiSystemPrompt {
            $lockedAssistant = AiAssistant::query()->whereKey($assistant->getKey())->lockForUpdate()->firstOrFail();
            $version = ((int) $lockedAssistant->prompts()->max('version')) + 1;

            return $lockedAssistant->prompts()->create([
                'version' => $version,
                'content' => $validated['content'],
                'created_by' => $admin->getKey(),
                'is_active' => false,
            ]);
        });

        return $this->success($prompt, 201);
    }

    public function activate(AiSystemPrompt $systemPrompt, ActiveSystemPromptProvider $provider): JsonResponse
    {
        $provider->activate($systemPrompt);

        return $this->success([
            'id' => $systemPrompt->getKey(),
            'assistant_id' => $systemPrompt->ai_assistant_id,
            'version' => $systemPrompt->version,
            'is_active' => true,
        ]);
    }
}
