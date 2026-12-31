<?php

namespace App\\Http\\Controllers\\Api\\Admin;

use App\\Http\\Controllers\\Controller;
use App\\Models\\Admin;
use App\\Models\\AiAssistant;
use App\\Models\\AiPromptEvaluation;
use App\\Models\\AiSystemPrompt;
use App\\Services\\AI\\AiEvaluationService;
use Illuminate\\Http\\JsonResponse;
use Illuminate\\Http\\Request;
use Illuminate\\Support\\Facades\\DB;
use Illuminate\\Validation\\ValidationException;

final class AdminAiEvaluationController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ]);

        $evaluations = AiPromptEvaluation::query()
            ->with(['prompt.assistant'])
            ->latest('id')
            ->paginate($validated['per_page'] ?? 25);

        return $this->paginated($evaluations);
    }

    public function store(Request $request, AiEvaluationService $evaluationService): JsonResponse
    {
        set_time_limit(180);

        $validated = $request->validate([
            'assistant_id' => ['required', 'integer', 'exists:ai_assistants,id'],
            'system_prompt_id' => ['nullable', 'integer', 'exists:ai_system_prompts,id', 'required_without:system_prompt'],
            'system_prompt' => ['nullable', 'string', 'min:20', 'max:50000', 'required_without:system_prompt_id'],
        ]);

        /** @var Admin $admin */
        $admin = $request->user();
        $assistant = AiAssistant::query()->findOrFail($validated['assistant_id']);

        if (! empty($validated['system_prompt_id'])) {
            $prompt = AiSystemPrompt::query()
                ->whereKey($validated['system_prompt_id'])
                ->where('ai_assistant_id', $assistant->getKey())
                ->first();

            if (! $prompt) {
                throw ValidationException::withMessages([
                    'system_prompt_id' => ['The selected prompt does not belong to this assistant.'],
                ]);
            }
        } else {
            $prompt = DB::transaction(function () use ($assistant, $validated, $admin): AiSystemPrompt {
                $lockedAssistant = AiAssistant::query()
                    ->whereKey($assistant->getKey())
                    ->lockForUpdate()
                    ->firstOrFail();

                return $lockedAssistant->prompts()->create([
                    'version' => ((int) $lockedAssistant->prompts()->max('version')) + 1,
                    'content' => $validated['system_prompt'],
                    'created_by' => $admin->getKey(),
                    'is_active' => false,
                ]);
            });
        }

        // Synchronous by design: the browser should show a blocking progress state.
        $evaluation = $evaluationService->evaluate($admin, $prompt);

        return $this->success([
            'assistant' => [
                'id' => $assistant->getKey(),
                'slug' => $assistant->slug,
                'name' => $assistant->name,
            ],
            'prompt' => [
                'id' => $prompt->getKey(),
                'version' => $prompt->version,
                'is_active' => $prompt->is_active,
            ],
            'evaluation' => $evaluation,
        ], null, 201);
    }

    public function show(int $evaluation): JsonResponse
    {
        $record = AiPromptEvaluation::query()
            ->with('prompt.assistant')
            ->findOrFail($evaluation);

        return $this->success($record);
    }
}
