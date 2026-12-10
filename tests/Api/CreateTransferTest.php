<?php

declare(strict_types=1);

namespace Wiremit\Tests\Api;

use PHPUnit\Framework\Attributes\DataProvider;

/** POST /transfers */
final class CreateTransferTest extends ApiTestCase
{
    public function testCreatesAPendingTransferWithFeeAndTotal(): void
    {
        $response = $this->request('POST', '/transfers', ['customerId' => 1, 'recipientId' => 2, 'amount' => 150]);
        $transfer = $this->json($response);

        $this->assertSame(201, $response->getStatusCode());
        $this->assertSame('/transfers/' . $transfer['id'], $response->getHeaderLine('Location'));
        $this->assertSame(1, $transfer['customerId']);
        $this->assertSame(2, $transfer['recipientId']);
        $this->assertSame('150.00', $transfer['amount']);
        $this->assertSame('4.50', $transfer['fee']);
        $this->assertSame('154.50', $transfer['total']);
        $this->assertSame('PENDING', $transfer['status']);

        // It was really saved.
        $saved = $this->json($this->request('GET', '/transfers/' . $transfer['id']));
        $this->assertSame($transfer, $saved);
    }

    public function testAppliesTheMinimumFee(): void
    {
        $transfer = $this->json($this->request('POST', '/transfers', ['customerId' => 1, 'recipientId' => 1, 'amount' => '50.00']));

        $this->assertSame('2.00', $transfer['fee']);
        $this->assertSame('52.00', $transfer['total']);
    }

    public static function invalidBodies(): array
    {
        $valid = ['customerId' => 1, 'recipientId' => 1, 'amount' => 100];

        return [
            'amount below 10'       => [['amount' => 9.99] + $valid, 'amount'],
            'amount above 1000'     => [['amount' => 1000.01] + $valid, 'amount'],
            'amount with 3 decimals'=> [['amount' => '10.005'] + $valid, 'amount'],
            'amount as text'        => [['amount' => 'ten'] + $valid, 'amount'],
            'negative amount'       => [['amount' => -50] + $valid, 'amount'],
            'amount missing'        => [['customerId' => 1, 'recipientId' => 1], 'amount'],
            'customerId as text'    => [['customerId' => '1'] + $valid, 'customerId'],
            'customerId zero'       => [['customerId' => 0] + $valid, 'customerId'],
            'recipientId missing'   => [['customerId' => 1, 'amount' => 100], 'recipientId'],
        ];
    }

    #[DataProvider('invalidBodies')]
    public function testRejectsInvalidInputWithA400(array $body, string $invalidField): void
    {
        $response = $this->request('POST', '/transfers', $body);
        $error = $this->json($response);

        $this->assertSame(400, $response->getStatusCode());
        $this->assertSame('Invalid input.', $error['error']);
        $this->assertArrayHasKey($invalidField, $error['details']);
    }

    public function testReportsEveryInvalidFieldAtOnce(): void
    {
        $error = $this->json($this->request('POST', '/transfers', []));

        $this->assertSame(['customerId', 'recipientId', 'amount'], array_keys($error['details']));
    }

    public function testRejectsABodyThatIsNotJson(): void
    {
        $response = $this->request('POST', '/transfers', 'this is not json');

        $this->assertSame(400, $response->getStatusCode());
    }

    public function testRejectsACustomerThatDoesNotExist(): void
    {
        $response = $this->request('POST', '/transfers', ['customerId' => 999, 'recipientId' => 1, 'amount' => 100]);

        $this->assertSame(400, $response->getStatusCode());
        $this->assertSame('Customer 999 does not exist.', $this->json($response)['error']);
    }

    public function testRejectsARecipientThatBelongsToAnotherCustomer(): void
    {
        // Recipient 3 is saved by customer 2, not customer 1.
        $response = $this->request('POST', '/transfers', ['customerId' => 1, 'recipientId' => 3, 'amount' => 100]);

        $this->assertSame(400, $response->getStatusCode());
        $this->assertStringContainsString('not a saved recipient', $this->json($response)['error']);
    }

    public function testARetriedRequestWithTheSameIdempotencyKeyIsNotChargedTwice(): void
    {
        $body = ['customerId' => 4, 'recipientId' => 5, 'amount' => 200];
        $headers = ['Idempotency-Key' => 'order-123'];

        $first = $this->request('POST', '/transfers', $body, $headers);
        $retry = $this->request('POST', '/transfers', $body, $headers);

        $this->assertSame(201, $first->getStatusCode());
        $this->assertSame(200, $retry->getStatusCode());
        $this->assertSame('true', $retry->getHeaderLine('Idempotent-Replayed'));
        $this->assertSame($this->json($first)['id'], $this->json($retry)['id']);
        $this->assertSame(1, $this->json($this->request('GET', '/customers/4/transfers'))['count']);
    }

    public function testReusingAnIdempotencyKeyForADifferentTransferIsRejected(): void
    {
        $headers = ['Idempotency-Key' => 'order-123'];

        $this->request('POST', '/transfers', ['customerId' => 4, 'recipientId' => 5, 'amount' => 200], $headers);
        $response = $this->request('POST', '/transfers', ['customerId' => 4, 'recipientId' => 5, 'amount' => 999], $headers);

        $this->assertSame(409, $response->getStatusCode());
    }
}
