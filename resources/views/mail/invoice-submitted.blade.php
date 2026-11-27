<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
</head>
<body style="font-family: Arial, Helvetica, sans-serif; color:#1e293b; background:#f8fafc; padding:24px;">
    <div style="max-width:640px; margin:0 auto; background:#fff; border-radius:12px; padding:24px;">
        <h2 style="color:#b45309; margin-top:0;">{{ __('invoices.mail_heading') }}</h2>
        <p>{{ __('invoices.mail_intro', ['user' => $submission->submitter?->name ?? __('invoices.unknown_user')]) }}</p>

        <table style="width:100%; border-collapse: collapse; margin-top:16px;">
            <tr>
                <th style="text-align:left; padding:8px; border:1px solid #e2e8f0; background:#fef3c7;">{{ __('invoices.mail_machine') }}</th>
                <td style="padding:8px; border:1px solid #e2e8f0;">{{ $submission->machine?->id_code ?? '—' }}</td>
            </tr>
            <tr>
                <th style="text-align:left; padding:8px; border:1px solid #e2e8f0; background:#fef3c7;">{{ __('invoices.mail_date') }}</th>
                <td style="padding:8px; border:1px solid #e2e8f0;">{{ $submission->invoice_date?->format('Y-m-d') ?? '—' }}</td>
            </tr>
            <tr>
                <th style="text-align:left; padding:8px; border:1px solid #e2e8f0; background:#fef3c7;">{{ __('invoices.mail_vendor') }}</th>
                <td style="padding:8px; border:1px solid #e2e8f0;">{{ $submission->vendor ?: '—' }}</td>
            </tr>
            <tr>
                <th style="text-align:left; padding:8px; border:1px solid #e2e8f0; background:#fef3c7;">{{ __('invoices.mail_total') }}</th>
                <td style="padding:8px; border:1px solid #e2e8f0;">{{ $submission->total !== null ? number_format((float) $submission->total, 2) : '—' }}</td>
            </tr>
            <tr>
                <th style="text-align:left; padding:8px; border:1px solid #e2e8f0; background:#fef3c7;">{{ __('invoices.mail_note') }}</th>
                <td style="padding:8px; border:1px solid #e2e8f0; white-space:pre-line;">{{ $submission->note ?: '—' }}</td>
            </tr>
            <tr>
                <th style="text-align:left; padding:8px; border:1px solid #e2e8f0; background:#fef3c7;">{{ __('invoices.mail_uploaded_by') }}</th>
                <td style="padding:8px; border:1px solid #e2e8f0;">{{ $submission->submitter?->name ?? '—' }}</td>
            </tr>
            <tr>
                <th style="text-align:left; padding:8px; border:1px solid #e2e8f0; background:#fef3c7;">{{ __('invoices.mail_files') }}</th>
                <td style="padding:8px; border:1px solid #e2e8f0;">
                    {{ $submission->files->count() }}
                    — {{ $attachFiles ? __('invoices.mail_attached') : __('invoices.mail_not_attached') }}
                </td>
            </tr>
        </table>

        <p style="margin-top:24px;">
            <a href="{{ $panelUrl }}" style="background:#f59e0b; color:#111827; padding:10px 18px; border-radius:8px; text-decoration:none; font-weight:600;">
                {{ __('invoices.mail_cta') }}
            </a>
        </p>
    </div>
</body>
</html>
