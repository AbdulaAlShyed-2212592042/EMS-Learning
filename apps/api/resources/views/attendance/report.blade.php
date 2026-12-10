<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Attendance Report</title>
    <style>
        @page { margin: 20px 24px; }
        body { font-family: DejaVu Sans, sans-serif; font-size: 9px; color: #172033; }
        h1 { margin: 0 0 4px; font-size: 18px; }
        h2 { margin: 14px 0 6px; font-size: 12px; }
        .meta { margin-bottom: 10px; color: #526071; }
        table { width: 100%; border-collapse: collapse; }
        th { background: #eef3f8; }
        th, td { border: 1px solid #ccd4df; padding: 5px 4px; text-align: left; }
    </style>
</head>
<body>
    <h1>{{ $institution->name }} - Attendance Report</h1>
    <div class="meta">{{ ucfirst($data['scope']) }} attendance | {{ $data['from'] }} to {{ $data['to'] }} | Generated {{ $generatedAt->format('Y-m-d H:i') }}</div>
    <h2>Daily summary</h2>
    <table>
        <thead><tr><th>Date</th><th>Present</th><th>Absent</th><th>Late</th></tr></thead>
        <tbody>
        @foreach (collect($data['summary'])->pluck('date')->unique()->sort()->values() as $date)
            @php($summary = collect($data['summary'])->where('date', $date))
            <tr>
                <td>{{ $date }}</td>
                <td>{{ optional($summary->firstWhere('status', 'present'))['count'] ?? 0 }}</td>
                <td>{{ optional($summary->firstWhere('status', 'absent'))['count'] ?? 0 }}</td>
                <td>{{ optional($summary->firstWhere('status', 'late'))['count'] ?? 0 }}</td>
            </tr>
        @endforeach
        @if (count($data['summary']) === 0)
            <tr><td colspan="4">No attendance records in this range.</td></tr>
        @endif
        </tbody>
    </table>
    <h2>Recorded absences</h2>
    <table>
        <thead>
            <tr>
                <th>Date</th>
                <th>{{ $data['scope'] === 'student' ? 'Student ID' : 'Employee ID' }}</th>
                <th>Name</th>
                @if ($data['scope'] === 'student')
                    <th>Class</th><th>Section</th><th>Roll</th>
                @endif
            </tr>
        </thead>
        <tbody>
        @foreach ($data['absent']['data'] as $record)
            <tr>
                <td>{{ $record['date'] }}</td>
                <td>{{ $record['student_number'] ?? $record['employee_number'] }}</td>
                <td>{{ $record['full_name'] }}</td>
                @if ($data['scope'] === 'student')
                    <td>{{ $record['class'] }}</td><td>{{ $record['section'] }}</td><td>{{ $record['roll_number'] }}</td>
                @endif
            </tr>
        @endforeach
        @if (count($data['absent']['data']) === 0)
            <tr><td colspan="{{ $data['scope'] === 'student' ? 6 : 3 }}">No absences recorded.</td></tr>
        @endif
        </tbody>
    </table>
</body>
</html>
