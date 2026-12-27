<?php

namespace App\Http\Controllers;

use App\Services\AiClient;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

class ChatController extends Controller
{
    public function index(AiClient $ai): View
    {
        return view('chat', [
            'model' => config('ai.model'),
            'configured' => $ai->isConfigured(),
        ]);
    }

    public function send(Request $request, AiClient $ai): StreamedResponse|JsonResponse
    {
        $data = $request->validate([
            'messages' => ['required', 'array', 'max:40'],
            'messages.*.role' => ['required', 'in:user,assistant'],
            'messages.*.content' => ['required', 'string', 'max:30000'],
        ]);

        if (! $ai->isConfigured()) {
            return $this->error("Aucune clé d'API : ajoute AI_API_KEY dans le fichier .env.", 503);
        }

        // On ne transmet que les champs attendus.
        $messages = array_map(
            fn (array $m) => ['role' => $m['role'], 'content' => $m['content']],
            array_values($data['messages']),
        );

        try {
            $response = $ai->open($messages);
        } catch (ConnectionException $e) {
            report($e);

            return $this->error("Impossible de joindre l'IA. Vérifie qu'Ollama est lancé et que AI_BASE_URL est correct.", 502);
        }

        if ($response->failed()) {
            logger()->warning('Erreur du service IA', ['status' => $response->status(), 'body' => $response->body()]);

            return match ($response->status()) {
                401, 403 => $this->error("Clé d'API refusée. Vérifie AI_API_KEY.", 502),
                404 => $this->error('Modèle ou adresse introuvable. Vérifie AI_MODEL et AI_BASE_URL.', 502),
                413 => $this->error('Message ou fichier trop long pour ce modèle.', 413),
                429 => $this->error('Limite du service atteinte. Patiente un peu puis réessaie.', 429),
                default => $this->error("Le service d'IA a renvoyé une erreur ({$response->status()}).", 502),
            };
        }

        return response()->stream(function () use ($ai, $response) {
            set_time_limit(0); // un modèle local peut être lent

            try {
                $reply = $ai->read($response);

                foreach ($reply as $text) {
                    $this->emit(['text' => $text]);
                }

                $this->emit($reply->getReturn() ? ['done' => true] : ['error' => 'La réponse a été interrompue.']);
            } catch (Throwable $e) {
                report($e);
                $this->emit(['error' => 'La réponse a été interrompue.']);
            }
        }, 200, [
            'Content-Type' => 'text/event-stream',
            'Cache-Control' => 'no-cache',
            'X-Accel-Buffering' => 'no',
        ]);
    }

    private function emit(array $payload): void
    {
        echo 'data: '.json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE)."\n\n";

        if (ob_get_level() > 0 && ! app()->runningUnitTests()) {
            ob_flush();
        }

        flush();
    }

    private function error(string $message, int $status): JsonResponse
    {
        return response()->json(['message' => $message], $status);
    }
}
