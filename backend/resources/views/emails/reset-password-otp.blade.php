@php
    $iconPath = public_path('images/brand-icon.png');
    $logoSrc = isset($message) && file_exists($iconPath)
        ? $message->embed($iconPath)
        : asset('images/brand-icon.png');
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Password Reset OTP - {{ $platformName }}</title>
</head>
<body style="margin:0;padding:0;background-color:#F7F5F8;font-family:'Segoe UI',Roboto,Helvetica,Arial,sans-serif;color:#131C2E;">
<table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="background-color:#F7F5F8;padding:36px 16px;">
    <tr>
        <td align="center">
            <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="max-width:560px;background-color:#FFFFFF;border:1px solid #E5E0EA;border-radius:24px;overflow:hidden;box-shadow:0 16px 36px rgba(19,28,46,0.12);">
                <tr>
                    <td style="background:linear-gradient(135deg,#0F1726 0%,#1D2B44 52%,#781830 100%);padding:32px;text-align:center;">
                        <img src="{{ $logoSrc }}" alt="{{ $platformName }}" width="64" height="64" style="display:block;margin:0 auto 14px;border-radius:16px;border:1.5px solid rgba(232,165,184,0.45);box-shadow:0 8px 20px rgba(0,0,0,0.28);">
                        <div style="font-size:11px;font-weight:700;letter-spacing:2.2px;text-transform:uppercase;color:#B8CBE0;">
                            PASSWORD RECOVERY
                        </div>
                        <h1 style="margin:8px 0 4px;font-size:24px;line-height:1.25;color:#FFFFFF;font-weight:800;">
                            {{ $platformName }}
                        </h1>
                        <p style="margin:0;font-size:13px;color:#E8A5B8;font-weight:600;">
                            Reset Your Account Password
                        </p>
                    </td>
                </tr>
                <tr>
                    <td style="padding:32px;">
                        <p style="margin:0 0 12px;font-size:17px;font-weight:800;color:#131C2E;">
                            Hello {{ $user->name }},
                        </p>
                        <p style="margin:0 0 24px;font-size:14px;line-height:1.65;color:#334460;">
                            We received a request to reset your <strong style="color:#131C2E;">{{ $platformName }}</strong> password. Enter the 6-digit OTP below in the mobile app to set a new password:
                        </p>
                        <div style="background-color:#FBF0F3;border:1.5px dashed #A32244;border-radius:16px;padding:24px 16px;text-align:center;margin-bottom:24px;">
                            <div style="font-size:11px;letter-spacing:1.8px;text-transform:uppercase;color:#781830;font-weight:800;margin-bottom:10px;">
                                YOUR 6-DIGIT RESET OTP
                            </div>
                            <div style="font-family:'Courier New',Courier,monospace;font-size:38px;font-weight:800;letter-spacing:10px;color:#A32244;">
                                {{ $otpCode }}
                            </div>
                        </div>
                        <div style="background-color:#EEF2F7;border-left:3px solid #243550;border-radius:8px;padding:12px 14px;margin-bottom:16px;">
                            <p style="margin:0;font-size:13px;line-height:1.55;color:#334460;">
                                This reset code expires in <strong style="color:#131C2E;">{{ $expiresMinutes }} minutes</strong> and allows up to 5 attempts.
                            </p>
                        </div>
                        <p style="margin:0;font-size:12.5px;line-height:1.6;color:#687890;">
                            If you did not request a password reset, no further action is needed and your password remains unchanged.
                        </p>
                    </td>
                </tr>
                <tr>
                    <td style="background-color:#131C2E;padding:18px 32px;text-align:center;">
                        <p style="margin:0;font-size:12px;color:#B8CBE0;">
                            &copy; {{ date('Y') }} <strong style="color:#FFFFFF;">{{ $platformName }}</strong>. All rights reserved.
                        </p>
                    </td>
                </tr>
            </table>
        </td>
    </tr>
</table>
</body>
</html>
