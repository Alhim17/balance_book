<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Kode OTP BalanceBook</title>
</head>
<body style="margin:0;padding:24px;background:#f4f5f7;font-family:-apple-system,Segoe UI,Roboto,Helvetica,Arial,sans-serif;color:#1f2430;">
    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:520px;margin:0 auto;background:#ffffff;border-radius:16px;padding:32px;">
        <tr>
            <td>
                <p style="margin:0 0 4px;font-size:13px;letter-spacing:2px;text-transform:uppercase;color:#7a8290;">BalanceBook</p>
                <h1 style="margin:0 0 16px;font-size:22px;">Kode verifikasi pendaftaran</h1>

                <p style="margin:0 0 16px;font-size:15px;line-height:1.6;">
                    Halo {{ $recipientName }}, gunakan kode di bawah ini untuk menyelesaikan pendaftaran akun BalanceBook Anda.
                </p>

                <p style="margin:24px 0;text-align:center;font-size:34px;font-weight:700;letter-spacing:10px;background:#f0f4ff;border-radius:12px;padding:18px 0;color:#2b4bcc;">
                    {{ $code }}
                </p>

                <p style="margin:0 0 8px;font-size:14px;line-height:1.6;">
                    Kode ini berlaku <strong>{{ $expiryMinutes }} menit</strong> dan hanya bisa dipakai satu kali.
                </p>
                <p style="margin:0;font-size:14px;line-height:1.6;color:#7a8290;">
                    Kalau Anda tidak merasa mendaftar di BalanceBook, abaikan email ini.
                </p>
            </td>
        </tr>
    </table>

    <p style="max-width:520px;margin:16px auto 0;font-size:12px;color:#9aa1ad;text-align:center;">
        Email otomatis dari BalanceBook. Mohon tidak membalas email ini.
    </p>
</body>
</html>
