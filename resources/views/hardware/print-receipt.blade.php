<!doctype html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <title>Bukti Penerimaan Barang</title>
    <style>
        @page {
            size: A4 portrait;
            margin: 10mm;
        }

        * {
            box-sizing: border-box;
        }

        body {
            color: #111;
            font-family: Arial, Helvetica, sans-serif;
            font-size: 11px;
            margin: 0;
        }

        .receipt {
            width: 100%;
        }

        .header,
        .receiver,
        .delivery,
        .signatures {
            border-collapse: collapse;
            width: 100%;
        }

        .header td {
            vertical-align: middle;
        }

        .logo-cell {
            text-align: center;
            width: 20%;
        }

        .logo {
            max-height: 55px;
            max-width: 120px;
        }

        .company-cell {
            text-align: center;
            width: 55%;
        }

        .form-cell {
            text-align: left;
            width: 25%;
        }

        .company-name {
            font-size: 16px;
            font-weight: bold;
        }

        .receipt-title {
            font-family: "Times New Roman", serif;
            font-size: 19px;
            font-weight: bold;
            margin: 18px 0 12px;
            text-align: center;
        }

        .receipt-info {
            border-collapse: collapse;
            margin-bottom: 12px;
            width: 100%;
        }

        .receipt-info td {
            vertical-align: top;
            width: 50%;
        }

        .receiver {
            margin-top: 5px;
        }

        .receiver th,
        .receiver td,
        .items th,
        .items td,
        .delivery th,
        .delivery td {
            border: 1px solid #444;
            padding: 4px;
        }

        .receiver th {
            font-weight: normal;
            text-align: left;
            width: 38%;
        }

        .line {
            border-bottom: 1px solid #333;
            display: inline-block;
            min-height: 18px;
            vertical-align: bottom;
        }

        .wide-line {
            width: 95%;
        }

        .items {
            border-collapse: collapse;
            table-layout: fixed;
            width: 100%;
        }

        .items th {
            font-size: 10px;
            text-align: center;
        }

        .items td {
            height: 25px;
            vertical-align: top;
        }

        .items .number {
            text-align: center;
            width: 6%;
        }

        .items .description {
            width: 34%;
        }

        .items .quantity {
            text-align: center;
            width: 9%;
        }

        .items .unit {
            text-align: center;
            width: 10%;
        }

        .items .condition {
            width: 16%;
        }

        .items .remarks {
            width: 25%;
        }

        .delivery-title {
            font-weight: bold;
            margin: 10px 0 3px;
        }

        .delivery th {
            font-weight: normal;
            text-align: left;
            width: 25%;
        }

        .signatures {
            margin-top: 16px;
        }

        .signatures td {
            height: 100px;
            text-align: center;
            vertical-align: top;
            width: 50%;
        }

        .signature-space {
            height: 65px;
        }

        .print-button {
            margin-bottom: 12px;
        }

        @media print {
            .print-button {
                display: none;
            }
        }
    </style>
</head>
<body>
<button class="print-button" type="button" onclick="window.print()">Print</button>
<main class="receipt">
    <table class="header">
        <tr>
            <td class="logo-cell">
                @if($snipeSettings->logo)
                    <img class="logo" src="{{ Storage::disk('public')->url($snipeSettings->logo) }}" alt="Logo">
                @else
                    <strong>Universal</strong><br>PT. TEMPU REJO
                @endif
            </td>
            <td class="company-cell">
                <div class="company-name">PT. TEMPU REJO</div>
                Office : Jl. PB. Sudirman No. 110 Pakusari - Jember<br>
                Telp. +62-331-336933 Fax. +62-331-330521
            </td>
            <td class="form-cell">
                FORM NO. TID/EM/GN/001-00<br>
                No. : <span class="line wide-line"></span>
            </td>
        </tr>
    </table>

    <h1 class="receipt-title">BUKTI PENERIMAAN BARANG</h1>

    <table class="receipt-info">
        <tr>
            <td>
                <strong>Penerima</strong>
                <table class="receiver">
                    <tr><th>Nama</th><td></td></tr>
                    <tr><th>Departemen/Gudang</th><td></td></tr>
                    <tr>
                        <th>Jenis Penerimaan</th>
                        <td>Tembakau &nbsp; &#9633; &nbsp; Non-Tembakau &nbsp; &#9633;</td>
                    </tr>
                    <tr><th>Tanggal Penerimaan</th><td></td></tr>
                </table>
            </td>
            <td style="padding-left: 12px;">
                <strong>Kepada :</strong>
                <div class="line wide-line"></div>
                <div class="line wide-line"></div>
                <div class="line wide-line"></div>
            </td>
        </tr>
    </table>

    <table class="items">
        <thead>
            <tr>
                <th class="number">No.</th>
                <th class="description">Keterangan Barang</th>
                <th class="quantity">Jumlah</th>
                <th class="unit">Satuan</th>
                <th class="condition">Kondisi saat diterima</th>
                <th class="remarks">Keterangan</th>
            </tr>
        </thead>
        <tbody>
            @foreach($assets as $index => $asset)
                <tr>
                    <td class="number">{{ $index + 1 }}</td>
                    <td class="description">
                        {{ $asset->name }}
                        @if($asset->model && $asset->model->name !== $asset->name)
                            ({{ $asset->model->name }})
                        @endif
                    </td>
                    <td class="quantity">1</td>
                    <td class="unit">Unit</td>
                    <td class="condition"></td>
                    <td class="remarks">
                        Asset Tag: {{ $asset->asset_tag }}
                        @if($asset->serial)
                            <br>Serial: {{ $asset->serial }}
                        @endif
                        @if($asset->order_number)
                            <br>No. PO: {{ $asset->order_number }}
                        @endif
                    </td>
                </tr>
            @endforeach
            @for($index = $assets->count(); $index < 15; $index++)
                <tr>
                    <td class="number">{{ $index + 1 }}</td>
                    <td></td><td></td><td></td><td></td><td></td>
                </tr>
            @endfor
        </tbody>
    </table>

    <div class="delivery-title">Barang dikirim melalui</div>
    <table class="delivery">
        <tr>
            <th>Perusahaan Pengirim</th><td></td>
            <th>No. Kendaraan</th><td></td>
            <th>Nama Pengemudi</th><td></td>
            <th>Tanda Tangan</th><td></td>
        </tr>
    </table>

    <table class="signatures">
        <tr>
            <td>Mengetahui<div class="signature-space"></div>(________________________)</td>
            <td>Penerima<div class="signature-space"></div>(________________________)</td>
        </tr>
    </table>
</main>
</body>
</html>
