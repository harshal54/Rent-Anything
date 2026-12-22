@php
    $platformName = $platformName ?? \App\Models\Setting::getValue('platform_name', 'RentAnything');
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
    <title>{{ $heading }} - {{ $platformName }}</title>
</head>
<body style="margin:0;padding:0;background-color:#F7F5F8;font-family:'Segoe UI',Roboto,Helvetica,Arial,sans-serif;color:#131C2E;">
<table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="background-color:#F7F5F8;padding:36px 16px;">
    <tr>
        <td align="center">
            <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="max-width:560px;background-color:#FFFFFF;border:1px solid #E5E0EA;border-radius:24px;overflow:hidden;box-shadow:0 16px 36px rgba(19,28,46,0.12);">
                <tr>
                    <td style="background:linear-gradient(135deg,#0F1726 0%,#1D2B44 55%,#781830 100%);padding:28px 32px;text-align:center;">
                        <img src="{{ $logoSrc }}" alt="{{ $platformName }}" width="56" height="56" style="display:block;margin:0 auto 12px;border-radius:14px;border:1.5px solid rgba(232,165,184,0.45);">
                        <div style="font-size:11px;font-weight:700;letter-spacing:2px;text-transform:uppercase;color:#B8CBE0;">
                            {{ $eyebrow ?? 'MARKETPLACE UPDATE' }}
                        </div>
                        <h1 style="margin:8px 0 0;font-size:22px;line-height:1.3;color:#FFFFFF;font-weight:800;">
                            {{ $heading }}
                        </h1>
                    </td>
                </tr>
                <tr>
                    <td style="padding:30px 32px;">
                        <p style="margin:0 0 12px;font-size:16px;font-weight:700;color:#131C2E;">
                            Hello {{ $recipientName ?? 'there' }},
                        </p>
                        <p style="margin:0 0 20px;font-size:14px;line-height:1.65;color:#334460;">
                            {{ $bodyText }}
                        </p>
                        @if (!empty($details))
                            <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="background-color:#FBF0F3;border:1px solid #EFCBD6;border-radius:14px;padding:14px 18px;margin-bottom:20px;">
                                @foreach ($details as $label => $value)
                                    <tr>
                                        <td style="padding:6px 0;font-size:12.5px;font-weight:700;color:#781830;">{{ $label }}</td>
                                        <td align="right" style="padding:6px 0;font-size:13px;font-weight:800;color:#131C2E;">{{ $value }}</td>
                                    </tr>
                                @endforeach
                            </table>
                        @endif
                        <p style="margin:0;font-size:12.5px;line-height:1.6;color:#687890;">
                            Open the <strong style="color:#131C2E;">{{ $platformName }}</strong> mobile app for full details and live status updates.
                        </p>
                    </td>
                </tr>
                <tr>
                    <td style="background-color:#131C2E;padding:16px 32px;text-align:center;">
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
