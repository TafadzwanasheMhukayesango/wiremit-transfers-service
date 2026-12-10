<?php

declare(strict_types=1);

namespace Wiremit;

use RuntimeException;

/**
 * An error the client caused, with the HTTP status to send back.
 * The error handler in App turns it into a JSON response.
 */
final class ApiException extends RuntimeException
{
    /** @param array<string, string> $details problems per field, e.g. ['amount' => '...'] */
    private function __construct(
        string $message,
        public readonly int $status,
        public readonly array $details = [],
    ) {
        parent::__construct($message);
    }

    public static function badRequest(string $message, array $details = []): self
    {
        return new self($message, 400, $details);
    }

    public static function notFound(string $message): self
    {
        return new self($message, 404);
    }

    public static function conflict(string $message): self
    {
        return new self($message, 409);
    }

    public function toArray(): array
    {
        return $this->details === []
            ? ['error' => $this->getMessage()]
            : ['error' => $this->getMessage(), 'details' => $this->details];
    }
}
