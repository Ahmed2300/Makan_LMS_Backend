<!DOCTYPE html>
<html lang="ar" dir="rtl">
<body style="font-family: Tahoma, Arial, sans-serif; direction: rtl; text-align: right; background: #F4F8F8; padding: 24px; color: #1A262B;">
<div style="max-width: 600px; margin: auto; background: #FFFFFF; border-radius: 8px; border: 1px solid #CBD8D8; overflow: hidden;">
    <div style="background: #033E4E; color: #FFFFFF; padding: 18px 24px;"><h2 style="margin: 0; font-size: 18px;">منصة مكان التعليمية — تم تفعيل حسابك</h2></div>
    <div style="padding: 24px;">
        <p>أهلاً بك <strong>{{ $recipientName }}</strong>، تم اعتماد وتفعيل حسابك بنجاح.</p>
        <p><strong>كودك التعريفي:</strong> <code>{{ $displayCode }}</code></p>
        @if($referralUrl)<p><strong>رابط الإحالة:</strong> <a href="{{ $referralUrl }}">{{ $referralUrl }}</a></p>@endif
    </div>
</div>
</body>
</html>
