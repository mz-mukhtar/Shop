<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>{{ config('app.name') }} verification code</title>
</head>
<body style="font-family: Arial, Helvetica, sans-serif; background:#f6f7f9; padding:24px; color:#1f2937;">
    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:520px;margin:0 auto;background:#ffffff;border-radius:12px;padding:32px;">
        <tr>
            <td>
                <h1 style="font-size:20px;margin:0 0 8px;">{{ config('app.name') }}</h1>
                <p style="margin:0 0 20px;font-size:14px;color:#4b5563;">
                    Use the verification code below to continue.
                    <span lang="am">ለመቀጠል ከታች ያለውን የማረጋገጫ ኮድ ይጠቀሙ።</span>
                    <span lang="om">Itti fufuuf koodii mirkaneessaa armaan gadii fayyadamaa.</span>
                </p>

                <p style="font-size:32px;letter-spacing:6px;font-weight:bold;text-align:center;background:#f3f4f6;border-radius:8px;padding:18px;margin:0 0 20px;">
                    {{ $plainCode }}
                </p>

                <p style="font-size:13px;color:#6b7280;margin:0 0 8px;">
                    This code expires in {{ $expiresInMinutes }} minutes and can only be used once.
                    <span lang="am">ይህ ኮድ ከ{{ $expiresInMinutes }} ደቂቃ በኋላ ጊዜው ያልፋል፣ ለአንድ ጊዜ ብቻ ያገለግላል።</span>
                    <span lang="om">Koodiin kun daqiiqaa {{ $expiresInMinutes }} booda yeroon isaa darba; yeroo tokko qofa tajaajila.</span>
                </p>
                <p style="font-size:13px;color:#6b7280;margin:0 0 24px;">
                    Requested for: {{ $otpCode->target_email_or_phone }}
                </p>

                <p style="font-size:12px;color:#9ca3af;margin:0;">
                    If you did not request this, you can safely ignore this message.
                </p>
            </td>
        </tr>
    </table>
</body>
</html>
