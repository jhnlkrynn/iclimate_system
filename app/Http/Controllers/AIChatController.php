<?php

namespace App\Http\Controllers;

use App\Models\AIChat;
use App\Models\User;
use App\Services\AI\AIOrchestratorService;
use App\Services\AI\AiTimings;
use App\Services\PredictionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Throwable;

class AIChatController extends Controller
{
    public const REDACTED_QUESTION = '[Message not shown: inappropriate language]';

    public function index(Request $request): RedirectResponse
    {
        return redirect()->route($request->user()->dashboardRoute());
    }

    /** The assistant's markup, styles and script, fetched by the launcher (components/ai-chat-launcher) on its first click. */
    public function widget(): \Illuminate\Contracts\View\View
    {
        return view('components.ai-chat-widget');
    }

    public function message(Request $request, AIOrchestratorService $orchestrator): JsonResponse
    {
        $validated = $request->validate([
            'question' => ['required', 'string', 'max:1000'],
            'save_conversation' => ['sometimes', 'boolean'],
            'language' => ['sometimes', 'nullable', 'in:en,tl'],
        ]);

        if ($request->user()->role === User::ROLE_FARMER && filled($validated['language'] ?? null)) {
            $request->user()->forceFill(['ai_language' => $validated['language']])->save();
        }

        // A chat answer must finish well inside the browser's wait; if anything stalls, PHP stops it.
        // Web requests only: in the console (tests, queue) set_time_limit() would stay in force for
        // the whole process and kill unrelated work that legitimately takes longer.
        if (! app()->runningInConsole()) {
            @set_time_limit((int) ceil((float) config('ai.response_budget_seconds', 10)) + 8);
        }

        $timings = app(AiTimings::class);
        $timings->begin();

        try {
            $result = $orchestrator->answer($request->user(), $validated['question']);
        } catch (Throwable $exception) {
            Log::warning('Climora AI chat endpoint failed.', [
                'user_id' => $request->user()?->id,
                'exception_class' => $exception::class,
                'message' => $exception->getMessage(),
                'question' => $validated['question'],
            ]);

            $fallback = app(PredictionService::class)->safeFarmingFallback($request->user(), $validated['question']);
            if ($fallback === null) {
                throw $exception;
            }

            $result = $fallback;
        }

        // A message the language filter blocked is never stored or sent back;
        // a neutral placeholder takes its place in the history.
        $question = ($result['question_redacted'] ?? false)
            ? self::REDACTED_QUESTION
            : $validated['question'];
        unset($result['question_redacted']);

        $shouldSave = (bool) ($validated['save_conversation'] ?? true);

        $chat = $shouldSave
            ? $timings->time('insert', fn () => AIChat::query()->create([
                'user_id' => $request->user()->id,
                'question' => $question,
                ...$result,
            ]))
            : [
                'id' => null,
                'user_id' => $request->user()->id,
                'question' => $question,
                'created_at' => now()->toISOString(),
                'saved' => false,
                ...$result,
            ];

        $timings->report();

        return response()->json([
            'chat' => $chat,
            'saved' => $shouldSave,
        ]);
    }

    public function setLanguage(Request $request): JsonResponse
    {
        abort_unless($request->user()->role === User::ROLE_FARMER, 403);

        $validated = $request->validate([
            'language' => ['required', 'in:en,tl'],
        ]);

        $request->user()->forceFill(['ai_language' => $validated['language']])->save();

        return response()->json(['language' => $validated['language']]);
    }

    public function feedback(Request $request, AIChat $chat): JsonResponse
    {
        abort_unless((int) $chat->user_id === (int) $request->user()->id, 403);

        $validated = $request->validate([
            'helpful' => ['required', 'boolean'],
            'reason' => ['nullable', 'string', 'max:500'],
        ]);

        $helpful = (bool) $validated['helpful'];
        $reason = $helpful ? null : (isset($validated['reason']) ? trim((string) $validated['reason']) : null);

        $chat->forceFill([
            'helpful' => $helpful,
            'feedback_reason' => $reason !== '' ? $reason : null,
            'feedback_at' => now(),
        ])->save();

        return response()->json([
            'ok' => true,
            'chat_id' => $chat->id,
            'helpful' => $chat->helpful,
            'feedback_reason' => $chat->feedback_reason,
        ]);
    }

    /** Deletes the signed-in person's own saved Climora conversation (the widget's Clear button asks for JSON). */
    public function clear(Request $request): RedirectResponse|JsonResponse
    {
        $deleted = AIChat::query()->where('user_id', $request->user()->id)->delete();

        if ($request->expectsJson()) {
            return response()->json(['status' => 'cleared', 'deleted' => $deleted]);
        }

        return back()->with('status', 'Climora AI conversation cleared.');
    }
}
