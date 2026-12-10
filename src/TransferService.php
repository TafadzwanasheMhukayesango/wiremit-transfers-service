<?php

declare(strict_types=1);

namespace Wiremit;

use InvalidArgumentException;

/**
 * The business rules for transfers: input validation, fee calculation,
 * and which status changes are allowed. No HTTP and no SQL in here.
 */
final class TransferService
{
    public const STATUSES = ['PENDING', 'PAID', 'FAILED', 'CANCELLED'];

    private const MIN_AMOUNT_CENTS = 1000;   // USD 10.00
    private const MAX_AMOUNT_CENTS = 100000; // USD 1,000.00

    public function __construct(private readonly TransferRepository $repository)
    {
    }

    /**
     * Validates the request and saves a PENDING transfer.
     *
     * @return array{transfer: array, created: bool} created is false when an
     *         Idempotency-Key was repeated and the original transfer is returned
     */
    public function create(mixed $body, ?string $idempotencyKey): array
    {
        [$customerId, $recipientId, $amountCents] = $this->validateCreateRequest($body, $idempotencyKey);

        if (!$this->repository->customerExists($customerId)) {
            throw ApiException::badRequest("Customer {$customerId} does not exist.");
        }
        if (!$this->repository->recipientBelongsToCustomer($recipientId, $customerId)) {
            throw ApiException::badRequest("Recipient {$recipientId} is not a saved recipient of customer {$customerId}.");
        }

        $feeCents = FeeCalculator::feeInCents($amountCents);
        $amount = Money::fromCents($amountCents);

        $transfer = $this->repository->create(
            $customerId,
            $recipientId,
            $amount,
            Money::fromCents($feeCents),
            Money::fromCents($amountCents + $feeCents),
            $idempotencyKey,
        );

        if ($transfer !== null) {
            return ['transfer' => $transfer, 'created' => true];
        }

        // This Idempotency-Key was used before: this is a retry, so return the
        // original transfer instead of charging the customer a second time.
        $original = $this->repository->findByIdempotencyKey($customerId, $idempotencyKey);
        if ($original['recipientId'] !== $recipientId || $original['amount'] !== $amount) {
            throw ApiException::conflict('This Idempotency-Key was already used for a different transfer.');
        }

        return ['transfer' => $original, 'created' => false];
    }

    public function get(int $id): array
    {
        return $this->repository->find($id)
            ?? throw ApiException::notFound("Transfer {$id} does not exist.");
    }

    public function cancel(int $id): array
    {
        $cancelled = $this->repository->cancelIfPending($id);
        if ($cancelled !== null) {
            return $cancelled;
        }

        // Nothing was cancelled: find out why, to send the right error.
        $transfer = $this->get($id);
        throw ApiException::conflict(
            "Transfer {$id} is {$transfer['status']}. Only PENDING transfers can be cancelled."
        );
    }

    public function listForCustomer(int $customerId, ?string $status): array
    {
        if ($status !== null) {
            $status = strtoupper($status);
            if (!in_array($status, self::STATUSES, true)) {
                throw ApiException::badRequest('status must be one of: ' . implode(', ', self::STATUSES) . '.');
            }
        }

        if (!$this->repository->customerExists($customerId)) {
            throw ApiException::notFound("Customer {$customerId} does not exist.");
        }

        return $this->repository->listForCustomer($customerId, $status);
    }

    /**
     * Checks every field and reports all problems at once, so the client
     * can fix everything in one go.
     *
     * @return array{int, int, int} customerId, recipientId, amount in cents
     */
    private function validateCreateRequest(mixed $body, ?string $idempotencyKey): array
    {
        if (!is_array($body)) {
            throw ApiException::badRequest('Request body must be a JSON object sent with Content-Type: application/json.');
        }

        $errors = [];

        $customerId = $body['customerId'] ?? null;
        if (!is_int($customerId) || $customerId < 1) {
            $errors['customerId'] = 'customerId is required and must be a positive whole number.';
        }

        $recipientId = $body['recipientId'] ?? null;
        if (!is_int($recipientId) || $recipientId < 1) {
            $errors['recipientId'] = 'recipientId is required and must be a positive whole number.';
        }

        $amount = $body['amount'] ?? null;
        $amountCents = 0;
        if (!is_int($amount) && !is_float($amount) && !is_string($amount)) {
            $errors['amount'] = 'amount is required, for example 150.00.';
        } else {
            try {
                $amountCents = Money::toCents($amount);
                if ($amountCents < self::MIN_AMOUNT_CENTS || $amountCents > self::MAX_AMOUNT_CENTS) {
                    $errors['amount'] = 'amount must be between 10.00 and 1000.00 USD.';
                }
            } catch (InvalidArgumentException $e) {
                $errors['amount'] = $e->getMessage();
            }
        }

        if ($idempotencyKey !== null && preg_match('/^[A-Za-z0-9_-]{1,64}$/', $idempotencyKey) !== 1) {
            $errors['Idempotency-Key'] = 'Idempotency-Key must be 1 to 64 letters, digits, "-" or "_".';
        }

        if ($errors !== []) {
            throw ApiException::badRequest('Invalid input.', $errors);
        }

        return [$customerId, $recipientId, $amountCents];
    }
}
