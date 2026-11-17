<?php

declare(strict_types=1);

namespace Tests\Feature\Http;

use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Tests\TestCase;

final class SecurityHeadersTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_pages_carry_a_nonce_based_content_security_policy(): void
    {
        $response = $this->get(route('login'))->assertOk();

        $csp = (string) $response->headers->get('Content-Security-Policy');
        preg_match("/'nonce-([^']+)'/", $csp, $match);

        $this->assertNotEmpty($match[1] ?? null, 'CSP has no script nonce.');
        $this->assertStringNotContainsString("'unsafe-inline' 'unsafe-eval'", $csp);
        $this->assertStringContainsString("script-src 'self' 'nonce-", $csp);
        $this->assertStringContainsString("frame-ancestors 'none'", $csp);
        $this->assertStringContainsString('img-src \'self\' data: https://pixelforge.promptedit.dev', $csp);
        preg_match_all('/<script\b[^>]*>/i', (string) $response->getContent(), $tags);
        $this->assertNotEmpty($tags[0]);

        foreach ($tags[0] as $tag) {
            $this->assertTrue(
                str_contains($tag, 'nonce="'.$match[1].'"') || str_contains($tag, 'type="application/json"'),
                "Script tag without the CSP nonce: {$tag}",
            );
        }
    }

    public function test_baseline_hardening_headers(): void
    {
        $this->get(route('login'))
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('X-Frame-Options', 'DENY')
            ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin')
            ->assertHeaderMissing('Strict-Transport-Security'); // production only
    }

    public function test_webhook_responses_are_hardened_too(): void
    {
        $this->postJson('/webhooks/pixelforge', [])->assertStatus(400)->assertHeader('X-Content-Type-Options', 'nosniff');
    }
}
