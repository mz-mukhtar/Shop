<!DOCTYPE html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"></head><body style="margin:0;background:#f4f3eb;color:#173d30;font:16px/1.55 Arial,sans-serif;padding:18px"><main style="max-width:520px;margin:auto;background:white;border-top:5px solid #195b45;padding:24px">
<h1 style="font-size:22px">{{ config('app.name') }}</h1>
<p>Use this single-use link to reset your password. It expires in {{ $ttlMinutes }} minutes. If you did not request it, ignore this email.</p>
<p lang="am">የይለፍ ቃልዎን ለመቀየር ይህን ለአንድ ጊዜ የሚያገለግል ማገናኛ ይጠቀሙ። ከ{{ $ttlMinutes }} ደቂቃ በኋላ ጊዜው ያልፋል። ካልጠየቁት ይህን መልዕክት ይተዉት።</p>
<p lang="om">Jecha icciitii keessan jijjiiruuf geessituu yeroo tokko qofa tajaajilu kana fayyadamaa. Daqiiqaa {{ $ttlMinutes }} booda yeroon isaa darba. Yoo hin gaafatin, ergaa kana dhiisaa.</p>
<p><a href="{{ $resetUrl }}" rel="noreferrer" style="display:inline-block;background:#164c3a;color:white;padding:14px 19px;border-radius:8px">Reset password / የይለፍ ቃል ቀይር / Jecha icciitii jijjiiri</a></p>
</main></body></html>
