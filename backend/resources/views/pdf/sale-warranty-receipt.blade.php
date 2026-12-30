<!DOCTYPE html>
<html lang="es">
<head>
  <meta charset="UTF-8">
  <title>Boleta de Venta y Garantía - {{ $sale->code }}</title>
  <style>
    @page {
      size: A4 portrait;
      margin: 14mm 14mm 14mm 14mm;
    }

    * {
      box-sizing: border-box;
    }

    body {
      font-family: DejaVu Sans, Helvetica, Arial, sans-serif;
      color: #0f172a;
      font-size: 10px;
      line-height: 1.42;
      margin: 0;
      padding: 0;
    }

    .accent-bar {
      height: 5px;
      background-color: #00a0f0;
      border-radius: 3px;
      margin-bottom: 14px;
    }

    .w-100 { width: 100%; }
    .text-right { text-align: right; }
    .text-center { text-align: center; }
    .muted { color: #64748b; }
    .bold { font-weight: bold; }

    table.layout {
      width: 100%;
      border-collapse: collapse;
    }
    table.layout td {
      vertical-align: top;
      padding: 0;
    }

    /* Header */
    .brand-logo {
      width: 46px;
      height: 46px;
      display: block;
    }
    .brand-name {
      font-size: 16px;
      font-weight: bold;
      color: #0f172a;
      letter-spacing: 0.4px;
      margin: 0;
      line-height: 1.15;
    }
    .brand-sub {
      font-size: 9px;
      color: #00a0f0;
      font-weight: bold;
      letter-spacing: 0.6px;
      margin-top: 2px;
      text-transform: uppercase;
    }
    .branch-meta {
      font-size: 8.8px;
      color: #475569;
      margin-top: 5px;
      line-height: 1.38;
    }

    .doc-box {
      border: 1px solid #cbd5e1;
      border-top: 3px solid #0f172a;
      border-radius: 6px;
      padding: 9px 11px;
      background-color: #f8fafc;
      text-align: right;
    }
    .doc-tag {
      display: inline-block;
      background-color: #0f172a;
      color: #ffffff;
      font-size: 8px;
      font-weight: bold;
      letter-spacing: 0.7px;
      padding: 3px 8px;
      border-radius: 3px;
      text-transform: uppercase;
    }
    .doc-code {
      font-size: 15px;
      font-weight: bold;
      color: #0f172a;
      margin-top: 5px;
      letter-spacing: 0.4px;
    }
    .doc-date {
      font-size: 9px;
      color: #475569;
      margin-top: 2px;
    }
    .barcode-wrap {
      margin-top: 6px;
      text-align: right;
    }
    .barcode-img {
      height: 28px;
      max-width: 175px;
    }

    .status-cancelled {
      margin-top: 8px;
      padding: 6px 10px;
      background-color: #fef2f2;
      border: 1px solid #fca5a5;
      border-left: 4px solid #dc2626;
      border-radius: 4px;
      color: #991b1b;
      font-size: 9.5px;
      font-weight: bold;
    }

    /* Info Cards */
    .info-section {
      margin-top: 14px;
    }
    .info-card {
      background-color: #f8fafc;
      border: 1px solid #e2e8f0;
      border-radius: 6px;
      padding: 9px 11px;
    }
    .info-card-title {
      font-size: 8.2px;
      font-weight: bold;
      color: #00a0f0;
      text-transform: uppercase;
      letter-spacing: 0.7px;
      border-bottom: 1px solid #e2e8f0;
      padding-bottom: 4px;
      margin-bottom: 6px;
    }
    .kv-table {
      width: 100%;
      border-collapse: collapse;
    }
    .kv-table td {
      padding: 2px 0;
      font-size: 9.2px;
      vertical-align: top;
    }
    .kv-label {
      color: #64748b;
      width: 38%;
    }
    .kv-val {
      color: #0f172a;
      font-weight: bold;
    }

    /* Items Table */
    .section-title {
      margin-top: 14px;
      margin-bottom: 6px;
      font-size: 9.2px;
      font-weight: bold;
      color: #0f172a;
      text-transform: uppercase;
      letter-spacing: 0.6px;
    }

    table.items {
      width: 100%;
      border-collapse: collapse;
      border: 1px solid #cbd5e1;
    }
    table.items thead th {
      background-color: #0f172a;
      color: #ffffff;
      font-size: 8.5px;
      font-weight: bold;
      text-transform: uppercase;
      letter-spacing: 0.5px;
      padding: 7px 8px;
      text-align: left;
      border-right: 1px solid #1e293b;
    }
    table.items thead th:last-child {
      border-right: none;
    }
    table.items tbody td {
      padding: 8px 8px;
      border-bottom: 1px solid #e2e8f0;
      border-right: 1px solid #f1f5f9;
      vertical-align: top;
      font-size: 9.4px;
    }
    table.items tbody tr:nth-child(even) td {
      background-color: #f8fafc;
    }
    table.items tbody td:last-child {
      border-right: none;
    }

    .model-title {
      font-size: 10.2px;
      font-weight: bold;
      color: #0f172a;
      margin-bottom: 3px;
    }
    .badge {
      display: inline-block;
      padding: 1.5px 6px;
      border-radius: 3px;
      font-size: 8px;
      font-weight: bold;
      margin-right: 4px;
      margin-bottom: 2px;
    }
    .badge-serial {
      background-color: #e0f2fe;
      color: #0369a1;
      border: 1px solid #bae6fd;
    }
    .badge-cat {
      background-color: #f1f5f9;
      color: #334155;
      border: 1px solid #cbd5e1;
    }
    .specs-line {
      font-size: 8.6px;
      color: #475569;
      margin-top: 3px;
    }
    .warranty-hw {
      font-weight: bold;
      color: #0f172a;
      font-size: 9px;
    }
    .warranty-bat {
      font-size: 8.4px;
      color: #475569;
      margin-top: 2px;
    }
    .warranty-exp {
      display: inline-block;
      margin-top: 3px;
      padding: 1.5px 5px;
      background-color: #ecfdf5;
      color: #047857;
      border: 1px solid #a7f3d0;
      border-radius: 3px;
      font-size: 8px;
      font-weight: bold;
    }

    /* Totals + Notes */
    .summary-section {
      margin-top: 12px;
    }
    .notes-box {
      background-color: #f8fafc;
      border: 1px solid #e2e8f0;
      border-radius: 6px;
      padding: 8px 10px;
      font-size: 8.8px;
      color: #334155;
    }
    .notes-title {
      font-size: 8px;
      font-weight: bold;
      color: #64748b;
      text-transform: uppercase;
      letter-spacing: 0.5px;
      margin-bottom: 3px;
    }
    .totals-box {
      border: 1px solid #cbd5e1;
      border-radius: 6px;
      overflow: hidden;
    }
    table.totals {
      width: 100%;
      border-collapse: collapse;
    }
    table.totals td {
      padding: 5px 10px;
      font-size: 9.4px;
      border-bottom: 1px solid #e2e8f0;
    }
    table.totals tr.grand-row td {
      background-color: #0f172a;
      color: #ffffff;
      font-size: 11.5px;
      font-weight: bold;
      border-bottom: none;
      padding: 7px 10px;
    }

    /* Warranty Clause */
    .warranty-clause {
      margin-top: 14px;
      background-color: #f8fafc;
      border: 1px solid #cbd5e1;
      border-left: 4px solid #00a0f0;
      border-radius: 5px;
      padding: 9px 11px;
    }
    .warranty-clause-title {
      font-size: 8.8px;
      font-weight: bold;
      color: #0f172a;
      text-transform: uppercase;
      letter-spacing: 0.5px;
      margin-bottom: 5px;
    }
    .warranty-list {
      margin: 0;
      padding-left: 14px;
      font-size: 8.4px;
      color: #334155;
      line-height: 1.45;
    }
    .warranty-list li {
      margin-bottom: 2.5px;
    }

    /* Signatures */
    .signatures {
      margin-top: 34px;
    }
    .sig-line {
      border-top: 1px solid #475569;
      padding-top: 5px;
      width: 82%;
      margin: 0 auto;
      text-align: center;
    }
    .sig-title {
      font-size: 9px;
      font-weight: bold;
      color: #0f172a;
    }
    .sig-sub {
      font-size: 8.2px;
      color: #64748b;
      margin-top: 1px;
    }

    /* Footer */
    .footer {
      margin-top: 18px;
      padding-top: 7px;
      border-top: 1px solid #e2e8f0;
      font-size: 7.8px;
      color: #64748b;
      text-align: center;
    }
  </style>
</head>
<body>
  <div class="accent-bar"></div>

  <!-- CABECERA -->
  <table class="layout">
    <tr>
      <td style="width: 58%; padding-right: 12px;">
        <table class="layout">
          <tr>
            <td style="width: 54px;">
              <img src="{{ $logoDataUri }}" alt="Display Logo" class="brand-logo">
            </td>
            <td style="padding-left: 8px;">
              <div class="brand-name">DISPLAY IMPORTADORA</div>
              <div class="brand-sub">RGM DISPLAY S.R.L. • EQUIPOS AMERICANOS</div>
              <div class="branch-meta">
                <strong>Sucursal:</strong> {{ $sale->branch?->name ?? 'Sucursal Principal' }}
                @if($sale->branch?->city)
                  — {{ $sale->branch->city }}
                @endif
                @if($sale->branch?->address)
                  <br><strong>Dirección:</strong> {{ $sale->branch->address }}
                @endif
                @if($sale->branch?->phone)
                  <br><strong>Teléfono:</strong> {{ $sale->branch->phone }}
                @endif
              </div>
            </td>
          </tr>
        </table>
      </td>
      <td style="width: 42%;">
        <div class="doc-box">
          <span class="doc-tag">Boleta de Venta y Garantía</span>
          <div class="doc-code">{{ $sale->code }}</div>
          <div class="doc-date">
            <strong>Fecha:</strong> {{ $formattedSaleDate }} &nbsp;|&nbsp; <strong>Moneda:</strong> {{ $currencyCode }}
          </div>
          <div class="barcode-wrap">
            <img src="{{ $barcodeDataUri }}" alt="{{ $sale->code }}" class="barcode-img">
          </div>
        </div>
      </td>
    </tr>
  </table>

  @if($sale->status === 'ANULADO')
    <div class="status-cancelled">
      DOCUMENTO ANULADO — {{ $sale->cancel_reason ?: 'Esta venta fue anulada y no tiene validez para garantía.' }}
    </div>
  @endif

  <!-- DATOS DE CLIENTE Y OPERACIÓN -->
  <table class="layout info-section">
    <tr>
      <td style="width: 49%; padding-right: 6px;">
        <div class="info-card">
          <div class="info-card-title">Datos del Cliente</div>
          <table class="kv-table">
            <tr>
              <td class="kv-label">Cliente:</td>
              <td class="kv-val">{{ $sale->customer_name ?: 'Cliente Mostrador' }}</td>
            </tr>
            <tr>
              <td class="kv-label">CI / NIT:</td>
              <td class="kv-val">{{ $sale->customer_document ?: '—' }}</td>
            </tr>
            <tr>
              <td class="kv-label">Celular / WhatsApp:</td>
              <td class="kv-val">{{ $sale->customer_phone ?: '—' }}</td>
            </tr>
            <tr>
              <td class="kv-label">Ciudad / Sucursal:</td>
              <td class="kv-val">{{ $sale->branch?->city ?: ($sale->branch?->name ?? '—') }}</td>
            </tr>
            @if($sale->requires_invoice)
              <tr>
                <td colspan="2" style="padding-top: 5px; border-top: 1px dashed #cbd5e1;">
                  <span style="font-size: 7.8px; font-weight: bold; color: #00a0f0; text-transform: uppercase; letter-spacing: 0.5px;">Datos de Facturación</span>
                </td>
              </tr>
              <tr>
                <td class="kv-label">{{ $currencyCode === 'PEN' ? 'RUC:' : 'NIT / CI Factura:' }}</td>
                <td class="kv-val">{{ $sale->invoice_tax_id ?: '—' }}</td>
              </tr>
              <tr>
                <td class="kv-label">Razón Social:</td>
                <td class="kv-val">{{ $sale->invoice_business_name ?: '—' }}</td>
              </tr>
              @if($sale->invoice_email)
                <tr>
                  <td class="kv-label">Correo Factura:</td>
                  <td class="kv-val">{{ $sale->invoice_email }}</td>
                </tr>
              @endif
            @endif
          </table>
        </div>
      </td>
      <td style="width: 51%; padding-left: 6px;">
        <div class="info-card">
          <div class="info-card-title">Datos de la Operación</div>
          <table class="kv-table">
            <tr>
              <td class="kv-label">Vendedor:</td>
              <td class="kv-val">{{ $sellerName }}</td>
            </tr>
            @if($cashierName && $cashierName !== $sellerName)
              <tr>
                <td class="kv-label">Emitido en Caja:</td>
                <td class="kv-val">{{ $cashierName }}</td>
              </tr>
            @endif
            <tr>
              <td class="kv-label">Método de Pago:</td>
              <td class="kv-val">
                {{ $paymentMethodLabel }}
                @if($sale->payment_reference)
                  <span class="muted" style="font-weight:normal;">({{ $sale->payment_reference }})</span>
                @endif
              </td>
            </tr>
            <tr>
              <td class="kv-label">Estado:</td>
              <td class="kv-val">{{ $sale->status }}</td>
            </tr>
            @if($sale->sourceReturn || $sale->warrantyClaim)
              <tr>
                <td class="kv-label">Referencia Upgrade:</td>
                <td class="kv-val">
                  {{ $sale->sourceReturn?->code }}
                  @if($sale->warrantyClaim)
                    • {{ $sale->warrantyClaim->code }}
                  @endif
                </td>
              </tr>
            @endif
          </table>
        </div>
      </td>
    </tr>
  </table>

  <!-- DETALLE DE EQUIPOS -->
  <div class="section-title">Detalle de Equipos y Cobertura de Garantía</div>
  <table class="items">
    <thead>
      <tr>
        <th style="width: 5%;" class="text-center">#</th>
        <th style="width: 51%;">Equipo / Serie / Especificaciones Técnicas</th>
        <th style="width: 24%;">Cobertura de Garantía</th>
        <th style="width: 6%;" class="text-center">Cant.</th>
        <th style="width: 14%;" class="text-right">Importe</th>
      </tr>
    </thead>
    <tbody>
      @foreach($items as $idx => $item)
        <tr>
          <td class="text-center bold">{{ $idx + 1 }}</td>
          <td>
            <div class="model-title">{{ $item['title'] }}</div>
            <div>
              <span class="badge badge-serial">S/N: {{ $item['serial'] }}</span>
              <span class="badge badge-cat">CAT {{ $item['grade'] }}</span>
            </div>
            @if($item['specs'])
              <div class="specs-line">{{ $item['specs'] }}</div>
            @endif
            @if($item['notes'])
              <div class="specs-line" style="color:#0369a1;">Obs.: {{ $item['notes'] }}</div>
            @endif
          </td>
          <td>
            @if($item['warranty_months'] > 0)
              <div class="warranty-hw">{{ $item['warranty_months'] }} {{ $item['warranty_months'] === 1 ? 'mes' : 'meses' }} Hardware</div>
              <div class="warranty-bat">
                @if($item['battery_warranty_months'] > 0)
                  Batería: {{ $item['battery_warranty_months'] }} {{ $item['battery_warranty_months'] === 1 ? 'mes' : 'meses' }}
                @else
                  Batería: Sin cobertura
                @endif
              </div>
              @if($item['warranty_expires'])
                <div class="warranty-exp">Vence: {{ $item['warranty_expires'] }}</div>
              @endif
            @else
              <div class="muted">Sin garantía registrada</div>
            @endif
          </td>
          <td class="text-center">1 u.</td>
          <td class="text-right bold">{{ $currencySymbol }} {{ number_format($item['sale_price'], 2, '.', ',') }}</td>
        </tr>
      @endforeach
    </tbody>
  </table>

  <!-- RESUMEN ECONÓMICO Y OBSERVACIONES -->
  <table class="layout summary-section">
    <tr>
      <td style="width: 56%; padding-right: 10px;">
        @if(count($paymentBreakdown) > 0)
          <div class="notes-box" style="margin-bottom: 6px;">
            <div class="notes-title">Desglose de Pago</div>
            @foreach($paymentBreakdown as $entry)
              <div>
                • <strong>{{ $entry['label'] }}:</strong> {{ $currencySymbol }} {{ number_format($entry['amount'], 2, '.', ',') }}
                @if(!empty($entry['reference']))
                  <span class="muted">({{ $entry['reference'] }})</span>
                @endif
              </div>
            @endforeach
          </div>
        @endif

        @if($sale->notes)
          <div class="notes-box">
            <div class="notes-title">Observaciones</div>
            <div>{{ $sale->notes }}</div>
          </div>
        @endif
      </td>
      <td style="width: 44%;">
        <div class="totals-box">
          <table class="totals">
            <tr>
              <td class="muted">Cantidad de Equipos</td>
              <td class="text-right bold">{{ count($items) }} {{ count($items) === 1 ? 'unidad' : 'unidades' }}</td>
            </tr>
            <tr>
              <td class="muted">Subtotal</td>
              <td class="text-right">{{ $currencySymbol }} {{ number_format((float) $sale->subtotal, 2, '.', ',') }}</td>
            </tr>
            @if((float) $sale->discount > 0)
              <tr>
                <td style="color:#dc2626;">Descuento</td>
                <td class="text-right bold" style="color:#dc2626;">- {{ $currencySymbol }} {{ number_format((float) $sale->discount, 2, '.', ',') }}</td>
              </tr>
            @endif
            @if((float) $sale->credit_note_amount > 0)
              <tr>
                <td style="color:#0369a1;">Nota de Crédito ({{ $sale->sourceReturn?->code ?? 'NC' }})</td>
                <td class="text-right bold" style="color:#0369a1;">{{ $currencySymbol }} {{ number_format((float) $sale->credit_note_amount, 2, '.', ',') }}</td>
              </tr>
            @endif
            <tr class="grand-row">
              <td>TOTAL ({{ $currencyCode }})</td>
              <td class="text-right">{{ $currencySymbol }} {{ number_format((float) $sale->total, 2, '.', ',') }}</td>
            </tr>
          </table>
        </div>
      </td>
    </tr>
  </table>

  <!-- PÓLIZA Y CONDICIONES DE GARANTÍA -->
  <div class="warranty-clause">
    <div class="warranty-clause-title">Póliza y Condiciones de Garantía — Equipos Americanos Seminuevos Originales</div>
    <ul class="warranty-list">
      <li>La garantía cubre fallas de hardware y funcionamiento interno durante el plazo especificado por equipo a partir de la fecha de emisión de esta boleta.</li>
      <li>La cobertura de batería aplica exclusivamente según la categoría del equipo y el plazo detallado en la tabla superior.</li>
      <li><strong>No cubre garantía:</strong> daños físicos (golpes, caídas, fracturas de chasis o pantalla), derrame de líquidos, descargas o sobrecargas eléctricas, instalación de software no autorizado, intervención técnica de terceros ni remoción de etiquetas o sellos de serie.</li>
      <li>Para solicitar atención por garantía es indispensable presentar esta boleta o el número de serie (S/N) registrado junto con el equipo y su cargador original.</li>
    </ul>
  </div>

  <!-- FIRMAS -->
  <table class="layout signatures">
    <tr>
      <td style="width: 50%;">
        <div class="sig-line">
          <div class="sig-title">Entregado por</div>
          <div class="sig-sub">{{ $sellerName }} • Display Importadora</div>
        </div>
      </td>
      <td style="width: 50%;">
        <div class="sig-line">
          <div class="sig-title">Recibido conforme — Cliente</div>
          <div class="sig-sub">
            {{ $sale->customer_name ?: 'Cliente' }}
            @if($sale->customer_document)
              • CI/NIT: {{ $sale->customer_document }}
            @endif
          </div>
        </div>
      </td>
    </tr>
  </table>

  <div class="footer">
    Documento emitido por ERP Display (RGM DISPLAY S.R.L.) • erp.displayimportador.com • Generado el {{ $generatedAt }}
  </div>
</body>
</html>
