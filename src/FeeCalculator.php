<?php

declare(strict_types=1);

namespace Wiremit;

/**
 * Wiremit's fee: 3% of the amount, with a minimum fee of USD 2.00.
 *
 * Problems fixed from the original calculate_fee():
 *   1. `amount * 0.3` charged 30%, not 3%.
 *   2. `fee == 2` compared instead of assigning, so the minimum was never applied.
 *   3. `round(fee)` rounded to whole dollars, losing the cents
 *      (and Python rounds halves to even: round(2.5) is 2).
 *   4. Floating point maths is not exact for money. This version uses whole cents.
 *   5. No input checks: negative, zero, text or 3 decimal amounts were accepted.
 */
final class FeeCalculator
{
    public const FEE_PERCENT = 3;
    public const MINIMUM_FEE_CENTS = 200;

    /**
     * The fixed calculate_fee(): takes a USD amount, returns the fee as a USD string.
     * Example: calculateFee("100.00") returns "3.00".
     *
     * @throws \InvalidArgumentException for an invalid amount
     */
    public static function calculateFee(string|int|float $amount): string
    {
        return Money::fromCents(self::feeInCents(Money::toCents($amount)));
    }

    /**
     * Same rule in cents, used by the API. Pure integer maths, so it is exact.
     * Adding 50 before dividing by 100 rounds half a cent up (3.615 becomes 3.62).
     */
    public static function feeInCents(int $amountCents): int
    {
        $percentageFee = intdiv($amountCents * self::FEE_PERCENT + 50, 100);

        return max($percentageFee, self::MINIMUM_FEE_CENTS);
    }
}
