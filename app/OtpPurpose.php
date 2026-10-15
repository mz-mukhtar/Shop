<?php

namespace App;

enum OtpPurpose: string
{
    case VerifyEmail = 'verify_email';
    case ResetPassword = 'reset_password';
    case RecoverEmail = 'recover_email';

    /**
     * @return array<int, string>
     */
    public static function values(): array
    {
        return array_map(fn (self $purpose): string => $purpose->value, self::cases());
    }
}
