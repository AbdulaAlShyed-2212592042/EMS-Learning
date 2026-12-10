<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <style>
        @page { margin: 24mm; }
        body { color: #172033; font-family: DejaVu Sans, sans-serif; }
        .certificate { border: 2px solid #263c57; min-height: 145mm; padding: 18mm; text-align: center; }
        .institution { color: #40536b; font-size: 15px; }
        h1 { font-size: 28px; margin: 18px 0 8px; }
        .type { color: #40536b; font-size: 14px; text-transform: uppercase; }
        .student { font-size: 25px; font-weight: bold; margin: 25px 0 12px; }
        .content { font-size: 15px; line-height: 1.8; margin: 20px auto; max-width: 700px; white-space: pre-wrap; }
        .meta { color: #40536b; font-size: 12px; margin-top: 24px; }
        .revoked { border-color: #9c2525; color: #9c2525; }
    </style>
</head>
<body>
    @php($snapshot = $certificate['snapshot'])
    <main class="certificate {{ $certificate['status'] === 'revoked' ? 'revoked' : '' }}">
        <div class="institution">{{ $snapshot['institution_name'] }}</div>
        @if(!empty($snapshot['institution_address']))
            <div class="institution">{{ $snapshot['institution_address'] }}</div>
        @endif
        <h1>{{ $snapshot['template_name'] }}</h1>
        <div class="type">{{ $snapshot['certificate_type'] }}</div>
        <div class="student">{{ $snapshot['student_name'] }}</div>
        @if(!empty($snapshot['student_name_bn']))
            <div class="student">{{ $snapshot['student_name_bn'] }}</div>
        @endif
        <div class="content">{{ $snapshot['content'] }}</div>
        <div class="meta">
            Certificate no. {{ $snapshot['certificate_number'] }}
            &nbsp; | &nbsp; Issued {{ $snapshot['issued_on'] }}
            @if($certificate['status'] === 'revoked')
                &nbsp; | &nbsp; REVOKED — {{ $certificate['revocation_reason'] }}
            @endif
        </div>
    </main>
</body>
</html>
