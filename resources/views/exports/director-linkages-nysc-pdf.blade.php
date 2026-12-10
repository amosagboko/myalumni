<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <title>Director Linkages</title>
    <style>
        @page { size: A4 portrait; margin: 14mm 12mm; }
        body { font-family: DejaVu Sans, Arial, sans-serif; font-size: 9pt; color: #111827; margin: 0; }
        .report-title { font-size: 14pt; font-weight: bold; color: #132977; margin: 0 0 2px; }
        .report-meta { font-size: 8.5pt; color: #4b5563; margin: 0 0 2px; }
        .filters { margin: 8px 0 10px; padding: 6px 8px; background: #f8fafc; border: 0.5pt solid #e5e7eb; }
        table { width: 100%; border-collapse: collapse; }
        thead { display: table-header-group; }
        th { background: #132977; color: #ffffff; font-size: 8pt; text-align: left; padding: 5px 4px; }
        td { padding: 4px; border: 0.4pt solid #d1d5db; font-size: 8pt; vertical-align: top; }
        tbody tr:nth-child(even) td { background: #f9fafb; }
    </style>
</head>
<body>
    <p class="report-title">Federal University of Lafia</p>
    <p class="report-meta">Director Linkages</p>
    <p class="report-meta">Generated: {{ $generatedAt->format('M d, Y g:i A') }}</p>
    <p class="report-meta">Records: {{ $rows->count() }}</p>
    <div class="filters">
        @foreach ($filters as $label => $value)
            <strong>{{ $label }}:</strong> {{ $value }}@if (! $loop->last) &nbsp;|&nbsp; @endif
        @endforeach
    </div>
    <table>
        <thead>
            <tr>
                <th>Matric</th>
                <th>Name</th>
                <th>Email</th>
                <th>GSM</th>
                <th>Status</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($rows as $row)
                <tr>
                    <td>{{ $row->matric_number }}</td>
                    <td>{{ $row->report_name ?: '—' }}</td>
                    <td>{{ $row->report_email ?: '—' }}</td>
                    <td>{{ $row->phone_number ?: '—' }}</td>
                    <td>{{ (int) $row->nysc_completed === 1 ? 'Completed' : 'Pending' }}</td>
                </tr>
            @empty
                <tr>
                    <td colspan="5">No alumni match this list.</td>
                </tr>
            @endforelse
        </tbody>
    </table>
</body>
</html>
