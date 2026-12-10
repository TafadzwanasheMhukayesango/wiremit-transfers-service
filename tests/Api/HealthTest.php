<?php

declare(strict_types=1);

namespace Wiremit\Tests\Api;

use Slim\Psr7\Factory\ServerRequestFactory;
use Wiremit\App;
use Wiremit\Database;

final class HealthTest extends ApiTestCase
{
    public function testReportsOkWhenTheDatabaseIsReachable(): void
    {
        $response = $this->request('GET', '/health');

        $this->assertSame(200, $response->getStatusCode());
        $this->assertSame(['status' => 'ok'], $this->json($response));
    }

    public function testReportsAnErrorWhenTheDatabaseIsDown(): void
    {
        // Point the app at a port where no database is running.
        $unreachable = new Database('pgsql:host=127.0.0.1;port=1;dbname=none;connect_timeout=1', 'none', 'none');
        $app = App::create($unreachable);

        $response = $app->handle((new ServerRequestFactory())->createServerRequest('GET', '/health'));

        $this->assertSame(503, $response->getStatusCode());
        $this->assertSame('error', $this->json($response)['status']);
    }

    public function testUnknownRoutesReturnJson404(): void
    {
        $response = $this->request('GET', '/does-not-exist');

        $this->assertSame(404, $response->getStatusCode());
        $this->assertArrayHasKey('error', $this->json($response));
    }

    public function testResponsesCarrySecurityHeaders(): void
    {
        $response = $this->request('GET', '/health');

        $this->assertSame('nosniff', $response->getHeaderLine('X-Content-Type-Options'));
        $this->assertSame('no-store', $response->getHeaderLine('Cache-Control'));
    }
}
