<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>{{ $receipt['receipt_number'] }}</title>
    <style>
        @font-face {
            font-family: "Noto Sans Bengali";
            font-style: normal;
            font-weight: normal;
            src: url("{{ resource_path('fonts/NotoSansBengali[wdth,wght].ttf') }}") format("truetype");
        }
        body { color: #172033; font-family: "Noto Sans Bengali", "DejaVu Sans", sans-serif; font-size: 11px; margin: 32px; }
        h1, h2, p { margin: 0 0 10px; }
        h1 { font-size: 20px; }
        h2 { font-size: 14px; margin-top: 22px; }
        .bengali { color: #46536a; font-size: 12px; }
        .muted { color: #5d6879; }
        .grid { border: 1px solid #d5dce7; padding: 14px; }
        table { border-collapse: collapse; margin-top: 12px; width: 100%; }
        th, td { border: 1px solid #d5dce7; padding: 8px; text-align: left; }
        th { background: #f0f3f8; }
        .amount { text-align: right; }
        .status { color: #9a3412; font-weight: bold; }
    </style>
</head>
<body>
    @php($snapshot = $receipt['snapshot'])
    <h1>{{ $snapshot['institution_name'] ?? 'Institution' }}</h1>
    <p class="muted">
        {{ $snapshot['institution_address'] ?? '' }}
        @if (!empty($snapshot['institution_phone'])) · {{ $snapshot['institution_phone'] }} @endif
        @if (!empty($snapshot['institution_email'])) · {{ $snapshot['institution_email'] }} @endif
    </p>
    <div class="grid">
        <h1>{{ $snapshot['receipt_title_en'] ?? 'Payment receipt' }}</h1>
        <p class="bengali">{{ $snapshot['receipt_title_bn'] ?? 'পেমেন্ট রসিদ' }}</p>
        <p><strong>Receipt number:</strong> {{ $receipt['receipt_number'] }}</p>
        <p><strong>Issued:</strong> {{ $receipt['issued_at'] }}</p>
        @if ($receipt['status'] === 'cancelled')
            <p class="status">CANCELLED · {{ $receipt['cancellation_reason'] }}</p>
        @endif
    </div>

    <h2>Student / শিক্ষার্থী</h2>
    <p><strong>{{ $snapshot['student_name'] ?? $receipt['student']['full_name'] }}</strong></p>
    <p><strong>Student number / শিক্ষার্থী নম্বর:</strong> {{ $snapshot['student_number'] ?? $receipt['student']['student_number'] }}</p>
    <p><strong>Payment date / পেমেন্টের তারিখ:</strong> {{ $snapshot['payment_date'] ?? $receipt['payment']['payment_date'] }}</p>
    <p><strong>Method / মাধ্যম:</strong> {{ $snapshot['payment_method'] ?? '' }}</p>
    @if (!empty($snapshot['reference']))
        <p><strong>Reference / রেফারেন্স:</strong> {{ $snapshot['reference'] }}</p>
    @endif

    <h2>Allocation details / অর্থ বণ্টনের বিবরণ</h2>
    <table>
        <thead>
            <tr>
                <th>Invoice / চালান</th>
                <th>Academic year · class · section / শিক্ষাবর্ষ · শ্রেণি · শাখা</th>
                <th>Fee category / ফি</th>
                <th class="amount">Amount (BDT) / পরিমাণ</th>
            </tr>
        </thead>
        <tbody>
            @forelse (($snapshot['allocations'] ?? []) as $allocation)
                <tr>
                    <td>{{ $allocation['invoice_number'] ?? 'Student credit' }}</td>
                    <td>
                        {{ $allocation['academic_year_name'] ?? '—' }}
                        · {{ $allocation['class_name'] ?? '—' }}
                        · {{ $allocation['section_name'] ?? '—' }}
                    </td>
                    <td>{{ $allocation['category_name'] ?? $allocation['allocation_type'] ?? '—' }}</td>
                    <td class="amount">{{ number_format(((int) ($allocation['amount_minor'] ?? 0)) / 100, 2) }}</td>
                </tr>
            @empty
                <tr><td colspan="4">No invoice allocation is recorded.</td></tr>
            @endforelse
            @if (($snapshot['student_credit_minor'] ?? 0) > 0)
                <tr>
                    <td colspan="3">Unallocated student credit / অবণ্টিত শিক্ষার্থী ক্রেডিট</td>
                    <td class="amount">{{ number_format(((int) $snapshot['student_credit_minor']) / 100, 2) }}</td>
                </tr>
            @endif
        </tbody>
    </table>
    <h2>Total received / মোট প্রাপ্তি</h2>
    <p><strong>{{ $receipt['currency'] }} {{ number_format(((int) $receipt['amount_minor']) / 100, 2) }}</strong></p>
    <p class="muted">Issued by / ইস্যুকারী: {{ $snapshot['issued_by_name'] ?? $receipt['issued_by_name'] ?? 'Authorized finance user' }}</p>
</body>
</html>
