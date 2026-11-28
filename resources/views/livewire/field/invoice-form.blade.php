<div>
    @if ($submitted)
        <div class="field-card success-box">
            <div class="check">✅</div>
            <h2>{{ __('invoices.field_success') }}</h2>
            <p class="muted">{{ __('invoices.field_success_detail') }}</p>
            <button type="button" class="btn btn-primary" wire:click="startNew">
                {{ __('invoices.field_new') }}
            </button>
        </div>
    @else
        <form wire:submit="save" class="field-card">
            <label for="machine-search">{{ __('field.machine_search_label') }}</label>

            @if ($machineId)
                <div class="selected-machine">
                    <span>{{ $machineLabel }}</span>
                    <button type="button" wire:click="clearMachine">{{ __('field.machine_change') }}</button>
                </div>
            @else
                <input id="machine-search" type="text" wire:model.live.debounce.300ms="search"
                       placeholder="{{ __('field.machine_search_placeholder') }}" inputmode="text" autocomplete="off">
                @if (count($machineResults))
                    <div class="machine-list">
                        @foreach ($machineResults as $m)
                            <button type="button" wire:click="selectMachine({{ (int) $m['id'] }})">{{ $m['id_code'] }}</button>
                        @endforeach
                    </div>
                @endif
            @endif
            @error('machineId') <div class="error-msg">{{ $message }}</div> @enderror

            <label for="invoice-date">{{ __('invoices.field_date') }}</label>
            <input id="invoice-date" type="date" wire:model="invoiceDate" max="{{ \App\Livewire\Field\InvoiceForm::localToday() }}" required>
            @error('invoiceDate') <div class="error-msg">{{ $message }}</div> @enderror

            <label>{{ __('invoices.field_files') }}</label>
            <p class="muted" style="margin:.15rem 0 .5rem; font-size:.85rem;">
                {{ __('invoices.field_files_help', ['max' => \App\Livewire\Field\InvoiceForm::MAX_FILES, 'size' => \App\Livewire\Field\InvoiceForm::MAX_FILE_KB / 1024]) }}
            </p>

            <div style="display:flex; gap:.5rem; flex-wrap:wrap;">
                <label class="btn btn-outline" style="flex:1; cursor:pointer; margin:0; position:relative; overflow:hidden; color:#334155;">
                    📷 {{ __('invoices.field_take_photo') }}
                    <input type="file" accept="image/*" capture="environment" wire:model="newFiles"
                           style="position:absolute; inset:0; width:100%; height:100%; padding:0; margin:0; border:0; opacity:0; cursor:pointer;">
                </label>
                <label class="btn btn-outline" style="flex:1; cursor:pointer; margin:0; position:relative; overflow:hidden; color:#334155;">
                    📎 {{ __('invoices.field_choose_files') }}
                    <input type="file" accept="image/*,application/pdf" multiple wire:model="newFiles"
                           style="position:absolute; inset:0; width:100%; height:100%; padding:0; margin:0; border:0; opacity:0; cursor:pointer;">
                </label>
            </div>

            <p class="muted" wire:loading wire:target="newFiles" style="margin:.5rem 0 0;">⏳ {{ __('invoices.field_uploading') }}</p>

            @if (count($files))
                <ul style="list-style:none; padding:0; margin:.75rem 0 0;">
                    @foreach ($files as $i => $file)
                        <li wire:key="invoice-file-{{ $i }}-{{ $file->getFilename() }}"
                            style="display:flex; align-items:center; gap:.5rem; padding:.4rem 0; border-bottom:1px solid #e2e8f0;">
                            <span style="flex:1; overflow:hidden; text-overflow:ellipsis; white-space:nowrap;">
                                {{ str_ends_with(strtolower($file->getClientOriginalName()), '.pdf') ? '📄' : '🖼️' }}
                                {{ $file->getClientOriginalName() }}
                            </span>
                            <button type="button" wire:click="removeFile({{ $i }})"
                                    style="background:none; border:0; color:#b91c1c; font-weight:600;">
                                {{ __('invoices.field_remove') }}
                            </button>
                        </li>
                    @endforeach
                </ul>
            @endif
            @error('files') <div class="error-msg">{{ $message }}</div> @enderror
            @foreach ($errors->get('files.*') as $messages)
                @foreach ($messages as $message)
                    <div class="error-msg">{{ $message }}</div>
                @endforeach
            @endforeach

            <label for="invoice-total">{{ __('invoices.field_total') }}</label>
            <input id="invoice-total" type="number" step="0.01" min="0" inputmode="decimal" wire:model="total">
            @error('total') <div class="error-msg">{{ $message }}</div> @enderror

            <label for="invoice-vendor">{{ __('invoices.field_vendor') }}</label>
            <input id="invoice-vendor" type="text" maxlength="150" wire:model="vendor"
                   placeholder="{{ __('invoices.field_vendor_placeholder') }}">
            @error('vendor') <div class="error-msg">{{ $message }}</div> @enderror

            <label for="invoice-note">{{ __('invoices.field_note') }}</label>
            <textarea id="invoice-note" rows="3" maxlength="1000" wire:model="note"
                      placeholder="{{ __('invoices.field_note_placeholder') }}"></textarea>
            @error('note') <div class="error-msg">{{ $message }}</div> @enderror

            @error('save') <div class="error-msg" style="margin-top:.75rem;">{{ $message }}</div> @enderror

            <button type="submit" class="btn btn-primary" style="margin-top:1rem;"
                    wire:loading.attr="disabled" wire:target="save,newFiles">
                {{ __('invoices.field_submit') }}
            </button>
        </form>
    @endif
</div>
