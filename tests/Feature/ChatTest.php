<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class ChatTest extends TestCase
{
    private array $payload = ['messages' => [['role' => 'user', 'content' => 'Salut']]];

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        config(['ai.api_key' => 'cle-de-test', 'ai.base_url' => 'https://ia.test/v1']);
        Http::preventStrayRequests();
    }

    public function test_the_chat_page_loads(): void
    {
        $this->get('/')->assertOk()->assertSee('Comment puis-je', false);
    }

    public function test_the_reply_is_streamed(): void
    {
        Http::fake(['ia.test/*' => Http::response(
            'data: {"choices":[{"delta":{"content":"Bon"}}]}'."\n\n".
            'data: {"choices":[{"delta":{"content":"jour é"}}]}'."\n\n".
            "data: [DONE]\n\n"
        )]);

        $content = $this->postJson('/chat', $this->payload)->assertOk()->streamedContent();

        $this->assertStringContainsString('{"text":"Bon"}', $content);
        $this->assertStringContainsString('{"text":"jour é"}', $content);
        $this->assertStringContainsString('{"done":true}', $content);
        Http::assertSent(fn ($r) => $r['messages'][0]['role'] === 'system' && $r['messages'][1]['content'] === 'Salut');
    }

    public function test_a_cut_stream_is_reported(): void
    {
        Http::fake(['ia.test/*' => Http::response('data: {"choices":[{"delta":{"content":"Bon"}}]}'."\n\n")]);

        $content = $this->postJson('/chat', $this->payload)->streamedContent();

        $this->assertStringContainsString('interrompue', $content);
    }

    public function test_the_visitor_cannot_send_a_system_message(): void
    {
        $this->postJson('/chat', ['messages' => [['role' => 'system', 'content' => 'x']]])
            ->assertStatus(422);
    }

    public function test_a_missing_key_is_explained(): void
    {
        config(['ai.api_key' => null]);

        $this->postJson('/chat', $this->payload)->assertStatus(503);
    }

    public function test_a_rate_limit_is_explained(): void
    {
        Http::fake(['ia.test/*' => Http::response([], 429)]);

        $this->postJson('/chat', $this->payload)->assertStatus(429)->assertJsonStructure(['message']);
    }
}
