<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Report cards · {{ $class }} · {{ $term }}</title>
    <style>
        @page { size: A4 landscape; margin: 12mm; }
        body { font-family: DejaVu Sans, Arial, sans-serif; font-size: 12px; color: #111; background: #fff; }
        .sheet { page-break-after: always; }
        h1, h2 { text-align: center; margin: 4px; }
        table { width: 100%; border-collapse: collapse; margin: 8px 0; }
        th, td { border: 1px solid #555; padding: 4px; text-align: center; }
        td:first-child { text-align: left; }
        .sign { display: flex; justify-content: space-between; margin-top: 36px; }
        .sign span { border-top: 1px solid #111; width: 30%; text-align: center; }
    </style>
</head>
<body>
@foreach ($students as $student)
    @php($row = $rows[$student->id])
    @php($saved = $remarks->get($student->id))
    @php($ratings = json_decode($saved->ratings ?? '[]', true))
    <div class="sheet">
        <h1>{{ config('app.name') }}</h1>
        <h2>Student Academic Result</h2>
        <p><b>{{ $student->last_name }} {{ $student->first_name }}</b> · {{ $student->admission_no }} · {{ $class }} · {{ $term }}</p>
        <p>Average: <b>{{ $row['average'] ?? 'Incomplete' }}</b> · Position: <b>{{ $row['position'] ?? '—' }}</b> · Cumulative average: <b>{{ $cumulative[$student->id]['average'] ?? '—' }}</b></p>
        <table>
            <tr><th>Subject</th>@foreach ($components as $name)<th>{{ $name }}</th>@endforeach<th>Percent</th><th>Cumulative</th><th>Grade</th></tr>
            @foreach ($row['subjects'] as $id => $subject)
                <tr>
                    <td>{{ $subjects[$id] ?? '' }}</td>
                    @foreach ($components as $code => $name)<td>{{ $subject['scores'][$code] ?? '—' }}</td>@endforeach
                    <td>{{ $subject['percent'] ?? '—' }}</td>
                    <td>{{ $cumulative[$student->id]['subjects'][$id] ?? '—' }}</td>
                    <td>{{ $subject['grade'] ?? '—' }}</td>
                </tr>
            @endforeach
        </table>
        <p>@foreach ($traits as $key => $label){{ $label }}: <b>{{ $ratings[$key] ?? '—' }}</b>/5 &nbsp; @endforeach</p>
        <p>Class teacher’s remark: {{ $saved->teacher_remark ?? '' }}</p>
        <p>Principal’s remark: {{ $saved->principal_remark ?? '' }}</p>
        <div class="sign"><span>Class teacher</span><span>Principal</span></div>
    </div>
@endforeach
</body>
</html>
