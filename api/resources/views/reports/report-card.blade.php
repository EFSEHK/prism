{{-- Urdu/RTL limitation: barryvdh/laravel-dompdf does not shape Arabic or Urdu text reliably. This card is a Latin/English layout only. --}}
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Report card</title>
    <style>
        body { font-family: DejaVu Sans, sans-serif; font-size: 12px; color: #111; }
        h1 { font-size: 18px; margin: 0 0 4px; }
        h2 { font-size: 14px; margin: 16px 0 8px; }
        .muted { color: #555; }
        table { width: 100%; border-collapse: collapse; margin-top: 8px; }
        th, td { border: 1px solid #ccc; padding: 4px 6px; text-align: left; }
        th { background: #f3f4f6; }
    </style>
</head>
<body>
    <h1>{{ $settings->school_name ?: 'Report card' }}</h1>
    @if ($settings->address)
        <p class="muted">{{ $settings->address }}</p>
    @endif
    <p>
        <strong>{{ $student->first_name }} {{ $student->last_name }}</strong>
        @if ($student->admission_no)
            · {{ $student->admission_no }}
        @endif
        @if (! $student->is_active)
            · inactive
        @endif
    </p>
    <p class="muted">
        @if ($student->section)
            {{ $student->section->schoolClass->name ?? '' }} {{ $student->section->name }}
        @endif
        @if ($year)
            · {{ $year->name }}
        @endif
        · pass mark {{ $passMark }}
    </p>

    <h2>Marks</h2>
    @if ($rows->isEmpty())
        <p class="muted">No mark entries for this student in the selected year.</p>
    @else
        <table>
            <thead>
                <tr>
                    <th>Assessment</th>
                    <th>Subject</th>
                    <th>Marks</th>
                    <th>Max</th>
                    <th>%</th>
                    <th>Result</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($rows as $row)
                    <tr>
                        <td>{{ $row['assessment'] }}</td>
                        <td>{{ $row['subject'] }}</td>
                        <td>{{ $row['marks_obtained'] }}</td>
                        <td>{{ $row['max_marks'] }}</td>
                        <td>{{ $row['percent'] }}</td>
                        <td>{{ $row['passed'] ? 'Pass' : 'Below pass mark' }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif
</body>
</html>
