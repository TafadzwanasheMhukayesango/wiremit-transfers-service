<?php

declare(strict_types=1);

namespace Wiremit\Tests\Api;

use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseInterface;
use Slim\App as SlimApp;
use Slim\Psr7\Factory\ServerRequestFactory;
use Wiremit\App;
use Wiremit\Database;

/**
 * Base class for API tests. They send real HTTP requests through the app
 * (in memory, no web server needed) against a real PostgreSQL test database.
 */
abstract class ApiTestCase extends TestCase
{
    protected SlimApp $app;

    protected function setUp(): void
    {
        $database = Database::fromEnvironment();

        // Fresh schema and sample data before every test, so no test depends on another.
        $pdo = $database->connection();
        $pdo->exec(file_get_contents(__DIR__ . '/../../db/schema.sql'));
        $pdo->exec(file_get_contents(__DIR__ . '/../../db/seed.sql'));

        $this->app = App::create($database);
    }

    /** @param array|string|null $body an array is sent as JSON, a string is sent as is */
    protected function request(string $method, string $uri, array|string|null $body = null, array $headers = []): ResponseInterface
    {
        $request = (new ServerRequestFactory())->createServerRequest($method, $uri);

        foreach ($headers as $name => $value) {
            $request = $request->withHeader($name, $value);
        }

        if ($body !== null) {
            $request = $request->withHeader('Content-Type', 'application/json');
            $request->getBody()->write(is_array($body) ? json_encode($body) : $body);
        }

        return $this->app->handle($request);
    }

    protected function json(ResponseInterface $response): array
    {
        return json_decode((string) $response->getBody(), true, 512, JSON_THROW_ON_ERROR);
    }
}
