@php
    /** @var \App\Models\InvoiceSubmission $record */
    $files = $getRecord()->files;
@endphp

<div>
    @if ($files->isEmpty())
        <p class="text-sm text-gray-500">{{ __('invoices.no_files') }}</p>
    @else
        <div style="display:grid; grid-template-columns:repeat(auto-fill,minmax(220px,1fr)); gap:1rem;">
            @foreach ($files as $file)
                @php $url = route('invoice-files.download', $file); @endphp
                <div style="border:1px solid #e2e8f0; border-radius:.5rem; padding:.5rem;">
                    @if ($file->isImage())
                        <a href="{{ $url }}" target="_blank" rel="noopener">
                            <img src="{{ $url }}" alt="{{ $file->original_name }}" loading="lazy"
                                 style="width:100%; height:auto; max-height:320px; object-fit:contain; border-radius:.35rem;">
                        </a>
                    @else
                        <a href="{{ $url }}" target="_blank" rel="noopener" class="text-primary-600 underline">
                            📄 {{ __('invoices.open_pdf') }}
                        </a>
                    @endif
                    <div class="text-xs text-gray-500" style="margin-top:.35rem; word-break:break-all;">{{ $file->original_name }}</div>
                </div>
            @endforeach
        </div>
    @endif
</div>
