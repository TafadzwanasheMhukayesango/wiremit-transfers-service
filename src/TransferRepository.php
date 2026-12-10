<?php

declare(strict_types=1);

namespace Wiremit;

use DateTimeImmutable;

/**
 * All SQL for transfers lives here. Every query uses placeholders
 * (:name) and never builds SQL from user input, so SQL injection is not possible.
 */
final class TransferRepository
{
    public function __construct(private readonly Database $database)
    {
    }

    public function customerExists(int $customerId): bool
    {
        $statement = $this->database->connection()->prepare('SELECT 1 FROM customers WHERE id = :id');
        $statement->execute(['id' => $customerId]);

        return $statement->fetchColumn() !== false;
    }

    public function recipientBelongsToCustomer(int $recipientId, int $customerId): bool
    {
        $statement = $this->database->connection()->prepare(
            'SELECT 1 FROM recipients WHERE id = :recipient_id AND customer_id = :customer_id'
        );
        $statement->execute(['recipient_id' => $recipientId, 'customer_id' => $customerId]);

        return $statement->fetchColumn() !== false;
    }

    /**
     * Saves a new PENDING transfer and returns it.
     * Returns null if this customer already used the same idempotency key:
     * ON CONFLICT DO NOTHING makes that check safe even when two identical
     * requests arrive at the same moment.
     */
    public function create(
        int $customerId,
        int $recipientId,
        string $amount,
        string $fee,
        string $total,
        ?string $idempotencyKey,
    ): ?array {
        $statement = $this->database->connection()->prepare(
            'INSERT INTO transfers (customer_id, recipient_id, amount, fee, total, idempotency_key)
             VALUES (:customer_id, :recipient_id, :amount, :fee, :total, :idempotency_key)
             ON CONFLICT (customer_id, idempotency_key) DO NOTHING
             RETURNING *'
        );
        $statement->execute([
            'customer_id'     => $customerId,
            'recipient_id'    => $recipientId,
            'amount'          => $amount,
            'fee'             => $fee,
            'total'           => $total,
            'idempotency_key' => $idempotencyKey,
        ]);

        return $this->toApiOrNull($statement->fetch());
    }

    public function find(int $id): ?array
    {
        $statement = $this->database->connection()->prepare('SELECT * FROM transfers WHERE id = :id');
        $statement->execute(['id' => $id]);

        return $this->toApiOrNull($statement->fetch());
    }

    public function findByIdempotencyKey(int $customerId, string $idempotencyKey): ?array
    {
        $statement = $this->database->connection()->prepare(
            'SELECT * FROM transfers WHERE customer_id = :customer_id AND idempotency_key = :idempotency_key'
        );
        $statement->execute(['customer_id' => $customerId, 'idempotency_key' => $idempotencyKey]);

        return $this->toApiOrNull($statement->fetch());
    }

    /**
     * Cancels the transfer only if it is still PENDING, in one atomic UPDATE.
     * Checking the status and updating in separate steps could let two
     * requests (for example "cancel" and "mark as paid") both succeed.
     * Returns null if no PENDING transfer with this id exists.
     */
    public function cancelIfPending(int $id): ?array
    {
        $statement = $this->database->connection()->prepare(
            "UPDATE transfers
             SET status = 'CANCELLED', updated_at = NOW()
             WHERE id = :id AND status = 'PENDING'
             RETURNING *"
        );
        $statement->execute(['id' => $id]);

        return $this->toApiOrNull($statement->fetch());
    }

    /** A customer's transfers, newest first, optionally filtered by status. */
    public function listForCustomer(int $customerId, ?string $status): array
    {
        // Only fixed SQL text is appended; the status value itself is still a placeholder.
        $sql = 'SELECT * FROM transfers WHERE customer_id = :customer_id';
        $params = ['customer_id' => $customerId];

        if ($status !== null) {
            $sql .= ' AND status = :status';
            $params['status'] = $status;
        }

        $statement = $this->database->connection()->prepare($sql . ' ORDER BY created_at DESC, id DESC');
        $statement->execute($params);

        return array_map(fn (array $row) => $this->toApi($row), $statement->fetchAll());
    }

    /**
     * Turns a database row into the JSON shape the API returns.
     * Money stays a string ("103.00") so clients never turn it into an inexact float.
     */
    private function toApi(array $row): array
    {
        return [
            'id'          => (int) $row['id'],
            'customerId'  => (int) $row['customer_id'],
            'recipientId' => (int) $row['recipient_id'],
            'amount'      => $row['amount'],
            'fee'         => $row['fee'],
            'total'       => $row['total'],
            'status'      => $row['status'],
            'createdAt'   => (new DateTimeImmutable($row['created_at']))->format(DATE_ATOM),
            'updatedAt'   => (new DateTimeImmutable($row['updated_at']))->format(DATE_ATOM),
        ];
    }

    private function toApiOrNull(array|false $row): ?array
    {
        return $row === false ? null : $this->toApi($row);
    }
}
