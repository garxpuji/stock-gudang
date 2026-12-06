<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>BAST {{ $assignment->assignment_code }} - PT Gayuh Media Informatika</title>
    <style>
        @page { margin: 16mm 14mm; size: a4 portrait; }
        * { box-sizing: border-box; margin: 0; padding: 0; }
        body { font-family: Helvetica, Arial, sans-serif; color: #1e293b; font-size: 9.5pt; line-height: 1.45; }
        .header { border-bottom: 2px solid #047857; padding-bottom: 10px; margin-bottom: 16px; }
        .header table { width: 100%; border-collapse: collapse; }
        .company { font-size: 13pt; font-weight: bold; color: #0f172a; }
        .sub { font-size: 8.5pt; color: #047857; font-weight: bold; }
        .doc-title { font-size: 12pt; font-weight: bold; text-align: right; color: #0f172a; }
        .doc-code { font-size: 9pt; font-family: Courier, monospace; text-align: right; color: #334155; margin-top: 2px; }
        .meta-table { width: 100%; border-collapse: collapse; margin-bottom: 16px; }
        .meta-table td { padding: 5px 6px; border: 1px solid #cbd5e1; font-size: 9pt; }
        .meta-label { width: 32%; background-color: #f8fafc; font-weight: bold; color: #334155; }
        .box { background-color: #f8fafc; border: 1px solid #cbd5e1; padding: 10px 12px; margin-bottom: 22px; font-size: 9pt; }
        .sign-table { width: 100%; border-collapse: collapse; margin-top: 28px; }
        .sign-table td { width: 50%; text-align: center; vertical-align: top; padding: 0 16px; }
        .sign-space { height: 64px; }
        .sign-line { border-top: 1px solid #334155; padding-top: 4px; font-weight: bold; }
    </style>
</head>
<body>
    <div class="header">
        <table>
            <tr>
                <td>
                    <div class="company">PT GAYUH MEDIA INFORMATIKA</div>
                    <div class="sub">Berita Acara Serah Terima Peralatan Kerja Teknisi</div>
                </td>
                <td>
                    <div class="doc-title">{{ strtoupper($assignment->action_type->label()) }}</div>
                    <div class="doc-code">{{ $assignment->assignment_code }}</div>
                </td>
            </tr>
        </table>
    </div>

    <table class="meta-table">
        <tr>
            <td class="meta-label">Tanggal & Waktu</td>
            <td>{{ $assignment->assigned_at->translatedFormat('d F Y, H:i') }} WIB</td>
        </tr>
        <tr>
            <td class="meta-label">Kode Aset Peralatan</td>
            <td style="font-family: Courier, monospace; font-weight: bold;">{{ $assignment->tool->asset_code }}</td>
        </tr>
        <tr>
            <td class="meta-label">Nama Peralatan</td>
            <td><strong>{{ $assignment->tool->name }}</strong> ({{ $assignment->tool->category->label() }})</td>
        </tr>
        <tr>
            <td class="meta-label">Merek / Model / SN</td>
            <td>{{ trim(($assignment->tool->brand ?? '').' '.($assignment->tool->model ?? '')) ?: '-' }} / SN: {{ $assignment->tool->serial_number ?: '-' }}</td>
        </tr>
        <tr>
            <td class="meta-label">Asal / Pemegang Sebelumnya</td>
            <td>{{ $assignment->fromTeam?->name ?? 'Gudang Utama' }}</td>
        </tr>
        <tr>
            <td class="meta-label">Tujuan / Tim Penerima</td>
            <td>{{ $assignment->team?->name ?? 'Gudang Utama' }}</td>
        </tr>
        <tr>
            <td class="meta-label">Kondisi Saat Serah Terima</td>
            <td><strong>{{ $assignment->condition_at_handover->label() }}</strong></td>
        </tr>
        <tr>
            <td class="meta-label">Catatan</td>
            <td>{{ $assignment->notes ?: '-' }}</td>
        </tr>
    </table>

    <div class="box">
        Pihak penerima menyatakan telah memeriksa kelengkapan serta kondisi fisik peralatan di atas dan bertanggung jawab menjaga serta memelihara alat selama berada di bawah penguasaan tim.
    </div>

    <table class="sign-table">
        <tr>
            <td>
                <div>Petugas Gudang</div>
                <div class="sign-space"></div>
                <div class="sign-line">{{ $assignment->operator?->name ?? 'Admin Gudang' }}</div>
            </td>
            <td>
                <div>Penerima / Koordinator Tim</div>
                <div class="sign-space"></div>
                <div class="sign-line">{{ $assignment->recipient_name ?: ($assignment->team?->leader_name ?? $assignment->fromTeam?->leader_name ?? 'Koordinator Tim') }}</div>
            </td>
        </tr>
    </table>
</body>
</html>
