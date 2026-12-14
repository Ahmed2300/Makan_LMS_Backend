<!DOCTYPE html>
<html lang="ar" dir="rtl">
<body style="font-family: Tahoma, Arial, sans-serif; direction: rtl; text-align: right; background: #F4F8F8; padding: 24px; color: #1A262B;">
<div style="max-width: 600px; margin: auto; background: #FFFFFF; border-radius: 8px; border: 1px solid #CBD8D8; overflow: hidden;">
    <div style="background: #033E4E; color: #FFFFFF; padding: 18px 24px;"><h2 style="margin: 0; font-size: 18px;">منصة مكان التعليمية</h2></div>
    <div style="padding: 24px;">
        <p>مرحباً <strong>{{ $recipientName }}</strong> ({{ $roleLabelAr }})،</p>
        <p>شكراً لتسجيلك في منصة مكان. رابط التفعيل صالح لمدة 24 ساعة:</p>
        <p style="margin: 20px 0;"><a href="{{ $verificationUrl }}" style="background: #0A6F6D; color: #FFFFFF; padding: 10px 18px; text-decoration: none; border-radius: 6px;">تأكيد البريد الإلكتروني</a></p>
    </div>
</div>
</body>
</html>
