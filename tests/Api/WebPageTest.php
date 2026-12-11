<?php

declare(strict_types=1);

namespace Wiremit\Tests\Api;

final class WebPageTest extends ApiTestCase
{
    public function testServesTheWebPageAtTheRoot(): void
    {
        $response = $this->request('GET', '/');

        $this->assertSame(200, $response->getStatusCode());
        $this->assertStringStartsWith('text/html', $response->getHeaderLine('Content-Type'));
        $this->assertStringContainsString('<title>Wiremit Transfers</title>', (string) $response->getBody());
    }
}
