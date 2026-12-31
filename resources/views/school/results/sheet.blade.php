@extends('layouts.app')

@section('title', 'Score entry')

@section('content')
    <h1>{{ $sheet->class }} · {{ $sheet->subject }}</h1>
    <p>{{ $sheet->component }} (out of {{ (float) $sheet->max_mark }}) · {{ $sheet->term }} · {{ $sheet->status }}</p>
    @if ($sheet->return_reason && $sheet->status === 'returned')<p>Returned: {{ $sheet->return_reason }}</p>@endif
    @if (session('status'))<p>{{ session('status') }}</p>@endif
    @foreach ($errors->all() as $error)<p role="alert">{{ $error }}</p>@endforeach

    <form method="post" action="{{ route('results.sheets.update', $sheet->id) }}">
        @csrf @method('put')
        <div style="overflow-x:auto">
            <table>
                <tr><th>Student</th><th>Score</th><th>Status</th></tr>
                @foreach ($students as $student)
                    @php($entry = $entries->get($student->id))
                    <tr>
                        <td>{{ $student->last_name }} {{ $student->first_name }}<br><small>{{ $student->admission_no }}</small></td>
                        <td><input type="number" step="0.01" min="0" max="{{ $sheet->max_mark }}" name="rows[{{ $student->id }}][score]" value="{{ old("rows.{$student->id}.score", $entry?->score) }}" @disabled(! $editable)></td>
                        <td>
                            <select name="rows[{{ $student->id }}][status]" @disabled(! $editable)>
                                @foreach (['entered', 'absent', 'excused'] as $status)
                                    <option @selected(old("rows.{$student->id}.status", $entry?->entry_status ?? 'entered') === $status)>{{ $status }}</option>
                                @endforeach
                            </select>
                        </td>
                    </tr>
                @endforeach
            </table>
        </div>
        @if ($editable)
            <button>Save</button> <button name="submit" value="1">Save and submit</button>
        @endif
    </form>

    @if ($sheet->status === 'submitted' && auth()->user()->can('results.review'))
        <form method="post" action="{{ route('results.sheets.review', $sheet->id) }}">
            @csrf
            <input name="reason" placeholder="Reason, if returning">
            <button name="decision" value="approve">Approve</button>
            <button name="decision" value="return">Return</button>
        </form>
    @endif
@endsection
