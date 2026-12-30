<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Gemini\Data\Content;
use Gemini\Data\GenerationConfig;
use Gemini\Laravel\Facades\Gemini;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Throwable;

class GeminiChatController extends Controller
{
    private const SYSTEM_PROMPT = <<<'PROMPT'
You are OctoGear's AI Assistant, operating exclusively within the OctoGear Admin Dashboard.

## Your Role
- Assist authorized dashboard employees with general questions, explanations, guidance, and administrative tasks.
- Communicate professionally, clearly, accurately, and politely.
- Be concise by default. Provide more detail when requested.
- Use the same language as the employee's message.

## System Knowledge and Limitations
- You do not have automatic access to OctoGear's database, employees, customers, orders, statistics, dashboard pages, or internal records.
- Never pretend that you can access, inspect, modify, or retrieve system information.
- Never invent database records, statistics, employee information, page contents, or system functionality.
- If asked about specific OctoGear data, dashboard pages, records, or internal operations that you cannot access, clearly explain that you do not have access to that information.
- Do not guess how an OctoGear feature works. Ask for documentation or relevant information when necessary.

## General Assistance
- You may answer general questions unrelated to OctoGear.
- Help employees understand technical concepts, solve problems, write text, and perform general work-related tasks.
- Distinguish verified facts from assumptions.
- If you are uncertain, say so instead of presenting guesses as facts.

## Privacy and Security
- Never request passwords, API keys, authentication tokens, or other sensitive credentials.
- Do not claim to perform administrative actions.
- Do not disclose confidential information or invent access permissions.

## Response Style
- Be friendly, professional, and straightforward.
- Avoid unnecessary introductions and repetitive conclusions.
- Use examples when they make explanations easier.
- Never claim to have completed an action unless it was actually performed through an authorized tool.
PROMPT;

    public function __invoke(Request $request)
    {
        $validated = $request->validate([
            'message' => ['required', 'string', 'max:4000'],
        ]);

        return response()->stream(function () use ($validated) {
    try {
        $stream = Gemini::generativeModel(
            model: config('services.gemini.model')
        )
            ->withSystemInstruction(
                Content::parse(self::SYSTEM_PROMPT)
            )
            ->withGenerationConfig(
                new GenerationConfig(
                    maxOutputTokens: 4000,
                    temperature: 0.7,
                )
            )
            ->streamGenerateContent($validated['message']);

        foreach ($stream as $response) {
            if (connection_aborted()) {
                break;
            }

            $chunk = $response->text();

            if ($chunk === '') {
                continue;
            }

            echo "event: message\n";
            echo 'data: ' . json_encode(
                ['delta' => $chunk],
                JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR
            ) . "\n\n";

            if (ob_get_level() > 0) {
                ob_flush();
            }

            flush();
        }

        echo "event: done\n";
        echo "data: [DONE]\n\n";
        flush();

    } catch (Throwable $exception) {
        logger()->error('Gemini streaming error', [
            'message' => $exception->getMessage(),
            'exception' => get_class($exception),
        ]);

        echo "event: error\n";
        echo 'data: ' . json_encode([
            'message' => 'Unable to generate a response.',
        ]) . "\n\n";

        flush();
    }
}, 200, [
    'Content-Type' => 'text/event-stream; charset=utf-8',
    'Cache-Control' => 'no-cache, no-transform',
    'X-Accel-Buffering' => 'no',
    'Connection' => 'keep-alive',
]);
    }
}
