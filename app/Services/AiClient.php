<?php

namespace App\Services;

use Generator;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

class AiClient
{
    /** Une clé est obligatoire, sauf pour un modèle qui tourne sur la machine. */
    public function isConfigured(): bool
    {
        $host = parse_url((string) config('ai.base_url'), PHP_URL_HOST);

        return filled(config('ai.api_key')) || in_array($host, ['localhost', '127.0.0.1'], true);
    }

    /** @param array<int, array{role: string, content: string}> $messages */
    public function open(array $messages): Response
    {
        $request = Http::baseUrl(rtrim((string) config('ai.base_url'), '/'))
            ->connectTimeout(10)
            ->timeout(600)
            ->withOptions(['stream' => true]);

        if (filled(config('ai.api_key'))) {
            $request = $request->withToken(config('ai.api_key'));
        }

        return $request->post('chat/completions', [
            'model' => config('ai.model'),
            'stream' => true,
            'messages' => [
                ['role' => 'system', 'content' => config('ai.system_prompt')],
                ...$messages,
            ],
        ]);
    }

    /**
     * Lit le flux de l'API et renvoie le texte morceau par morceau.
     *
     * @return Generator<int, string, mixed, bool> vrai si la réponse est complète
     */
    public function read(Response $response): Generator
    {
        $body = $response->toPsrResponse()->getBody();
        $buffer = '';

        while (! $body->eof()) {
            $buffer .= $body->read(1024);

            while (($end = strpos($buffer, "\n")) !== false) {
                $line = trim(substr($buffer, 0, $end));
                $buffer = substr($buffer, $end + 1);

                if (! str_starts_with($line, 'data:')) {
                    continue;
                }

                $data = trim(substr($line, 5));

                if ($data === '[DONE]') {
                    return true;
                }

                $json = json_decode($data, true);

                if (isset($json['error'])) {
                    return false;
                }

                $text = $json['choices'][0]['delta']['content'] ?? '';

                if ($text !== '') {
                    yield $text;
                }

                if (! empty($json['choices'][0]['finish_reason'])) {
                    return true;
                }
            }
        }

        return false;
    }
}
