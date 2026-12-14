<!DOCTYPE html>
<html lang="ar" dir="rtl">
<body style="font-family: Tahoma, Arial, sans-serif; direction: rtl; text-align: right; background: #F4F8F8; padding: 24px; color: #1A262B;">
<div style="max-width: 600px; margin: auto; background: #FFFFFF; border-radius: 8px; border: 1px solid #CBD8D8; overflow: hidden;">
    <div style="background: #7A5B14; color: #FFFFFF; padding: 18px 24px;"><h2 style="margin: 0; font-size: 18px;">تنبيه أمني عاجل — منصة مكان</h2></div>
    <div style="padding: 24px;">
        <p><strong>نوع التنبيه:</strong> {{ $alertType }}</p>
        <p><strong>التفاصيل:</strong> {{ $details }}</p>
        @if($ipAddress)<p><strong>IP:</strong> <code>{{ $ipAddress }}</code></p>@endif
    </div>
</div>
</body>
</html>
