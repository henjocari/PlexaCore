@php
    $c = $cotizacion;

    $estadoTxt = $c->estado === 'En Gestion' ? 'En gestión' : $c->estado;
    $colorEstado = [
        'Radicado'   => ['#2c6aa3', '#e8f1fa'],
        'En Gestion' => ['#b07a0c', '#fdf5e3'],
        'Cotizado'   => ['#2f7a25', '#eaf7e6'],
        'Cerrado'    => ['#64748b', '#f1f4f7'],
    ][$c->estado] ?? ['#2c6aa3', '#e8f1fa'];

    if ($destino === 'empresa') {
        $titulo = 'Nueva solicitud de cotización';
        $intro  = 'El cliente <strong>' . e($c->empresa) . '</strong> solicitó una cotización de tarifa de transporte desde el portal de clientes. A continuación encontrarás el detalle completo.';
    } elseif ($destino === 'solicitante') {
        $titulo = '¡Recibimos tu solicitud de cotización!';
        $intro  = 'Hola <strong>' . e($c->nombre) . '</strong>, tu solicitud de cotización fue radicada correctamente. Nuestro equipo de Servicio al Cliente la revisará y te enviará la tarifa a este mismo correo. Guarda tu número de radicado para hacer seguimiento.';
    } else {
        $titulo = 'Tu cotización tiene novedades';
        $intro  = 'Hola <strong>' . e($c->nombre) . '</strong>, el estado de tu solicitud de cotización cambió a <strong>' . e($estadoTxt) . '</strong>.';
    }

    $logoPath = public_path('img/logo.png');
    $logo = (isset($message) && is_file($logoPath)) ? $message->embed($logoPath) : null;
@endphp
<!DOCTYPE html>
<html lang="es" xmlns="http://www.w3.org/1999/xhtml">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta http-equiv="X-UA-Compatible" content="IE=edge">
    <meta name="x-apple-disable-message-reformatting">
    <title>{{ $titulo }}</title>
    <!--[if mso]><style>table,td{font-family:Arial,Helvetica,sans-serif !important;}</style><![endif]-->
    <style>
        @media only screen and (max-width: 620px) {
            .container { width: 100% !important; }
            .px { padding-left: 20px !important; padding-right: 20px !important; }
            .col { display: block !important; width: auto !important; }
            .h1 { font-size: 22px !important; }
        }
    </style>
</head>
<body style="margin:0; padding:0; background-color:#eef2f5; -webkit-text-size-adjust:100%; -ms-text-size-adjust:100%;">

<div style="display:none; max-height:0; overflow:hidden; mso-hide:all; font-size:1px; color:#eef2f5;">
    {{ $c->radicado }} · {{ $c->origen }} → {{ $c->destino }} · {{ $c->empresa }}
</div>

<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="background-color:#eef2f5;">
    <tr>
        <td align="center" style="padding:32px 12px;">

            <table role="presentation" class="container" width="600" cellpadding="0" cellspacing="0" border="0" style="width:600px; max-width:600px;">

                <!-- LOGO -->
                <tr>
                    <td align="center" style="padding:0 0 18px;">
                        @if($logo)
                            <img src="{{ $logo }}" alt="PLEXA" width="170" style="display:block; width:170px; max-width:170px; height:auto; border:0;">
                        @else
                            <span style="font-family:Arial,Helvetica,sans-serif; font-size:26px; font-weight:bold; letter-spacing:3px; color:#378E77;">PLEXA</span>
                        @endif
                    </td>
                </tr>

                <!-- HEADER -->
                <tr>
                    <td bgcolor="#378E77" style="background-color:#378E77; background-image:linear-gradient(120deg,#378E77 0%,#248b6f 45%,#16283c 100%); border-radius:18px 18px 0 0; padding:34px 40px 30px;" class="px">
                        <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0">
                            <tr>
                                <td style="font-family:Arial,Helvetica,sans-serif; font-size:12px; letter-spacing:2px; text-transform:uppercase; color:#c9f2e4; font-weight:bold; padding-bottom:10px;">
                                    Plexa &nbsp;·&nbsp; Cotización de tarifas
                                </td>
                            </tr>
                            <tr>
                                <td class="h1" style="font-family:Arial,Helvetica,sans-serif; font-size:26px; line-height:32px; font-weight:bold; color:#ffffff;">
                                    {{ $titulo }}
                                </td>
                            </tr>
                            <tr>
                                <td style="padding-top:18px;">
                                    <table role="presentation" cellpadding="0" cellspacing="0" border="0">
                                        <tr>
                                            <td style="background-color:#ffffff; border-radius:12px; padding:12px 18px;">
                                                <span style="font-family:Arial,Helvetica,sans-serif; font-size:10px; letter-spacing:1.5px; text-transform:uppercase; color:#8a94a6; font-weight:bold; display:block;">N° de radicado</span>
                                                <span style="font-family:'Courier New',Courier,monospace; font-size:19px; font-weight:bold; color:#1d6b57; letter-spacing:.5px;">{{ $c->radicado }}</span>
                                            </td>
                                        </tr>
                                    </table>
                                </td>
                            </tr>
                        </table>
                    </td>
                </tr>

                <!-- BODY -->
                <tr>
                    <td bgcolor="#ffffff" style="background-color:#ffffff; padding:32px 40px 10px;" class="px">

                        <p style="margin:0 0 22px; font-family:Arial,Helvetica,sans-serif; font-size:15px; line-height:24px; color:#334155;">
                            {!! $intro !!}
                        </p>

                        <!-- Estado -->
                        <table role="presentation" cellpadding="0" cellspacing="0" border="0" style="margin-bottom:24px;">
                            <tr>
                                <td style="background-color:#eaf5f1; border-radius:30px; padding:7px 14px; font-family:Arial,Helvetica,sans-serif; font-size:12px; font-weight:bold; color:#378E77;">
                                    ● Cotización de tarifa
                                </td>
                                <td width="8" style="font-size:0; line-height:0;">&nbsp;</td>
                                <td style="background-color:{{ $colorEstado[1] }}; border-radius:30px; padding:7px 14px; font-family:Arial,Helvetica,sans-serif; font-size:12px; font-weight:bold; color:{{ $colorEstado[0] }};">
                                    {{ $estadoTxt }}
                                </td>
                            </tr>
                        </table>

                        @if($destino === 'actualizacion' && $c->respuesta)
                            <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="margin-bottom:24px;">
                                <tr>
                                    <td style="border-left:4px solid #378E77; background-color:#eaf5f1; border-radius:0 12px 12px 0; padding:16px 20px;">
                                        <span style="font-family:Arial,Helvetica,sans-serif; font-size:11px; letter-spacing:1.2px; text-transform:uppercase; color:#378E77; font-weight:bold;">Respuesta de Servicio al Cliente</span>
                                        <p style="margin:8px 0 0; font-family:Arial,Helvetica,sans-serif; font-size:14px; line-height:22px; color:#16283c;">{!! nl2br(e($c->respuesta)) !!}</p>
                                    </td>
                                </tr>
                            </table>
                        @endif

                        <!-- Trayecto -->
                        <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="border:1px solid #e6eaf0; border-radius:14px; margin-bottom:22px;">
                            <tr>
                                <td class="col" width="44%" valign="top" style="padding:18px 20px;">
                                    <span style="display:block; font-family:Arial,Helvetica,sans-serif; font-size:10px; letter-spacing:1.2px; text-transform:uppercase; color:#8a94a6; font-weight:bold;">Origen</span>
                                    <span style="display:block; margin-top:4px; font-family:Arial,Helvetica,sans-serif; font-size:17px; color:#16283c; font-weight:bold;">{{ $c->origen }}</span>
                                </td>
                                <td class="col" width="12%" align="center" valign="middle" style="font-family:Arial,Helvetica,sans-serif; font-size:22px; color:#378E77; font-weight:bold;">&rarr;</td>
                                <td class="col" width="44%" valign="top" style="padding:18px 20px;">
                                    <span style="display:block; font-family:Arial,Helvetica,sans-serif; font-size:10px; letter-spacing:1.2px; text-transform:uppercase; color:#8a94a6; font-weight:bold;">Destino</span>
                                    <span style="display:block; margin-top:4px; font-family:Arial,Helvetica,sans-serif; font-size:17px; color:#16283c; font-weight:bold;">{{ $c->destino }}</span>
                                </td>
                            </tr>
                            <tr>
                                <td colspan="3" style="padding:0 20px;"><div style="border-top:1px solid #eef1f5; font-size:0; line-height:0;">&nbsp;</div></td>
                            </tr>
                            <tr>
                                <td colspan="3" style="padding:14px 20px 6px; font-family:Arial,Helvetica,sans-serif; font-size:10px; letter-spacing:1.2px; text-transform:uppercase; color:#8a94a6; font-weight:bold;">Ruta solicitada</td>
                            </tr>
                            <tr>
                                <td colspan="3" style="padding:0 20px 16px; font-family:Arial,Helvetica,sans-serif; font-size:14px; line-height:22px; color:#16283c; font-weight:bold;">{{ $c->ruta }}</td>
                            </tr>
                            @if($c->observaciones)
                                <tr>
                                    <td colspan="3" style="padding:0 20px;"><div style="border-top:1px solid #eef1f5; font-size:0; line-height:0;">&nbsp;</div></td>
                                </tr>
                                <tr>
                                    <td colspan="3" style="padding:14px 20px 6px; font-family:Arial,Helvetica,sans-serif; font-size:10px; letter-spacing:1.2px; text-transform:uppercase; color:#8a94a6; font-weight:bold;">Observaciones / requerimientos</td>
                                </tr>
                                <tr>
                                    <td colspan="3" style="padding:0 20px 18px; font-family:Arial,Helvetica,sans-serif; font-size:14px; line-height:22px; color:#475569;">{!! nl2br(e($c->observaciones)) !!}</td>
                                </tr>
                            @endif
                        </table>

                        <!-- Datos del solicitante -->
                        @php
                            $campos = [
                                ['Cliente / empresa', $c->empresa . ($c->nit_cliente ? ' · NIT ' . $c->nit_cliente : '')],
                                ['Solicitante', $c->nombre],
                                ['Correo', $c->email],
                                ['Celular', $c->celular],
                                ['Fecha de solicitud', optional($c->created_at)->format('d/m/Y h:i a')],
                                ['Estado', $estadoTxt],
                            ];
                        @endphp
                        <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="background-color:#f8fafc; border-radius:14px; margin-bottom:26px;">
                            @foreach(array_chunk($campos, 2) as $fila)
                                <tr>
                                    @foreach($fila as $f)
                                        <td class="col" width="50%" valign="top" style="padding:14px 20px; {{ !$loop->parent->last ? 'border-bottom:1px solid #eef1f5;' : '' }}">
                                            <span style="display:block; font-family:Arial,Helvetica,sans-serif; font-size:10px; letter-spacing:1.2px; text-transform:uppercase; color:#8a94a6; font-weight:bold;">{{ $f[0] }}</span>
                                            <span style="display:block; margin-top:4px; font-family:Arial,Helvetica,sans-serif; font-size:14px; color:#16283c; font-weight:bold; word-break:break-word;">{{ $f[1] }}</span>
                                        </td>
                                    @endforeach
                                </tr>
                            @endforeach
                        </table>

                        @if($destino === 'empresa')
                            <table role="presentation" cellpadding="0" cellspacing="0" border="0" align="center" style="margin:0 auto 30px;">
                                <tr>
                                    <td align="center" bgcolor="#378E77" style="border-radius:12px; background-color:#378E77;">
                                        <a href="{{ route('silogtran.cotizaciones', ['busqueda' => $c->radicado]) }}" target="_blank"
                                           style="display:inline-block; padding:14px 28px; font-family:Arial,Helvetica,sans-serif; font-size:14px; font-weight:bold; color:#ffffff; text-decoration:none; border-radius:12px;">
                                            Gestionar en Plexa Core &rarr;
                                        </a>
                                    </td>
                                    <td width="10">&nbsp;</td>
                                    <td align="center" style="border-radius:12px; border:2px solid #378E77;">
                                        <a href="mailto:{{ $c->email }}?subject={{ rawurlencode('Cotización ' . $c->radicado . ' · ' . $c->origen . ' - ' . $c->destino) }}"
                                           style="display:inline-block; padding:12px 22px; font-family:Arial,Helvetica,sans-serif; font-size:14px; font-weight:bold; color:#378E77; text-decoration:none; border-radius:12px;">
                                            Responder
                                        </a>
                                    </td>
                                </tr>
                            </table>
                        @else
                            @php
                                $pasos = ['Radicado', 'En Gestion', 'Cotizado'];
                                $actual = array_search($c->estado, $pasos);
                                if ($c->estado === 'Cerrado') { $actual = 2; }
                                if ($actual === false) { $actual = 0; }
                            @endphp
                            <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="margin-bottom:30px;">
                                <tr>
                                    @foreach($pasos as $i => $paso)
                                        <td align="center" width="33%" style="font-family:Arial,Helvetica,sans-serif;">
                                            <table role="presentation" cellpadding="0" cellspacing="0" border="0" align="center">
                                                <tr>
                                                    <td align="center" width="34" height="34" style="width:34px; height:34px; border-radius:17px; font-size:14px; font-weight:bold; {{ $i <= $actual ? 'background-color:#378E77; color:#ffffff;' : 'background-color:#e9eef3; color:#a3adbb;' }}">
                                                        {{ $i < $actual ? '✓' : $i + 1 }}
                                                    </td>
                                                </tr>
                                            </table>
                                            <span style="display:block; margin-top:8px; font-size:12px; font-weight:bold; color:{{ $i <= $actual ? '#16283c' : '#a3adbb' }};">
                                                {{ $paso === 'En Gestion' ? 'En gestión' : $paso }}
                                            </span>
                                        </td>
                                    @endforeach
                                </tr>
                            </table>
                        @endif
                    </td>
                </tr>

                <!-- FOOTER -->
                <tr>
                    <td bgcolor="#16283c" style="background-color:#16283c; border-radius:0 0 18px 18px; padding:24px 40px;" class="px">
                        <p style="margin:0 0 6px; font-family:Arial,Helvetica,sans-serif; font-size:13px; color:#ffffff; font-weight:bold;">Plexa · Servicio al Cliente</p>
                        <p style="margin:0; font-family:Arial,Helvetica,sans-serif; font-size:12px; line-height:18px; color:#9fb0c3;">
                            @if($destino === 'empresa')
                                Correo generado automáticamente desde el portal de clientes de Plexa. Puedes responder este mensaje y la respuesta llegará directamente al solicitante.
                            @else
                                Este es un correo automático, por favor no respondas a esta dirección. Si necesitas ajustar tu solicitud, radica una nueva indicando tu número de radicado.
                            @endif
                        </p>
                    </td>
                </tr>

                <tr>
                    <td align="center" style="padding:18px 0 0; font-family:Arial,Helvetica,sans-serif; font-size:11px; color:#94a3b8;">
                        &copy; {{ date('Y') }} Plexa. Todos los derechos reservados.
                    </td>
                </tr>

            </table>
        </td>
    </tr>
</table>
</body>
</html>
