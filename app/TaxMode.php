<?php

namespace App;

enum TaxMode: string
{
    case None = 'none';
    case Vat15 = 'vat_15';
    case Tot2 = 'tot_2';
    case Tot10 = 'tot_10';
    case Custom = 'custom';

    /**
     * @return array<int, string>
     */
    public static function values(): array
    {
        return array_map(fn (self $mode): string => $mode->value, self::cases());
    }
}
