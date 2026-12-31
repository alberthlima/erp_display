<!DOCTYPE html>
<html lang="es">
<head>
  <meta charset="UTF-8">
  <title>Boleta de Reserva - {{ $reservation->code }}</title>
  <style>
    @page { size: A4 portrait; margin: 14mm; }
    * { box-sizing: border-box; }
    body { font-family: DejaVu Sans, Helvetica, Arial, sans-serif; color: #0f172a; font-size: 10px; line-height: 1.42; margin: 0; }
    .accent-bar { height: 5px; background-color: #00a0f0; border-radius: 3px; margin-bottom: 14px; }
    table.layout { width: 100%; border-collapse: collapse; }
    table.layout td { vertical-align: top; padding: 0; }
    .brand-logo { width: 46px; height: 46px; display: block; }
    .brand-name { font-size: 16px; font-weight: bold; color: #0f172a; }
    .brand-sub { font-size: 9px; color: #00a0f0; font-weight: bold; text-transform: uppercase; letter-spacing: 0.6px; }
    .branch-meta { font-size: 8.8px; color: #475569; margin-top: 5px; }
    .doc-box { border: 1px solid #cbd5e1; border-top: 3px solid #0284c7; border-radius: 6px; padding: 9px 11px; background: #f8fafc; text-align: right; }
    .doc-tag { display: inline-block; background: #0284c7; color: #fff; font-size: 8px; font-weight: bold; padding: 3px 8px; border-radius: 3px; text-transform: uppercase; }
    .doc-code { font-size: 15px; font-weight: bold; margin-top: 5px; }
    .doc-date { font-size: 9px; color: #475569; margin-top: 2px; }
    .barcode-img { height: 28px; max-width: 175px; margin-top: 6px; }
    .info-card { background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 6px; padding: 9px 11px; }
    .info-title { font-size: 8.2px; font-weight: bold; color: #00a0f0; text-transform: uppercase; border-bottom: 1px solid #e2e8f0; padding-bottom: 4px; margin-bottom: 6px; }
    .kv-table { width: 100%; border-collapse: collapse; }
    .kv-table td { padding: 2px 0; font-size: 9.2px; }
    .kv-label { color: #64748b; width: 40%; }
    .kv-val { font-weight: bold; color: #0f172a; }
    .section-title { margin-top: 14px; margin-bottom: 6px; font-size: 9.2px; font-weight: bold; text-transform: uppercase; }
    table.items { width: 100%; border-collapse: collapse; border: 1px solid #cbd5e1; }
    table.items thead th { background: #0f172a; color: #fff; font-size: 8.5px; text-transform: uppercase; padding: 7px 8px; text-align: left; }
    table.items tbody td { padding: 8px; border-bottom: 1px solid #e2e8f0; font-size: 9.4px; }
    .badge { display: inline-block; padding: 1.5px 6px; border-radius: 3px; font-size: 8px; font-weight: bold; margin-right: 4px; }
    .badge-serial { background: #e0f2fe; color: #0369a1; border: 1px solid #bae6fd; }
    .badge-cat { background: #f1f5f9; color: #334155; border: 1px solid #cbd5e1; }
    .totals-box { border: 1px solid #cbd5e1; border-radius: 6px; overflow: hidden; }
    table.totals { width: 100%; border-collapse: collapse; }
    table.totals td { padding: 6px 10px; font-size: 9.5px; border-bottom: 1px solid #e2e8f0; }
    table.totals tr.deposit-row td { background: #ecfdf5; color: #047857; font-weight: bold; }
    table.totals tr.balance-row td { background: #0f172a; color: #fff; font-size: 11.5px; font-weight: bold; border-bottom: none; }
    .clause { margin-top: 14px; background: #f8fafc; border: 1px solid #cbd5e1; border-left: 4px solid #00a0f0; border-radius: 5px; padding: 9px 11px; font-size: 8.5px; color: #334155; }
    .signatures { margin-top: 34px; }
    .sig-line { border-top: 1px solid #475569; padding-top: 5px; width: 82%; margin: 0 auto; text-align: center; }
    .footer { margin-top: 18px; padding-top: 7px; border-top: 1px solid #e2e8f0; font-size: 7.8px; color: #64748b; text-align: center; }
    .text-right { text-align: right; }
    .text-center { text-align: center; }
  </style>
</head>
<body>
  <div class="accent-bar"></div>

  <table class="layout">
    <tr>
      <td style="width: 58%; padding-right: 12px;">
        <table class="layout">
          <tr>
            <td style="width: 54px;"><img src="{{ $logoDataUri }}" alt="Display" class="brand-logo"></td>
            <td style="padding-left: 8px;">
              <div class="brand-name">DISPLAY IMPORTADORA</div>
              <div class="brand-sub">RGM DISPLAY S.R.L. • COMPROBANTE DE RESERVA</div>
              <div class="branch-meta">
                <strong>Sucursal:</strong> {{ $reservation->branch?->name ?? 'Principal' }}
                @if($reservation->branch?->city) — {{ $reservation->branch->city }} @endif
                @if($reservation->branch?->phone)<br><strong>Teléfono:</strong> {{ $reservation->branch->phone }} @endif
              </div>
            </td>
          </tr>
        </table>
      </td>
      <td style="width: 42%;">
        <div class="doc-box">
          <span class="doc-tag">Comprobante de Reserva</span>
          <div class="doc-code">{{ $reservation->code }}</div>
          <div class="doc-date">
            <strong>Fecha:</strong> {{ $reservedDate }} &nbsp;|&nbsp; <strong>Vence:</strong> {{ $expiresAt }}
          </div>
          <div><img src="{{ $barcodeDataUri }}" alt="{{ $reservation->code }}" class="barcode-img"></div>
        </div>
      </td>
    </tr>
  </table>

  <table class="layout" style="margin-top: 14px;">
    <tr>
      <td style="width: 49%; padding-right: 6px;">
        <div class="info-card">
          <div class="info-title">Datos del Cliente</div>
          <table class="kv-table">
            <tr><td class="kv-label">Cliente:</td><td class="kv-val">{{ $reservation->customer_name }}</td></tr>
            <tr><td class="kv-label">CI / Doc:</td><td class="kv-val">{{ $reservation->customer_document ?: '—' }}</td></tr>
            <tr><td class="kv-label">WhatsApp:</td><td class="kv-val">{{ $reservation->customer_phone ?: '—' }}</td></tr>
          </table>
        </div>
      </td>
      <td style="width: 51%; padding-left: 6px;">
        <div class="info-card">
          <div class="info-title">Datos de la Reserva</div>
          <table class="kv-table">
            <tr><td class="kv-label">Vendedor:</td><td class="kv-val">{{ $sellerName }}</td></tr>
            <tr><td class="kv-label">Adelanto vía:</td><td class="kv-val">{{ $depositMethodLabel }} @if($reservation->deposit_reference)({{ $reservation->deposit_reference }})@endif</td></tr>
            <tr><td class="kv-label">Estado:</td><td class="kv-val">{{ $reservation->status }} (Vence: {{ $expiresAt }})</td></tr>
          </table>
        </div>
      </td>
    </tr>
  </table>

  <div class="section-title">Equipos Reservados ({{ count($items) }})</div>
  <table class="items">
    <thead>
      <tr>
        <th style="width: 6%;" class="text-center">#</th>
        <th style="width: 74%;">Equipo / Serie / Especificaciones</th>
        <th style="width: 20%;" class="text-right">Precio Acordado</th>
      </tr>
    </thead>
    <tbody>
      @foreach($items as $idx => $item)
        <tr>
          <td class="text-center"><strong>{{ $idx + 1 }}</strong></td>
          <td>
            <div style="font-weight:bold; font-size:10px; margin-bottom:3px;">{{ $item['title'] }}</div>
            <div>
              <span class="badge badge-serial">S/N: {{ $item['serial'] }}</span>
              <span class="badge badge-cat">CAT {{ $item['grade'] }}</span>
            </div>
            @if($item['specs'])<div style="font-size:8.6px; color:#475569; margin-top:3px;">{{ $item['specs'] }}</div>@endif
          </td>
          <td class="text-right"><strong>{{ $currencySymbol }} {{ number_format($item['agreed_price'], 2, '.', ',') }}</strong></td>
        </tr>
      @endforeach
    </tbody>
  </table>

  <table class="layout" style="margin-top: 12px;">
    <tr>
      <td style="width: 54%; padding-right: 10px;">
        @if($reservation->notes)
          <div class="info-card">
            <div class="info-title">Observaciones</div>
            <div>{{ $reservation->notes }}</div>
          </div>
        @endif
      </td>
      <td style="width: 46%;">
        <div class="totals-box">
          <table class="totals">
            <tr>
              <td style="color:#64748b;">Precio Total Acordado</td>
              <td class="text-right"><strong>{{ $currencySymbol }} {{ number_format($reservation->total_agreed_price, 2, '.', ',') }}</strong></td>
            </tr>
            <tr class="deposit-row">
              <td>Adelanto Recibido ({{ $depositMethodLabel }})</td>
              <td class="text-right">- {{ $currencySymbol }} {{ number_format($reservation->deposit_amount, 2, '.', ',') }}</td>
            </tr>
            <tr class="balance-row">
              <td>SALDO PENDIENTE ({{ $currencyCode }})</td>
              <td class="text-right">{{ $currencySymbol }} {{ number_format($reservation->balance_due, 2, '.', ',') }}</td>
            </tr>
          </table>
        </div>
      </td>
    </tr>
  </table>

  <div class="clause">
    <strong>Condiciones de Reserva:</strong>
    <ul style="margin: 4px 0 0; padding-left: 14px;">
      <li>El(los) equipo(s) detallado(s) quedan apartados exclusivamente para el cliente hasta el <strong>{{ $expiresAt }}</strong> (plazo de 15 días).</li>
      <li>Al momento de completar el saldo pendiente se emitirá la <strong>Boleta de Venta y Póliza de Garantía</strong> oficial.</li>
      <li>En caso de desistimiento del cliente, se procede a la devolución del adelanto presentando este comprobante y documento de identidad.</li>
    </ul>
  </div>

  <table class="layout signatures">
    <tr>
      <td style="width: 50%;"><div class="sig-line"><strong>Recibido por</strong><br><span style="font-size:8.2px;color:#64748b;">{{ $sellerName }} • Display Importadora</span></div></td>
      <td style="width: 50%;"><div class="sig-line"><strong>Conforme — Cliente</strong><br><span style="font-size:8.2px;color:#64748b;">{{ $reservation->customer_name }}</span></div></td>
    </tr>
  </table>

  <div class="footer">ERP Display (RGM DISPLAY S.R.L.) • erp.displayimportador.com • Generado el {{ $generatedAt }}</div>
</body>
</html>
