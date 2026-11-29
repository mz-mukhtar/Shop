<!DOCTYPE html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"></head><body style="margin:0;background:#f4f3eb;color:#173d30;font:16px/1.55 Arial,sans-serif;padding:18px"><main style="max-width:520px;margin:auto;background:white;border-top:5px solid #195b45;padding:24px"><h1 style="font-size:22px">{{ config('app.name') }}</h1>
<p>You have been invited to a shop account. Use this single-use link to choose your password within {{ $ttlMinutes }} minutes. Email verification and shop activation are required before retail access.</p>
<p lang="am">ወደ ሱቅ መለያ ተጋብዘዋል። በ{{ $ttlMinutes }} ደቂቃ ውስጥ የይለፍ ቃልዎን ለመምረጥ ይህን ማገናኛ ይጠቀሙ። የኢሜይል ማረጋገጫና የሱቅ ማንቃት ያስፈልጋሉ።</p>
<p lang="om">Gara herrega suuqii affeeramtaniittu. Daqiiqaa {{ $ttlMinutes }} keessatti jecha icciitii filachuuf geessituu kana fayyadamaa. Imeelii mirkaneessuu fi suuqii hojiitti galchuun barbaachisa.</p>
<a href="{{ $resetUrl }}" rel="noreferrer" style="display:inline-block;background:#164c3a;color:white;padding:14px 19px;border-radius:8px">Accept invitation / ግብዣውን ተቀበል / Affeerraa fudhadhu</a></main></body></html>
