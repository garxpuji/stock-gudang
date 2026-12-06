<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Berita Acara Audit {{ $toolAudit->audit_code }} - PT Gayuh Media Informatika</title>
    <style>
        @page { margin: 14mm 12mm; size: a4 portrait; }
        * { box-sizing: border-box; margin: 0; padding: 0; }
        body { font-family: Helvetica, Arial, sans-serif; color: #1e293b; font-size: 8.5pt; line-height: 1.4; }
        .header { border-bottom: 2px solid #047857; padding-bottom: 8px; margin-bottom: 12px; }
        .header table { width: 100%; border-collapse: collapse; }
        .company { font-size: 12.5pt; font-weight: bold; color: #0f172a; }
        .sub { font-size: 8.5pt; color: #047857; font-weight: bold; }
        .doc-title { font-size: 11pt; font-weight: bold; text-align: right; color: #0f172a; }
        .doc-code { font-size: 8.5pt; font-family: Courier, monospace; text-align: right; color: #334155; }
        .info-table { width: 100%; border-collapse: collapse; margin-bottom: 12px; }
        .info-table td { padding: 4px 6px; border: 1px solid #cbd5e1; font-size: 8.2pt; }
        .info-label { width: 22%; background-color: #f8fafc; font-weight: bold; color: #334155; }
        .data-table { width: 100%; border-collapse: collapse; margin-bottom: 14px; }
        .data-table th { background-color: #047857; color: #ffffff; padding: 6px 5px; border: 1px solid #065f46; font-size: 7.5pt; text-transform: uppercase; text-align: left; }
        .data-table td { padding: 5px; border: 1px solid #cbd5e1; font-size: 8pt; vertical-align: top; }
        .data-table tr:nth-child(even) td { background-color: #f8fafc; }
        .mono { font-family: Courier, monospace; font-size: 7.5pt; }
        .summary { background-color: #f8fafc; border: 1px solid #cbd5e1; padding: 8px 10px; margin-bottom: 16px; font-size: 8.2pt; }
        .sign-table { width: 100%; border-collapse: collapse; margin-top: 20px; }
        .sign-table td { width: 50%; text-align: center; vertical-align: top; padding: 0 18px; }
        .sign-space { height: 56px; }
        .sign-line { border-top: 1px solid #334155; padding-top: 4px; font-weight: bold; }
    </style>
</head>
<body>
    <div class="header">
        <table>
            <tr>
                <td>
                    <div class="company">PT GAYUH MEDIA INFORMATIKA</div>
                    <div class="sub">Berita Acara Audit Peralatan Kerja Teknisi</div>
                </td>
                <td>
                    <div class="doc-title">{{ strtoupper($toolAudit->audit_type->label()) }}</div>
                    <div class="doc-code">{{ $toolAudit->audit_code }}</div>
                </td>
            </tr>
        </table>
    </div>

    <table class="info-table">
        <tr>
            <td class="info-label">Tim Teknisi</td>
            <td><strong>{{ $toolAudit->team?->name }}</strong> ({{ $toolAudit->team?->code }})</td>
            <td class="info-label">Waktu Audit</td>
            <td>{{ $toolAudit->audited_at->translatedFormat('d F Y, H:i') }} WIB</td>
        </tr>
        <tr>
            <td class="info-label">Koordinator Tim</td>
            <td>{{ $toolAudit->team?->leader_name }}</td>
            <td class="info-label">Auditor</td>
            <td>{{ $toolAudit->auditor?->name }}</td>
        </tr>
        <tr>
            <td class="info-label">Wilayah / Kendaraan</td>
            <td>{{ $toolAudit->team?->area ?: '-' }} / {{ $toolAudit->team?->vehicle_plate ?: '-' }}</td>
            <td class="info-label">Ringkasan Hasil</td>
            <td>Total {{ $toolAudit->total_tools }}: {{ $toolAudit->good_count }} Baik, {{ $toolAudit->issue_count }} Bermasalah, {{ $toolAudit->missing_count }} Hilang</td>
        </tr>
    </table>

    <table class="data-table">
        <thead>
            <tr>
                <th style="width: 5%; text-align: center;">No</th>
                <th style="width: 14%;">Kode Aset</th>
                <th style="width: 26%;">Nama Alat & SN</th>
                <th style="width: 13%;">Keberadaan</th>
                <th style="width: 14%;">Kondisi</th>
                <th style="width: 14%;">Tindak Lanjut</th>
                <th style="width: 14%;">Catatan</th>
            </tr>
        </thead>
        <tbody>
            @foreach($toolAudit->items as $i => $item)
            <tr>
                <td style="text-align: center;">{{ $i + 1 }}</td>
                <td class="mono">{{ $item->tool->asset_code }}</td>
                <td>
                    <strong>{{ $item->tool->name }}</strong>
                    @if($item->tool->serial_number)
                    <div class="mono">SN: {{ $item->tool->serial_number }}</div>
                    @endif
                </td>
                <td>{{ $item->presence_status->label() }}</td>
                <td>{{ $item->condition_status?->shortLabel() ?? '-' }}</td>
                <td>{{ $item->followup_status->label() }}</td>
                <td>{{ $item->technical_notes ?: '-' }}</td>
            </tr>
            @endforeach
        </tbody>
    </table>

    @if($toolAudit->summary_notes)
    <div class="summary">
        <strong>Catatan Umum Audit:</strong> {{ $toolAudit->summary_notes }}
    </div>
    @endif

    <table class="sign-table">
        <tr>
            <td>
                <div>Auditor / Petugas Gudang</div>
                <div class="sign-space"></div>
                <div class="sign-line">{{ $toolAudit->auditor?->name }}</div>
            </td>
            <td>
                <div>Koordinator Tim Teknisi</div>
                <div class="sign-space"></div>
                <div class="sign-line">{{ $toolAudit->team?->leader_name }}</div>
            </td>
        </tr>
    </table>
</body>
</html>
