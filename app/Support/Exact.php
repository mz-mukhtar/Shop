<?php

namespace App\Support;

use InvalidArgumentException;
use OverflowException;

/** P-04/Q-01/M-01: decimal strings at boundaries, checked integers internally. */
final class Exact
{
    public const QUANTITY_MAX = 1_000_000_000;

    public const MONEY_MAX = 9_999_999_999;

    public const COST_MAX = 999_999_999_999;

    public const POLICY = 'p04-2026-11-15';

    public static function parse(mixed $text, int $scale, int $maximum): int
    {
        if (PHP_INT_SIZE !== 8 || $scale < 0 || $scale > 4 || ! is_string($text)
            || ! preg_match('/\A[0-9]{1,20}'.($scale ? '(?:\.[0-9]{1,'.$scale.'})?' : '').'\z/', $text)) {
            throw new InvalidArgumentException('inventory.invalid_number');
        }
        [$whole, $fraction] = array_pad(explode('.', $text), 2, '');
        $digits = ltrim($whole.str_pad($fraction, $scale, '0'), '0') ?: '0';
        $limit = (string) $maximum;
        if (strlen($digits) > strlen($limit) || (strlen($digits) === strlen($limit) && strcmp($digits, $limit) > 0)) {
            throw new OverflowException('inventory.numeric_bound');
        }

        return (int) $digits;
    }

    public static function quantity(mixed $text, string $unit, bool $allowZero = false): int
    {
        if (! in_array($unit, ['pcs', 'kg'], true)) {
            throw new InvalidArgumentException('inventory.invalid_unit');
        }
        if ($unit === 'pcs' && (! is_string($text) || ! preg_match('/\A[0-9]+\z/', $text))) {
            throw new InvalidArgumentException('inventory.whole_pieces');
        }
        $value = self::parse($text, 3, self::QUANTITY_MAX);
        if (! $allowZero && $value === 0) {
            throw new InvalidArgumentException('inventory.positive_quantity');
        }

        return $value;
    }

    public static function add(int $a, int $b, int $maximum = PHP_INT_MAX): int
    {
        if ($a < 0 || $b < 0 || $a > $maximum || $b > $maximum - $a) {
            throw new OverflowException('inventory.numeric_bound');
        }

        return $a + $b;
    }

    /** Exact quotient/remainder without constructing the potentially overflowing product. @return array{int,int} */
    public static function floorDivRem(int $a, int $b, int $divisor): array
    {
        if ($a < 0 || $b < 0 || $divisor <= 0) {
            throw new InvalidArgumentException('inventory.invalid_number');
        }
        $partQuotient = intdiv($a, $divisor);
        $partRemainder = $a % $divisor;
        $quotient = $remainder = 0;
        while ($b > 0) {
            if ($b % 2 === 1) {
                $quotient = self::add($quotient, $partQuotient);
                if ($remainder >= $divisor - $partRemainder) {
                    $quotient = self::add($quotient, 1);
                    $remainder -= $divisor - $partRemainder;
                } else {
                    $remainder += $partRemainder;
                }
            }
            $b = intdiv($b, 2);
            if ($b > 0) {
                $partQuotient = self::add($partQuotient, $partQuotient);
                if ($partRemainder >= $divisor - $partRemainder) {
                    $partQuotient = self::add($partQuotient, 1);
                    $partRemainder -= $divisor - $partRemainder;
                } else {
                    $partRemainder += $partRemainder;
                }
            }
        }

        return [$quotient, $remainder];
    }

    public static function rounded(int $a, int $b, int $divisor, int $maximum = PHP_INT_MAX): int
    {
        [$quotient, $remainder] = self::floorDivRem($a, $b, $divisor);

        return self::add($quotient, $remainder >= $divisor - $remainder ? 1 : 0, $maximum);
    }

    /** Stable input order resolves equal remainders. @param list<int> $weights @return list<int> */
    public static function allocate(int $budget, array $weights): array
    {
        if (! array_is_list($weights)) {
            throw new InvalidArgumentException('inventory.invalid_number');
        }
        self::add(0, $budget, self::COST_MAX);
        $sum = 0;
        foreach ($weights as $weight) {
            $sum = self::add($sum, $weight, self::COST_MAX);
        }
        if ($sum === 0) {
            if ($budget !== 0) {
                throw new InvalidArgumentException('inventory.zero_weights');
            }

            return array_fill(0, count($weights), 0);
        }
        $shares = $remainders = [];
        $allocated = 0;
        foreach ($weights as $index => $weight) {
            [$shares[$index], $remainders[$index]] = self::floorDivRem($budget, $weight, $sum);
            $allocated = self::add($allocated, $shares[$index], self::COST_MAX);
        }
        $order = array_keys($weights);
        usort($order, fn (int $a, int $b): int => ($remainders[$b] <=> $remainders[$a]) ?: ($a <=> $b));
        for ($i = 0; $i < $budget - $allocated; $i++) {
            $shares[$order[$i]]++;
        }

        return $shares;
    }

    public static function format(int $value, int $scale): string
    {
        if ($scale < 0 || $scale > 4 || $value === PHP_INT_MIN) {
            throw new InvalidArgumentException('inventory.invalid_number');
        }
        $magnitude = abs($value);
        $divisor = 10 ** $scale;

        return ($value < 0 ? '-' : '').intdiv($magnitude, $divisor).($scale ? '.'.str_pad((string) ($magnitude % $divisor), $scale, '0', STR_PAD_LEFT) : '');
    }

    public static function quantityText(int $value, string $unit): string
    {
        return $unit === 'pcs' && $value % 1000 === 0 ? (string) intdiv($value, 1000) : self::format($value, 3);
    }

    /** Pure M-01 formula only; does not post sales or implement price overrides. @return array{net:int,tax:int,total:int} */
    public static function tax(int $priceMinor, int $quantityMilli, int $ratePercent4, string $mode): array
    {
        self::add(0, $priceMinor, self::MONEY_MAX);
        self::add(0, $quantityMilli, self::QUANTITY_MAX);
        self::add(0, $ratePercent4, 1_000_000);
        $amount = self::rounded($priceMinor, $quantityMilli, 1000, self::MONEY_MAX);
        $tax = match ($mode) {
            'off' => 0,
            'added' => self::rounded($amount, $ratePercent4, 1_000_000, self::MONEY_MAX),
            'included' => self::rounded($amount, $ratePercent4, 1_000_000 + $ratePercent4, self::MONEY_MAX),
            default => throw new InvalidArgumentException('inventory.invalid_number'),
        };

        return ['net' => $mode === 'included' ? $amount - $tax : $amount, 'tax' => $tax,
            'total' => $mode === 'added' ? self::add($amount, $tax, self::MONEY_MAX) : $amount];
    }

    /** @return array{cogs_minor:int,bridge_cost4:int} */
    public static function postedCost(int $cost4): array
    {
        self::add(0, $cost4, self::COST_MAX);
        $posted = self::rounded($cost4, 1, 100, self::MONEY_MAX);

        return ['cogs_minor' => $posted, 'bridge_cost4' => $posted * 100 - $cost4];
    }
}
