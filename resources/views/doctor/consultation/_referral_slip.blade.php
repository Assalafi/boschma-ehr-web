<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Referral Slip</title>
    <style>
        @page {
            size: A4;
            margin: 15mm;
        }
        body {
            font-family: Arial, Helvetica, sans-serif;
            font-size: 12px;
            color: #000;
            margin: 0;
            padding: 0;
            line-height: 1.4;
            position: relative;
        }
        .watermark {
            position: absolute;
            top: 50%;
            left: 50%;
            transform: translate(-50%, -50%);
            opacity: 0.1;
            z-index: 0;
            pointer-events: none;
        }
        .watermark img {
            width: 150px;
            height: 150px;
        }
        .referral-box {
            width: 100%;
            padding: 10px;
            box-sizing: border-box;
            position: relative;
            z-index: 1;
        }
        .header {
            text-align: center;
            font-weight: bold;
            font-size: 14px;
            margin-bottom: 10px;
            text-transform: uppercase;
        }
        .logo-container {
            text-align: center;
            margin-bottom: 5px;
        }
        .logo-container img {
            width: 80px;
            height: 80px;
        }
        table {
            width: 100%;
            border-collapse: collapse;
        }
        td {
            padding: 4px 2px;
            vertical-align: top;
        }
        .label-col {
            width: 35%;
            font-weight: bold;
            padding-right: 8px;
            white-space: nowrap;
        }
        .value-col {
            width: 65%;
        }
        .section-title {
            font-weight: bold;
            text-decoration: underline;
            margin-top: 10px;
            margin-bottom: 2px;
        }
        .list-item {
            padding-left: 15px;
        }
        .footer {
            margin-top: 15px;
            text-align: right;
            font-weight: bold;
        }
        .print-toolbar {
            display: flex;
            justify-content: flex-end;
            gap: 10px;
            padding: 12px 16px;
            margin-bottom: 14px;
            background: #f0f9f6;
            border: 1px solid #c3e6d8;
            border-radius: 8px;
        }
        .print-toolbar a,
        .print-toolbar button {
            display: inline-block;
            padding: 8px 16px;
            font-size: 13px;
            font-weight: 600;
            border-radius: 6px;
            text-decoration: none;
            cursor: pointer;
            border: 1px solid #016634;
        }
        .print-toolbar .btn-print {
            background: #016634;
            color: #fff;
        }
        .print-toolbar .btn-pdf {
            background: #fff;
            color: #016634;
        }
        @media print {
            .no-print {
                display: none !important;
            }
        }
    </style>
</head>
<body>
    @if(!empty($auto_print))
    <div class="print-toolbar no-print">
        <button type="button" class="btn-print" onclick="window.print()">Print Referral Slip</button>
        <a href="{{ $download_url ?? route('doctor.consultation.referral-pdf', request()->route('referral')) }}" class="btn-pdf">Download PDF</a>
    </div>
    @endif
    <!-- Watermark -->
    @if($logo_base64)
    <div class="watermark">
        <img src="{{ $logo_base64 }}" alt="Watermark">
    </div>
    @endif

    <div class="referral-box">
        <!-- Logo and Patient Photo in 2-column table -->
        <table style="margin-bottom: 10px;">
            <tr>
                <td style="width: 50%; text-align: center; padding: 10px;">
                    @if($logo_base64)
                        <img src="{{ $logo_base64 }}" alt="BOSCHMA Logo" style="width: 80px; height: 80px;">
                    @endif
                </td>
                <td style="width: 50%; text-align: center; padding: 10px;">
                    @if($patient_photo_base64)
                        <img src="{{ $patient_photo_base64 }}" alt="Patient Photo" style="width: 80px; height: 80px; object-fit: cover;">
                    @endif
                </td>
            </tr>
        </table>

        <div class="header">BORNO STATE CONTRIBUTORY HEALTHCARE MANAGEMENT AGENCY</div>

        <table>
            <tr>
                <td class="label-col">Authorization Code:</td>
                <td class="value-col">{{ $authorization_code }}</td>
            </tr>
            <tr>
                <td class="label-col">BOSCHMA Number:</td>
                <td class="value-col">{{ $boschma_number }}</td>
            </tr>
            <tr><td colspan="2" style="height: 5px;"></td></tr>
            <tr>
                <td class="label-col">Beneficiary Name:</td>
                <td class="value-col">{{ $beneficiary_name }}</td>
            </tr>
            <tr>
                <td class="label-col">Phone Number:</td>
                <td class="value-col">{{ $phone_number }}</td>
            </tr>
            <tr><td colspan="2" style="height: 5px;"></td></tr>
            <tr>
                <td class="label-col">From Facility:</td>
                <td class="value-col">{{ $from_facility }}</td>
            </tr>
            <tr>
                <td class="label-col">Facility Referred to:</td>
                <td class="value-col">{{ $facility_referred_to }}</td>
            </tr>
        </table>

        @if($presentation)
        <div class="section-title">Presentation:</div>
        @php
            $presentations = explode('*', $presentation);
        @endphp
        @foreach($presentations as $p)
        @if(trim($p))
        <div class="list-item">* {{ trim($p) }}</div>
        @endif
        @endforeach
        @endif

        <div style="height: 10px;"></div>

        <table style="margin-top: 6px;">
            <tr>
                <td class="label-col">Clinical Findings:</td>
                <td class="value-col">{{ $clinical_findings ?: 'N/A' }}</td>
            </tr>
            <tr>
                <td class="label-col">Investigation:</td>
                <td class="value-col">{{ $investigation ?: 'N/A' }}</td>
            </tr>
            <tr>
                <td class="label-col">Diagnosis:</td>
                <td class="value-col">{{ $diagnosis ?: 'N/A' }}</td>
            </tr>
            <tr>
                <td class="label-col">Reason for Referral:</td>
                <td class="value-col">{{ $reason_for_referral }}</td>
            </tr>
            <tr>
                <td class="label-col">Treatment Before Referral:</td>
                <td class="value-col">{{ $treatment_before_referral }}</td>
            </tr>
        </table>

        <div class="footer">
            Date: {{ $date ? $date->format('Y-m-d H:i:s') : 'N/A' }}
        </div>
    </div>
    @if(!empty($auto_print))
    <script>
        window.addEventListener('load', function() {
            window.print();
        });
    </script>
    @endif
</body>
</html>
