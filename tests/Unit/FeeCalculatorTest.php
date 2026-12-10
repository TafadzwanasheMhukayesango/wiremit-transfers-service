<?php

declare(strict_types=1);

namespace Wiremit\Tests\Unit;

use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Wiremit\FeeCalculator;

final class FeeCalculatorTest extends TestCase
{
    /** The five cases from the brief, plus edge cases around rounding and the minimum fee. */
    public static function feeCases(): array
    {
        return [
            // From the brief
            'USD 10.00 pays the minimum fee'       => ['10.00', '2.00'],
            'USD 50.00 pays the minimum fee'       => ['50.00', '2.00'],
            'USD 66.67 (3% is 2.0001) pays 2.00'   => ['66.67', '2.00'],
            'USD 100.00 pays 3%'                   => ['100.00', '3.00'],
            'USD 1000.00 pays 3%'                  => ['1000.00', '30.00'],
            // Extra edge cases
            'USD 70.00 is just above the minimum'  => ['70.00', '2.10'],
            'USD 120.50 rounds 3.615 up to 3.62'   => ['120.50', '3.62'],
            'USD 66.84 rounds 2.0052 to 2.01'      => ['66.84', '2.01'],
        ];
    }

    #[DataProvider('feeCases')]
    public function testCalculatesTheCorrectFee(string $amount, string $expectedFee): void
    {
        $this->assertSame($expectedFee, FeeCalculator::calculateFee($amount));
    }

    public function testAcceptsNumbersAsWellAsStrings(): void
    {
        $this->assertSame('3.00', FeeCalculator::calculateFee(100));
        $this->assertSame('2.00', FeeCalculator::calculateFee(66.67));
        $this->assertSame('30.00', FeeCalculator::calculateFee(1000.0));
    }

    public function testWorksInCentsForTheApi(): void
    {
        $this->assertSame(200, FeeCalculator::feeInCents(1000));    // USD 10.00
        $this->assertSame(362, FeeCalculator::feeInCents(12050));   // USD 120.50
        $this->assertSame(3000, FeeCalculator::feeInCents(100000)); // USD 1000.00
    }

    public static function invalidAmounts(): array
    {
        return [
            'negative'           => ['-50'],
            'zero'               => ['0'],
            'zero with decimals' => ['0.00'],
            'text'               => ['abc'],
            'empty'              => [''],
            'three decimals'     => ['10.005'],
            'scientific'         => ['1e3'],
            'negative float'     => [-10.5],
            'not a number'       => [NAN],
        ];
    }

    #[DataProvider('invalidAmounts')]
    public function testRejectsInvalidAmounts(string|float $amount): void
    {
        $this->expectException(InvalidArgumentException::class);

        FeeCalculator::calculateFee($amount);
    }
}
