@php
    $modo   = $modo ?? 'form';
    $correo = $correo ?? '';
    $pqrs         = $pqrs ?? collect();
    $cotizaciones = $cotizaciones ?? collect();

    $badge = fn ($estado) => [
        'Radicado'   => ['Radicado', '#2c6aa3', '#e8f1fa'],
        'En Gestion' => ['En gestión', '#b07a0c', '#fdf5e3'],
        'Cotizado'   => ['Cotizado', '#2f7a25', '#eaf7e6'],
        'Cerrado'    => ['Resuelto', '#2f7a25', '#eaf7e6'],
    ][$estado] ?? [$estado, '#475569', '#f1f5f9'];
@endphp
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>Mis solicitudes | Plexa</title>
    <link rel="icon" type="image/png" href="{{ asset('img/favicon.png') }}">
    <link href="{{ asset('vendor/fontawesome-free/css/all.min.css') }}" rel="stylesheet">
    <style>
        :root { --navy:#16283C; --green:#2f8f72; --green-soft:#e7f4ef; --muted:#8a94a6; --line:#e6eaf0; --bg:#EEF0EF; }
        * { box-sizing: border-box; }
        body { margin: 0; background: var(--bg); color: #334155; font-family: "Nunito", -apple-system, "Segoe UI", Roboto, Arial, sans-serif; }
        .wrap { max-width: 820px; margin: 0 auto; padding: 24px 16px 48px; }
        .hero { position: relative; overflow: hidden; border-radius: 20px; color: #fff; padding: 26px; background: linear-gradient(120deg, #16283C 0%, #1f4a4a 60%, #2f8f72 100%); box-shadow: 0 16px 36px rgba(15,30,40,.25); }
        .hero .k { font-size: .72rem; letter-spacing: 1.6px; text-transform: uppercase; color: #bfe8da; font-weight: 800; }
        .hero h1 { margin: 6px 0 6px; font-size: 1.5rem; font-weight: 800; }
        .hero p { margin: 0; color: #dbeee8; font-size: .92rem; line-height: 1.5; }
        .card { background: #fff; border: 1px solid var(--line); border-radius: 18px; padding: 22px; margin-top: 18px; box-shadow: 0 6px 20px rgba(20,40,70,.05); }
        .card h2 { margin: 0 0 14px; font-size: 1rem; font-weight: 800; color: var(--navy); display: flex; align-items: center; gap: 8px; }
        .card h2 .n { margin-left: auto; background: var(--green-soft); color: var(--green); border-radius: 20px; padding: 2px 10px; font-size: .78rem; }
        label { display: block; font-size: .8rem; font-weight: 800; color: var(--navy); margin-bottom: 6px; }
        .in { width: 100%; padding: 13px 14px; border: 1.5px solid var(--line); border-radius: 12px; font-size: 1rem; outline: none; }
        .in:focus { border-color: var(--green); box-shadow: 0 0 0 4px rgba(47,143,114,.12); }
        .btn { display: inline-flex; align-items: center; gap: 8px; border: 0; border-radius: 12px; padding: 13px 22px; background: var(--green); color: #fff; font-weight: 800; font-size: .95rem; cursor: pointer; text-decoration: none; }
        .btn:hover { background: #267a61; }
        .btn.sec { background: #eef2f6; color: var(--navy); }
        .err { color: #c0392b; font-size: .84rem; margin-top: 8px; }
        .hint { color: var(--muted); font-size: .84rem; line-height: 1.5; margin-top: 12px; }
        .ok { display: flex; gap: 14px; align-items: flex-start; }
        .ok .ico { width: 52px; height: 52px; border-radius: 14px; background: var(--green-soft); color: var(--green); display: flex; align-items: center; justify-content: center; font-size: 1.4rem; flex-shrink: 0; }
        .item { border: 1px solid var(--line); border-radius: 14px; padding: 14px 16px; margin-bottom: 10px; }
        .item .top { display: flex; flex-wrap: wrap; gap: 8px 12px; align-items: center; }
        .rad { font: 800 .9rem ui-monospace, Menlo, Consolas, monospace; color: var(--navy); }
        .bd { border-radius: 20px; padding: 3px 10px; font-size: .74rem; font-weight: 800; }
        .date { margin-left: auto; font-size: .78rem; color: var(--muted); }
        .tt { font-weight: 800; color: var(--navy); margin-top: 6px; overflow-wrap: anywhere; }
        .sub { font-size: .84rem; color: var(--muted); margin-top: 2px; }
        .resp { margin-top: 10px; border-left: 4px solid var(--green); background: var(--green-soft); border-radius: 0 10px 10px 0; padding: 10px 12px; font-size: .88rem; color: #16283c; white-space: pre-line; overflow-wrap: anywhere; }
        .empty { color: var(--muted); font-size: .9rem; text-align: center; padding: 14px 0; }
        .foot { text-align: center; font-size: .78rem; color: var(--muted); margin-top: 22px; line-height: 1.6; }
    </style>
</head>
<body>
<div class="wrap">

    <div class="hero">
        <div class="k">Plexa · Portal de clientes</div>
        <h1><i class="fas fa-folder-open"></i> Mis solicitudes</h1>
        @if($modo === 'lista')
            <p>Solicitudes radicadas con el correo <b>{{ $correo }}</b>.</p>
        @else
            <p>Consulta el estado de tus PQRS y solicitudes de cotización. Por seguridad, te enviaremos un enlace de acceso a tu correo.</p>
        @endif
    </div>

    @if($modo === 'form')
        <div class="card">
            <form method="POST" action="{{ route('mis-solicitudes.enviar') }}" novalidate>
                <label for="email">Correo con el que radicaste tus solicitudes</label>
                <input class="in" type="email" id="email" name="email" value="{{ $correo }}" placeholder="tu@empresa.com" autocomplete="email" required>
                @isset($error)<div class="err"><i class="fas fa-exclamation-circle"></i> {{ $error }}</div>@endisset
                <div style="margin-top:16px;">
                    <button class="btn" type="submit"><i class="fas fa-paper-plane"></i> Enviarme el enlace</button>
                </div>
                <div class="hint">Solo tú, con acceso a ese correo, podrás ver tus solicitudes. El enlace vence en 7 días.</div>
            </form>
        </div>

    @elseif($modo === 'enviado')
        <div class="card">
            <div class="ok">
                <div class="ico"><i class="fas fa-envelope-open-text"></i></div>
                <div>
                    <div style="font-weight:800; color:var(--navy); font-size:1.05rem;">Revisa tu correo</div>
                    <div class="hint" style="margin-top:4px;">
                        Si <b>{{ $correo }}</b> tiene solicitudes registradas, te llegará en unos minutos un correo con el enlace para verlas.
                        Revisa también la carpeta de correo no deseado.
                    </div>
                    <div style="margin-top:14px;"><a class="btn sec" href="{{ route('mis-solicitudes') }}"><i class="fas fa-arrow-left"></i> Usar otro correo</a></div>
                </div>
            </div>
        </div>

    @else
        {{-- PQRS --}}
        <div class="card">
            <h2><i class="fas fa-headset" style="color:var(--green)"></i> PQRS <span class="n">{{ $pqrs->count() }}</span></h2>
            @forelse($pqrs as $p)
                @php [$txt, $col, $bg] = $badge($p->estado); @endphp
                <div class="item">
                    <div class="top">
                        <span class="rad">{{ $p->radicado }}</span>
                        <span class="bd" style="color:{{ $col }}; background:{{ $bg }};">{{ $txt }}</span>
                        <span class="date">{{ optional($p->created_at)->format('d/m/Y h:i a') }}</span>
                    </div>
                    <div class="tt">{{ $p->asunto }}</div>
                    <div class="sub">{{ $p->tipo === 'Peticion' ? 'Petición' : $p->tipo }}@if($p->producto_servicio) · {{ $p->producto_servicio }}@endif</div>
                    @if($p->respuesta)<div class="resp"><b>Respuesta:</b> {{ $p->respuesta }}</div>@endif
                </div>
            @empty
                <div class="empty">No tienes PQRS radicadas con este correo.</div>
            @endforelse
        </div>

        {{-- Cotizaciones --}}
        <div class="card">
            <h2><i class="fas fa-file-invoice-dollar" style="color:var(--green)"></i> Cotizaciones de tarifas <span class="n">{{ $cotizaciones->count() }}</span></h2>
            @forelse($cotizaciones as $c)
                @php [$txt, $col, $bg] = $badge($c->estado); @endphp
                <div class="item">
                    <div class="top">
                        <span class="rad">{{ $c->radicado }}</span>
                        <span class="bd" style="color:{{ $col }}; background:{{ $bg }};">{{ $txt }}</span>
                        <span class="date">{{ optional($c->created_at)->format('d/m/Y h:i a') }}</span>
                    </div>
                    <div class="tt">{{ $c->origen }} <i class="fas fa-long-arrow-alt-right"></i> {{ $c->destino }}</div>
                    <div class="sub">{{ $c->empresa }} · Ruta: {{ $c->ruta }}</div>
                    @if($c->respuesta)<div class="resp"><b>Respuesta:</b> {{ $c->respuesta }}</div>@endif
                </div>
            @empty
                <div class="empty">No tienes solicitudes de cotización con este correo.</div>
            @endforelse
        </div>
    @endif

    <div class="foot">
        @if($modo === 'lista')Esta página es personal: no compartas el enlace.<br>@endif
        &copy; {{ date('Y') }} Plexa
    </div>
</div>
</body>
</html>
