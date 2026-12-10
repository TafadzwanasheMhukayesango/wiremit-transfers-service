<?php

declare(strict_types=1);

namespace Wiremit;

use InvalidArgumentException;

/**
 * Converts between USD amounts (like "66.67") and whole cents (like 6667).
 *
 * All money maths in this service is done in integer cents, because
 * floating point numbers cannot represent most decimals exactly
 * (in PHP, 0.1 + 0.2 gives 0.30000000000000004).
 */
final class Money
{
    /**
     * Turns a USD amount into cents. Accepts numbers or numeric strings.
     *
     * @throws InvalidArgumentException if it is not a positive amount with at most 2 decimals
     */
    public static function toCents(string|int|float $amount): int
    {
        if (is_float($amount) && !is_finite($amount)) {
            throw new InvalidArgumentException('Amount must be a valid number.');
        }

        // A float like 66.67 becomes the string "66.67", so every input is
        // checked with the same rule: digits, then optionally 1 or 2 decimals.
        // This rejects negatives, text, "1e3" and amounts like 10.005.
        $amount = (string) $amount;
        if (preg_match('/^\d{1,9}(\.\d{1,2})?$/', $amount) !== 1) {
            throw new InvalidArgumentException(
                'Amount must be a positive number with at most 2 decimal places.'
            );
        }

        // Split "66.7" into "66" and "7", then pad the cents to "70".
        [$dollars, $cents] = array_pad(explode('.', $amount), 2, '');
        $totalCents = (int) $dollars * 100 + (int) str_pad($cents, 2, '0');

        if ($totalCents === 0) {
            throw new InvalidArgumentException('Amount must be greater than zero.');
        }

        return $totalCents;
    }

    /** Formats cents as a USD string with exactly 2 decimals, e.g. 200 becomes "2.00". */
    public static function fromCents(int $cents): string
    {
        return sprintf('%d.%02d', intdiv($cents, 100), $cents % 100);
    }
}
