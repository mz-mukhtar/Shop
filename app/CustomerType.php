<?php

namespace App;

enum CustomerType: string
{
    case WalkIn = 'walk_in';
    case Registered = 'registered';

    /**
     * @return array<int, string>
     */
    public static function values(): array
    {
        return array_map(fn (self $type): string => $type->value, self::cases());
    }
}
