<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Admin;
use App\Services\AdminAssistantToolService;
use App\Services\AI\ActiveSystemPromptProvider;
use App\Services\AI\GeminiConversationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Throwable;

final class GeminiChatController extends Controller
{
    public function __invoke(
        Request $request,
        ActiveSystemPromptProvider $promptProvider,
        GeminiConversationService $conversation,
    ) {
        $validated = $request->validate([
            'message' => ['required', 'string', 'max:4000'],
        ]);

        /** @var Admin $admin */
        $admin = $request->user();
        $systemPrompt = $promptProvider->get('employee-assistant')->content;

        return response()->stream(function () use ($validated, $admin, $conversation, $systemPrompt): void {
            try {
                $conversation->respond(
                    $admin,
                    $validated['message'],
                    $systemPrompt,
                    fn (string $delta) => $this->emitEvent('message', ['delta' => $delta]),
                    fn (string $name, string $status) => $this->emitEvent('tool', [
                        'name' => $name,
                        'status' => $status,
                    ]),
                );

                $this->emitEvent('done', '[DONE]');
            } catch (Throwable $exception) {
                logger()->error('Gemini assistant request failed', [
                    'admin_id' => $admin->getKey(),
                    'exception' => get_class($exception),
                    'message' => $exception->getMessage(),
                ]);

                $this->emitEvent('error', [
                    'message' => 'Unable to generate a response. Please try again.',
                ]);
            }
        }, 200, [
            'Content-Type' => 'text/event-stream; charset=utf-8',
            'Cache-Control' => 'no-store, private, no-transform',
            'X-Accel-Buffering' => 'no',
            'Connection' => 'keep-alive',
        ]);
    }

    public function capabilities(Request $request, AdminAssistantToolService $tools): JsonResponse
    {
        /** @var Admin $admin */
        $admin = $request->user();

        return $this->success([
            'tools' => $tools->capabilitiesFor($admin),
        ])->header('Cache-Control', 'no-store, private');
    }

    private function emitEvent(string $event, array|string $data): void
    {
        if (connection_aborted()) {
            return;
        }

        $payload = is_array($data)
            ? json_encode($data, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)
            : $data;

        echo "event: {$event}\n";
        echo "data: {$payload}\n\n";

        if (ob_get_level() > 0) {
            ob_flush();
        }

        flush();
    }
}
