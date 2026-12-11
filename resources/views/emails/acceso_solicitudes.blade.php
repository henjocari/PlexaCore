<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Consulta tus solicitudes</title>
</head>
<body style="margin:0; padding:0; background:#EEF0EF; font-family:Arial, Helvetica, sans-serif;">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#EEF0EF; padding:28px 12px;">
    <tr>
        <td align="center">
            <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:560px; background:#ffffff; border-radius:16px; overflow:hidden;">
                <tr>
                    <td style="background:#16283C; padding:24px 28px; color:#ffffff;">
                        <div style="font-size:12px; letter-spacing:1.5px; text-transform:uppercase; color:#9fd8c4; font-weight:bold;">Plexa · Portal de clientes</div>
                        <div style="font-size:22px; font-weight:bold; margin-top:6px;">Consulta tus solicitudes</div>
                    </td>
                </tr>
                <tr>
                    <td style="padding:26px 28px; color:#334155; font-size:15px; line-height:1.6;">
                        <p style="margin:0 0 14px;">Hola,</p>
                        <p style="margin:0 0 20px;">Pediste ver el estado de tus PQRS y solicitudes de cotización. Usa este botón para entrar:</p>
                        <table role="presentation" cellpadding="0" cellspacing="0" style="margin:0 auto 22px;">
                            <tr>
                                <td style="background:#2f8f72; border-radius:10px;">
                                    <a href="{{ $enlace }}" target="_blank" style="display:inline-block; padding:14px 28px; color:#ffffff; font-weight:bold; text-decoration:none; font-size:15px;">Ver mis solicitudes &rarr;</a>
                                </td>
                            </tr>
                        </table>
                        <p style="margin:0 0 10px; font-size:13px; color:#64748b;">El enlace es personal y vence en {{ $dias }} días. Cuando venza, puedes pedir uno nuevo desde el portal.</p>
                        <p style="margin:0; font-size:13px; color:#64748b;">Si no pediste este correo, puedes ignorarlo: nadie más puede ver tus solicitudes.</p>
                    </td>
                </tr>
                <tr>
                    <td style="padding:14px 28px 22px; font-size:12px; color:#94a3b8; text-align:center;">
                        Este es un correo automático, por favor no respondas a esta dirección.<br>&copy; {{ date('Y') }} Plexa
                    </td>
                </tr>
            </table>
        </td>
    </tr>
</table>
</body>
</html>
