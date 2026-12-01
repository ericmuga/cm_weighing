<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>IDT Transfer {{ $transfer->id }}</title>
    <style>
        @page {
            size: A4 portrait;
            margin: 0;
        }

        * {
            box-sizing: border-box;
        }

        body {
            margin: 0;
            color: #111;
            font-family: Arial, sans-serif;
            font-size: 13px;
        }

        .document {
            width: 100%;
            max-width: 190mm;
            margin: 0 auto;
            padding: 12mm;
        }

        .header {
            border-bottom: 3px solid #222;
            display: flex;
            align-items: center;
            justify-content: space-between;
            padding-bottom: 8px;
            position: relative;
        }

        .brand {
            display: flex;
            flex-direction: column;
            align-items: center;
            width: 100%;
            text-align: center;
        }

        .brand img {
            width: 90px;
            height: 90px;
            object-fit: contain;
        }

        .brand h1 {
            margin: 5px 0 0;
            font-size: 18px;
        }

        .brand p {
            margin: 3px 0 0;
            color: #555;
            font-size: 12px;
        }

        .document-number {
            position: absolute;
            right: 0;
            top: 8px;
            flex-shrink: 0;
            text-align: right;
        }

        .document-number strong {
            display: block;
            font-size: 17px;
        }

        h2 {
            margin: 18px 0 10px;
            text-align: center;
            text-decoration: underline;
        }

        .route {
            margin: 10px 0 14px;
            padding: 12px;
            border: 1px solid #333;
            font-size: 16px;
            font-weight: bold;
            text-align: center;
        }

        table {
            width: 100%;
            border-collapse: collapse;
        }

        .details td {
            border: 1px solid #333;
            padding: 8px;
            vertical-align: top;
        }

        .label {
            width: 24%;
            background: #eee;
            font-weight: bold;
        }

        .signatures {
            margin-top: 22px;
        }

        .signature-table td {
            width: 50%;
            height: 82px;
            border: 1px solid #333;
            padding: 8px;
            vertical-align: top;
        }

        .signature-line {
            margin-top: 48px;
            border-top: 1px solid #111;
            text-align: center;
            padding-top: 4px;
            font-weight: bold;
        }

        .stamp-box {
            min-height: 50px;
        }

        .footer {
            margin-top: 10px;
            display: flex;
            justify-content: space-between;
            color: #555;
            font-size: 11px;
        }

        .actions {
            margin: 12px auto;
            max-width: 190mm;
            text-align: right;
        }

        .actions button {
            border: 0;
            border-radius: 4px;
            background: #0d6efd;
            color: #fff;
            cursor: pointer;
            font-size: 14px;
            padding: 8px 14px;
        }

        @media print {
            .actions {
                display: none;
            }

            body img:not(.brand-logo),
            .thumbnail,
            .thumbnails {
                display: none !important;
            }

            * {
                -webkit-print-color-adjust: exact;
                print-color-adjust: exact;
            }
        }
    </style>
</head>
<body>
    <div class="actions">
        <button type="button" onclick="window.print()">Print / Save as PDF</button>
    </div>

    <main class="document">
        <header class="header">
            <div class="brand">
                <img class="brand-logo" src="{{ asset('assets/img/choice1.png') }}" alt="CML Calibra">
                <div>
                    <h1>Choice Meats Weight Management System</h1>
                    <p>Internal Transfer Document</p>
                </div>
            </div>
            <div class="document-number">
                <span>IDT Number</span>
                <strong>{{ $transfer->id }}</strong>
            </div>
        </header>

        <h2>IDT TRANSFER</h2>

        <div class="route">
            IDT Transfer From {{ $fromLocationName }} ({{ $transfer->from_location_code }})
            to {{ $toLocationName }} ({{ $transfer->to_location_code }})
        </div>

        <table class="details">
            <tr>
                <td class="label">Product Code</td>
                <td>{{ $transfer->item_code }}</td>
                <td class="label">Product Name</td>
                <td>{{ $transfer->item_description ?? '-' }}</td>
            </tr>
            <tr>
                <td class="label">Batch No.</td>
                <td>{{ $transfer->batch_no ?: '-' }}</td>
                <td class="label">Transfer Type</td>
                <td>{{ ucfirst($transfer->transfer_type) }}</td>
            </tr>
            <tr>
                <td class="label">Scale Reading</td>
                <td>{{ number_format($transfer->scale_reading, 2) }} kg</td>
                <td class="label">Net Weight</td>
                <td><strong>{{ number_format($transfer->net_weight, 2) }} kg</strong></td>
            </tr>
            <tr>
                <td class="label">Number of Pieces</td>
                <td>{{ $transfer->no_of_pieces ?: '-' }}</td>
                <td class="label">Vehicle No.</td>
                <td>{{ $transfer->vehicle_no ?: '-' }}</td>
            </tr>
            <tr>
                <td class="label">Narration</td>
                <td colspan="3">{{ $transfer->narration ?: '-' }}</td>
            </tr>
            <tr>
                <td class="label">Issued By</td>
                <td>{{ $transfer->issued_by ?? '-' }}</td>
                <td class="label">Created At</td>
                <td>{{ \Carbon\Carbon::parse($transfer->created_at)->format('d/m/Y H:i:s') }}</td>
            </tr>
        </table>

        <section class="signatures">
            <table class="signature-table">
                <tr>
                    <td>
                        Issued By
                        <div style="margin-top: 18px; font-weight: bold;">{{ $transfer->issued_by ?? '-' }}</div>
                        <div class="signature-line">Signature / Date</div>
                    </td>
                    <td>
                        Approved By
                        <div class="signature-line">Name / Signature / Date</div>
                    </td>
                </tr>
                <tr>
                    <td>
                        Received By
                        <div class="signature-line">Name / Signature / Date</div>
                    </td>
                    <td>
                        Official Stamp
                        <div class="stamp-box"></div>
                    </td>
                </tr>
            </table>
        </section>

        <footer class="footer">
            <span>Transfer document for IDT No. {{ $transfer->id }}</span>
            <span>Printed: {{ now()->format('d/m/Y H:i:s') }}</span>
        </footer>
    </main>
</body>
</html>
