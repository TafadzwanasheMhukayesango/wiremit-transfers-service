<?php

declare(strict_types=1);

namespace Wiremit\Tests\Api;

/** GET /transfers/{id}, PATCH /transfers/{id}/cancel and GET /customers/{id}/transfers */
final class TransferLookupTest extends ApiTestCase
{
    public function testGetsATransferById(): void
    {
        $response = $this->request('GET', '/transfers/1');
        $transfer = $this->json($response);

        $this->assertSame(200, $response->getStatusCode());
        $this->assertSame(1, $transfer['id']);
        $this->assertSame('250.00', $transfer['amount']);
        $this->assertSame('PAID', $transfer['status']);
    }

    public function testReturns404ForATransferThatDoesNotExist(): void
    {
        $this->assertSame(404, $this->request('GET', '/transfers/999')->getStatusCode());
        $this->assertSame(404, $this->request('GET', '/transfers/abc')->getStatusCode());
    }

    public function testCancelsAPendingTransfer(): void
    {
        $response = $this->request('PATCH', '/transfers/3/cancel'); // transfer 3 is PENDING

        $this->assertSame(200, $response->getStatusCode());
        $this->assertSame('CANCELLED', $this->json($response)['status']);
        $this->assertSame('CANCELLED', $this->json($this->request('GET', '/transfers/3'))['status']);
    }

    public function testCannotCancelTheSameTransferTwice(): void
    {
        $this->request('PATCH', '/transfers/3/cancel');
        $response = $this->request('PATCH', '/transfers/3/cancel');

        $this->assertSame(409, $response->getStatusCode());
    }

    public function testCannotCancelATransferThatIsAlreadyPaid(): void
    {
        $response = $this->request('PATCH', '/transfers/1/cancel'); // transfer 1 is PAID

        $this->assertSame(409, $response->getStatusCode());
        $this->assertSame('Transfer 1 is PAID. Only PENDING transfers can be cancelled.', $this->json($response)['error']);
    }

    public function testCancellingATransferThatDoesNotExistReturns404(): void
    {
        $this->assertSame(404, $this->request('PATCH', '/transfers/999/cancel')->getStatusCode());
    }

    public function testListsACustomersTransfersNewestFirst(): void
    {
        $response = $this->request('GET', '/customers/1/transfers');
        $body = $this->json($response);

        $this->assertSame(200, $response->getStatusCode());
        $this->assertSame(5, $body['count']);
        $this->assertSame([3, 2, 1, 11, 10], array_column($body['transfers'], 'id'));
    }

    public function testFiltersByStatus(): void
    {
        $body = $this->json($this->request('GET', '/customers/1/transfers?status=PAID'));

        $this->assertSame(3, $body['count']);
        $this->assertSame(['PAID'], array_unique(array_column($body['transfers'], 'status')));
    }

    public function testStatusFilterIgnoresLetterCase(): void
    {
        $body = $this->json($this->request('GET', '/customers/1/transfers?status=pending'));

        $this->assertSame([3], array_column($body['transfers'], 'id'));
    }

    public function testRejectsAnUnknownStatus(): void
    {
        $this->assertSame(400, $this->request('GET', '/customers/1/transfers?status=DONE')->getStatusCode());
    }

    public function testReturns404ForACustomerThatDoesNotExist(): void
    {
        $this->assertSame(404, $this->request('GET', '/customers/999/transfers')->getStatusCode());
    }

    public function testACustomerWithNoTransfersGetsAnEmptyList(): void
    {
        $body = $this->json($this->request('GET', '/customers/4/transfers'));

        $this->assertSame(['count' => 0, 'transfers' => []], $body);
    }
}
