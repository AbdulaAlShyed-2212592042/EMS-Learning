<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Examination Mark Sheet</title>
    <style>
        @page { margin: 20px 24px; }
        body { font-family: DejaVu Sans, sans-serif; font-size: 10px; color: #172033; }
        h1 { margin: 0 0 4px; font-size: 18px; }
        h2 { margin: 8px 0; font-size: 13px; }
        .meta { margin-bottom: 10px; color: #526071; }
        table { width: 100%; border-collapse: collapse; }
        th { background: #eef3f8; }
        th, td { border: 1px solid #ccd4df; padding: 5px 4px; text-align: left; }
    </style>
</head>
<body>
    <h1>{{ $institution->name }} - Examination Mark Sheet</h1>
    <div class="meta">
        {{ $sheet['examination']['name'] }} | {{ $sheet['subject']['name'] }}
        | {{ $sheet['subject']['class'] }}{{ $sheet['subject']['section'] ? ' / '.$sheet['subject']['section'] : '' }}
        | Full marks: {{ $sheet['subject']['full_marks'] }} | Pass marks: {{ $sheet['subject']['pass_marks'] }}
        | Generated {{ $generatedAt->format('Y-m-d H:i') }}
    </div>
    <table>
        <thead>
            <tr><th>Student ID</th><th>Name</th><th>Roll</th><th>Marks</th><th>Status</th><th>Workflow</th><th>Remarks</th></tr>
        </thead>
        <tbody>
        @foreach ($sheet['rows'] as $row)
            <tr>
                <td>{{ $row['student_number'] }}</td>
                <td>{{ $row['student_name'] }}</td>
                <td>{{ $row['roll_number'] }}</td>
                <td>{{ $row['marks_obtained'] === null ? '-' : $row['marks_obtained'] }}</td>
                <td>{{ $row['result_status'] }}</td>
                <td>{{ $row['workflow_status'] }}</td>
                <td>{{ $row['remarks'] }}</td>
            </tr>
        @endforeach
        @if (count($sheet['rows']) === 0)
            <tr><td colspan="7">No eligible students found.</td></tr>
        @endif
        </tbody>
    </table>
</body>
</html>
