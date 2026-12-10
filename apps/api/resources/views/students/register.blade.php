<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Student Register</title>
    <style>
        @page { margin: 20px 24px; }
        body { font-family: DejaVu Sans, sans-serif; font-size: 9px; color: #172033; }
        h1 { margin: 0 0 4px; font-size: 18px; }
        .meta { margin-bottom: 10px; color: #526071; }
        table { width: 100%; border-collapse: collapse; }
        th { background: #eef3f8; font-weight: bold; }
        th, td { border: 1px solid #ccd4df; padding: 5px 4px; text-align: left; vertical-align: top; }
        tbody tr:nth-child(even) td { background: #fafbfd; }
    </style>
</head>
<body>
    <h1>{{ $institution->name }} - Student Register</h1>
    <div class="meta">Generated {{ $generatedAt->format('Y-m-d H:i') }} | {{ count($records) }} record(s)</div>
    <table>
        <thead>
            <tr>
                <th>Student number</th>
                <th>Name</th>
                <th>Bangla name</th>
                <th>Guardian</th>
                <th>Guardian phone</th>
                <th>Session</th>
                <th>Class</th>
                <th>Section</th>
                <th>Roll</th>
                <th>Status</th>
            </tr>
        </thead>
        <tbody>
        @forelse ($records as $record)
            <tr>
                <td>{{ $record['student_number'] }}</td>
                <td>{{ $record['full_name'] }}</td>
                <td>{{ $record['full_name_bn'] }}</td>
                <td>{{ $record['guardian_name'] }}</td>
                <td>{{ $record['guardian_phone'] }}</td>
                <td>{{ $record['session'] }}</td>
                <td>{{ $record['class'] }}</td>
                <td>{{ $record['section'] }}</td>
                <td>{{ $record['roll_number'] }}</td>
                <td>{{ $record['status'] }}</td>
            </tr>
        @empty
            <tr><td colspan="10">No student records found.</td></tr>
        @endforelse
        </tbody>
    </table>
</body>
</html>
