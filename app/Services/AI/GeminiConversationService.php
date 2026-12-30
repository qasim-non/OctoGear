<?php

namespace App\Services\AI;

use App\Models\Admin;
use App\Services\AdminAssistantToolService;
use Gemini\Data\Content;
use Gemini\Data\FunctionResponse;
use Gemini\Data\Part;
use Gemini\Data\Tool;
use Gemini\Enums\Role;
use Gemini\Laravel\Facades\Gemini;

final class GeminiConversationService
{
    public function __construct(
        private readonly AdminAssistantToolService $tools,
    ) {}

    /**
     * Shared Gemini + tool-calling pipeline for live chat and prompt evaluation.
     *
     * @param callable(string): void|null $onDelta
     * @param callable(string, string): void|null $onTool
     */
    public function respond(
        Admin $admin,
        string $message,
        string $systemPrompt,
        ?callable $onDelta = null,
        ?callable $onTool = null,
    ): string {
        $model = Gemini::generativeModel(model: config('services.gemini.model'))
            ->withSystemInstruction(Content::parse($systemPrompt))
            ->withGenerationConfig(new \Gemini\Data\GenerationConfig(
                maxOutputTokens: 4000,
                temperature: 0.7,
            ));

        $declarations = $this->tools->declarationsFor($admin);
        if ($declarations !== []) {
            $model = $model->withTool(new Tool(functionDeclarations: $declarations));
        }

        $chat = $model->startChat();
        $nextMessage = $message;
        $answer = '';

        for ($round = 0; $round < 3; $round++) {
            $functionParts = [];

            foreach ($chat->streamSendMessage($nextMessage) as $chunk) {
                foreach ($chunk->parts() as $part) {
                    if ($part->functionCall !== null) {
                        $call = $part->functionCall;
                        $key = $call->id ?: hash('sha256', $call->name.json_encode($call->args));
                        $functionParts[$key] = $part;
                        continue;
                    }

                    if ($part->text !== null && $part->text !== '') {
                        $answer .= $part->text;
                        $onDelta && $onDelta($part->text);
                    }
                }
            }

            if ($functionParts === []) {
                return $answer;
            }

            $functionResponses = [];
            foreach ($functionParts as $part) {
                $call = $part->functionCall;
                $onTool && $onTool($call->name, 'running');

                $result = $this->tools->execute(
                    $admin,
                    $call->name,
                    is_array($call->args) ? $call->args : [],
                );

                $onTool && $onTool($call->name, 'completed');
                $functionResponses[] = new Part(
                    functionResponse: new FunctionResponse(
                        name: $call->name,
                        response: $result,
                        id: $call->id,
                    ),
                );
            }

            $nextMessage = new Content(parts: $functionResponses, role: Role::USER);
        }

        $limitMessage = 'I could not complete this request within the allowed tool steps. Please try a more specific question.';
        $onDelta && $onDelta($limitMessage);

        return $answer.$limitMessage;
    }
}
