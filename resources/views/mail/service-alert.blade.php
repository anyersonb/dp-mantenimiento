<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
</head>
<body style="font-family: Arial, Helvetica, sans-serif; color:#1e293b; background:#f8fafc; padding:24px;">
    @php
        $blocks = [
            'overdue_urgent' => ['color' => '#b91c1c', 'bg' => '#fee2e2'],
            'overdue_tolerated' => ['color' => '#b45309', 'bg' => '#fef3c7'],
            'upcoming' => ['color' => '#0369a1', 'bg' => '#e0f2fe'],
        ];
        $cell = 'padding:6px 8px; border:1px solid #e2e8f0; font-size:13px;';
    @endphp

    <div style="max-width:760px; margin:0 auto; background:#fff; border-radius:12px; padding:24px;">
        <h2 style="color:#b45309; margin-top:0;">{{ __('alerts.mail_heading') }}</h2>
        <p>{{ __('alerts.mail_intro', ['count' => $count, 'date' => now()->format('Y-m-d')]) }}</p>

        @foreach ($blocks as $key => $style)
            @php $rows = $sections[$key] ?? []; @endphp
            @if (count($rows))
                <h3 style="color:{{ $style['color'] }}; margin:24px 0 4px;">{{ __('alerts.mail_section_'.$key) }} ({{ count($rows) }})</h3>
                <p style="margin:0 0 8px; font-size:13px; color:#475569;">{{ __('alerts.mail_section_'.$key.'_help') }}</p>

                <table style="width:100%; border-collapse: collapse;">
                    <thead>
                        <tr style="background:{{ $style['bg'] }};">
                            <th style="text-align:left; {{ $cell }}">{{ __('fleet.id_code') }}</th>
                            <th style="text-align:left; {{ $cell }}">{{ __('alerts.mail_col_machine') }}</th>
                            <th style="text-align:left; {{ $cell }}">{{ __('fleet.location') }}</th>
                            <th style="text-align:left; {{ $cell }}">{{ __('alerts.mail_col_remaining') }}</th>
                            <th style="text-align:left; {{ $cell }}">{{ __('alerts.mail_col_last_reading') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($rows as $row)
                            @php
                                /** @var \App\Models\Machine $machine */
                                $machine = $row['machine'];
                                $kind = collect([$machine->category?->display_name, $machine->make?->name, $machine->model])->filter()->implode(' · ');
                            @endphp
                            <tr>
                                <td style="{{ $cell }} font-weight:bold;">{{ $machine->id_code }}</td>
                                <td style="{{ $cell }}">{{ $kind !== '' ? $kind : '—' }}</td>
                                <td style="{{ $cell }}">{{ $machine->location?->display_name ?? '—' }}</td>
                                <td style="{{ $cell }} color:{{ $style['color'] }}; font-weight:bold;">{{ $machine->formatMeter($row['remaining']) }}</td>
                                <td style="{{ $cell }}">
                                    {{ $machine->formatMeter($machine->current_hours) }}
                                    @if ($machine->current_hours_date)
                                        <span style="color:#64748b;">({{ $machine->current_hours_date->format('Y-m-d') }})</span>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            @endif
        @endforeach

        <p style="margin-top:24px;">
            <a href="{{ url('/admin') }}" style="background:#f59e0b; color:#111827; padding:10px 18px; border-radius:8px; text-decoration:none; font-weight:600;">
                {{ __('alerts.mail_cta') }}
            </a>
        </p>
    </div>
</body>
</html>
