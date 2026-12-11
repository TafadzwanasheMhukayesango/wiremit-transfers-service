<?php

declare(strict_types=1);

namespace Wiremit;

use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;
use Psr\Http\Server\RequestHandlerInterface as Handler;
use Slim\App as SlimApp;
use Slim\Exception\HttpException;
use Slim\Factory\AppFactory;
use Throwable;

/**
 * Builds the HTTP API: middleware, error handling, the five endpoints and the web page.
 * Used by public/index.php and by the tests.
 */
final class App
{
    public static function create(Database $database): SlimApp
    {
        $transfers = new TransferService(new TransferRepository($database));
        $app = AppFactory::create();

        $app->addBodyParsingMiddleware(); // turns a JSON body into a PHP array
        $app->addRoutingMiddleware();

        // Every error becomes a JSON response. Unexpected errors are logged,
        // but the client only sees a generic message, never internal details.
        $errorMiddleware = $app->addErrorMiddleware(false, false, false);
        $errorMiddleware->setDefaultErrorHandler(
            function (Request $request, Throwable $error) use ($app): Response {
                if ($error instanceof ApiException) {
                    [$status, $body] = [$error->status, $error->toArray()];
                } elseif ($error instanceof HttpException) {
                    [$status, $body] = [$error->getCode(), ['error' => $error->getMessage()]];
                } else {
                    error_log((string) $error);
                    [$status, $body] = [500, ['error' => 'Something went wrong on our side. Please try again.']];
                }

                return self::json($app->getResponseFactory()->createResponse(), $body, $status);
            }
        );

        // Added last so it wraps everything, including error responses.
        $app->add(function (Request $request, Handler $handler): Response {
            return $handler->handle($request)
                ->withHeader('X-Content-Type-Options', 'nosniff') // browsers must not guess content types
                ->withHeader('Cache-Control', 'no-store');        // financial data is never cached
        });

        // Simple web page for trying the API in a browser
        $app->get('/', function (Request $request, Response $response): Response {
            $response->getBody()->write(file_get_contents(__DIR__ . '/../public/index.html'));

            return $response->withHeader('Content-Type', 'text/html; charset=utf-8');
        });

        $app->get('/health', function (Request $request, Response $response) use ($database): Response {
            if (!$database->isReachable()) {
                return self::json($response, ['status' => 'error', 'error' => 'Database is unreachable.'], 503);
            }

            return self::json($response, ['status' => 'ok']);
        });

        $app->post('/transfers', function (Request $request, Response $response) use ($transfers): Response {
            $idempotencyKey = $request->getHeaderLine('Idempotency-Key');
            $result = $transfers->create($request->getParsedBody(), $idempotencyKey === '' ? null : $idempotencyKey);
            $transfer = $result['transfer'];

            if (!$result['created']) {
                // Retry of an earlier request: return the original, nothing new was created.
                return self::json($response->withHeader('Idempotent-Replayed', 'true'), $transfer, 200);
            }

            return self::json($response->withHeader('Location', "/transfers/{$transfer['id']}"), $transfer, 201);
        });

        // {id:[0-9]{1,18}} only matches whole numbers that fit in a BIGINT; anything else is a 404.
        $app->get('/transfers/{id:[0-9]{1,18}}', function (Request $request, Response $response, array $args) use ($transfers): Response {
            return self::json($response, $transfers->get((int) $args['id']));
        });

        $app->patch('/transfers/{id:[0-9]{1,18}}/cancel', function (Request $request, Response $response, array $args) use ($transfers): Response {
            return self::json($response, $transfers->cancel((int) $args['id']));
        });

        $app->get('/customers/{id:[0-9]{1,18}}/transfers', function (Request $request, Response $response, array $args) use ($transfers): Response {
            $status = $request->getQueryParams()['status'] ?? null;
            $status = is_string($status) && $status !== '' ? $status : null;
            $list = $transfers->listForCustomer((int) $args['id'], $status);

            return self::json($response, ['count' => count($list), 'transfers' => $list]);
        });

        return $app;
    }

    private static function json(Response $response, array $data, int $status = 200): Response
    {
        $response->getBody()->write(json_encode($data, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES));

        return $response->withHeader('Content-Type', 'application/json')->withStatus($status);
    }
}
