<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Verify your email address | BrightPath</title>
</head>
<body style="margin:0;padding:0;background-color:#f8f9fc;">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="background-color:#f8f9fc;">
<tr>
<td align="center" style="padding:24px 12px;">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="max-width:600px;width:100%;">
<tr>
<td style="padding:0 8px 16px 8px;font-family:Georgia, 'Times New Roman', serif;font-size:26px;line-height:32px;font-weight:bold;color:#1b2550;">BrightPath</td>
</tr>
<tr>
<td style="background-color:#ffffff;padding:32px 28px;font-family:Arial, Helvetica, sans-serif;font-size:16px;line-height:24px;color:#44526e;">
<p style="margin:0 0 16px 0;color:#44526e;">{{ $greeting }}</p>
<p style="margin:0 0 16px 0;color:#44526e;">Welcome to BrightPath! We're excited to be part of your learning and coaching journey.</p>
<p style="margin:0 0 24px 0;color:#44526e;">Please verify your email address to confirm your account and unlock features that require email verification.</p>
<table role="presentation" cellpadding="0" cellspacing="0" border="0" style="margin:0 0 24px 0;">
<tr>
<td align="center" height="48" style="background-color:#1b2550;border-radius:6px;height:48px;">
<a href="{{ $verificationUrl }}" style="display:inline-block;padding:12px 28px;font-family:Arial, Helvetica, sans-serif;font-size:16px;line-height:24px;font-weight:bold;color:#ffffff;text-decoration:none;">Verify email address</a>
</td>
</tr>
</table>
<p style="margin:0 0 8px 0;color:#44526e;">If the button doesn't work, copy and paste this link into your browser:</p>
<p style="margin:0 0 24px 0;color:#44526e;word-break:break-all;">{{ $verificationUrl }}</p>
<p style="margin:0 0 16px 0;color:#44526e;">This verification link expires in 60 minutes.</p>
<p style="margin:0 0 24px 0;color:#44526e;">If you didn't create a BrightPath account or request this email, you can safely ignore this message.</p>
<p style="margin:0;color:#44526e;">See you on BrightPath,<br>The BrightPath Team</p>
</td>
</tr>
</table>
</td>
</tr>
</table>
</body>
</html>
