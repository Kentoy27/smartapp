<div class="osds-pmis-editor">
    <style>
        .osds-pmis-editor {
            display: grid;
            gap: 18px;
        }

        .osds-pmis-intro,
        .osds-pmis-tools,
        .osds-pmis-entry,
        .osds-pmis-records,
        .osds-pmis-schedule {
            background: var(--bg-panel);
            border: 1px solid var(--border);
            border-radius: 14px;
            box-shadow: var(--shadow-sm, 0 2px 8px rgba(20, 38, 63, .06));
            padding: 20px;
        }

        .osds-pmis-heading {
            align-items: flex-start;
            display: flex;
            flex-wrap: wrap;
            gap: 16px;
            justify-content: space-between;
        }

        .osds-pmis-heading h1 {
            margin: 0 0 6px;
        }

        .osds-pmis-heading p,
        .osds-pmis-help {
            color: var(--text-faint);
            margin: 0;
        }

        .osds-pmis-actions,
        .osds-pmis-import {
            align-items: center;
            display: flex;
            flex-wrap: wrap;
            gap: 10px;
        }

        .osds-pmis-actions a,
        .osds-pmis-import button,
        .osds-pmis-save {
            align-items: center;
            border: 1px solid var(--border);
            border-radius: 9px;
            cursor: pointer;
            display: inline-flex;
            font: inherit;
            font-weight: 650;
            gap: 8px;
            justify-content: center;
            min-height: 40px;
            padding: 8px 13px;
            text-decoration: none;
        }

        .osds-pmis-actions a {
            background: var(--bg-panel);
            color: var(--text-strong);
        }

        .osds-pmis-actions a:hover {
            background: var(--bg-hover);
        }

        .osds-pmis-save,
        .osds-pmis-import button {
            background: var(--primary);
            border-color: var(--primary);
            color: #fff;
        }

        .osds-pmis-import button:disabled,
        .osds-pmis-save:disabled {
            cursor: wait;
            opacity: .65;
        }

        .osds-pmis-field-grid {
            display: grid;
            gap: 14px;
            grid-template-columns: repeat(auto-fit, minmax(min(100%, 220px), 1fr));
        }

        .osds-pmis-field {
            display: grid;
            gap: 6px;
            min-width: 0;
        }

        .osds-pmis-field label,
        .osds-pmis-month label {
            color: var(--text-faint);
            font-size: .82rem;
            font-weight: 650;
        }

        .osds-pmis-field input,
        .osds-pmis-field select,
        .osds-pmis-field textarea,
        .osds-pmis-import input[type="file"],
        .osds-pmis-search,
        .osds-pmis-entry-select {
            background: var(--bg-panel);
            border: 1px solid var(--border);
            border-radius: 8px;
            color: var(--text-strong);
            font: inherit;
            min-height: 40px;
            min-width: 0;
            padding: 8px 10px;
            width: 100%;
        }

        .osds-pmis-field textarea {
            min-height: 84px;
            resize: vertical;
        }

        .osds-pmis-entry-select {
            height: 44px;
        }

        .osds-pmis-entry-header,
        .osds-pmis-tools-header,
        .osds-pmis-section-heading {
            align-items: center;
            display: flex;
            flex-wrap: wrap;
            gap: 12px;
            justify-content: space-between;
        }

        .osds-pmis-entry-header h2,
        .osds-pmis-tools-header h2,
        .osds-pmis-section-heading h3 {
            margin: 0;
        }

        .osds-pmis-search-wrap {
            flex: 1 1 260px;
            max-width: 440px;
        }

        .osds-pmis-context {
            color: var(--text-faint);
            font-size: .9rem;
            margin: 6px 0 18px;
        }

        .osds-pmis-data-grid {
            display: grid;
            gap: 16px;
            grid-template-columns: repeat(auto-fit, minmax(min(100%, 300px), 1fr));
        }

        .osds-pmis-schedule {
            padding: 16px;
        }

        .osds-pmis-schedule h3 {
            font-size: 1rem;
            margin: 0 0 14px;
        }

        .osds-pmis-month-grid {
            display: grid;
            gap: 10px;
            grid-template-columns: repeat(auto-fit, minmax(100px, 1fr));
        }

        .osds-pmis-month {
            display: grid;
            gap: 5px;
            min-width: 0;
        }

        .osds-pmis-month input {
            background: var(--bg-panel);
            border: 1px solid var(--border);
            border-radius: 7px;
            color: var(--text-strong);
            font: inherit;
            min-height: 38px;
            min-width: 0;
            padding: 7px 8px;
            width: 100%;
        }

        .osds-pmis-entry-footer {
            align-items: center;
            border-top: 1px solid var(--border);
            display: flex;
            flex-wrap: wrap;
            gap: 12px;
            justify-content: space-between;
            margin-top: 18px;
            padding-top: 16px;
        }

        .osds-pmis-errors {
            color: var(--danger, #b42318);
            font-size: .85rem;
        }

        .osds-pmis-flash {
            background: var(--bg-active);
            border: 1px solid var(--primary);
            border-radius: 9px;
            color: var(--text-strong);
            padding: 12px 14px;
        }

        .osds-pmis-uploaded {
            color: var(--text-faint);
            font-size: .88rem;
        }

        .osds-pmis-open,
        .osds-pmis-edit {
            align-items: center;
            background: var(--primary);
            border: 1px solid var(--primary);
            border-radius: 8px;
            color: #fff;
            cursor: pointer;
            display: inline-flex;
            font: inherit;
            font-size: .9rem;
            font-weight: 650;
            gap: 7px;
            justify-content: center;
            min-height: 38px;
            padding: 7px 12px;
        }

        .osds-pmis-records-header {
            align-items: flex-start;
            display: flex;
            flex-wrap: wrap;
            gap: 14px;
            justify-content: space-between;
            margin-bottom: 16px;
        }

        .osds-pmis-records-header h2 {
            margin: 0 0 6px;
        }

        .osds-pmis-record-table {
            min-width: 560px;
        }

        .osds-pmis-record-table td {
            vertical-align: middle;
        }

        .osds-pmis-record-table .osds-pmis-record-name {
            min-width: 0;
            white-space: normal;
        }

        .osds-pmis-record-label {
            color: var(--text-faint);
            margin-left: 8px;
        }

        .osds-pmis-preview-grid {
            display: grid;
            gap: 12px;
            grid-template-columns: repeat(auto-fit, minmax(min(100%, 220px), 1fr));
        }

        .osds-pmis-preview-item {
            border: 1px solid var(--border);
            border-radius: 9px;
            min-width: 0;
            padding: 11px 12px;
        }

        .osds-pmis-preview-item dt {
            color: var(--text-faint);
            font-size: .82rem;
            margin-bottom: 5px;
        }

        .osds-pmis-preview-item dd {
            margin: 0;
            overflow-wrap: anywhere;
            white-space: pre-wrap;
        }

        .osds-pmis-preview-schedule {
            margin-top: 20px;
        }

        .osds-pmis-preview-schedule h3 {
            font-size: 1rem;
            margin: 0 0 10px;
        }

        .osds-pmis-modal {
            max-width: min(1120px, calc(100vw - 32px));
            width: 100%;
        }

        .osds-pmis-modal-content {
            max-height: calc(90vh - 74px);
            overflow-y: auto;
            padding: 18px 22px 22px;
        }

        .osds-pmis-modal .osds-pmis-entry-header {
            margin: 4px 0 12px;
        }

        .osds-pmis-modal .osds-pmis-entry-header h2 {
            font-size: 1rem;
            margin: 0;
        }

        .osds-pmis-modal-footer {
            align-items: center;
            background: var(--bg-panel);
            border-top: 1px solid var(--border);
            display: flex;
            flex-wrap: wrap;
            gap: 12px;
            justify-content: space-between;
            margin-top: 18px;
            padding-top: 16px;
        }

        @media (max-width: 640px) {
            .osds-pmis-modal-content {
                max-height: calc(90dvh - 70px);
                padding: 16px;
            }

            .osds-pmis-modal {
                max-width: calc(100vw - 20px);
            }
        }
    </style>

    <section class="osds-pmis-intro">
        <div class="osds-pmis-heading">
            <div>
                <h1>PMIS/WFP OSDS</h1>
                <p>Prepare the FY 2027 Expenditure Form online or work with the Excel file. This draft is shared with authorized users in {{ $divisionLabel }}.</p>
            </div>
            <div class="osds-pmis-actions">
                <a href="{{ route('osds.pmis.template') }}" title="Download the original blank Excel template">
                    <x-icon name="download" :size="16" />
                    <span>Download blank template</span>
                </a>
                <a href="{{ route('osds.pmis.draft.download') }}" title="Download the current online draft as an Excel workbook">
                    <x-icon name="file-spreadsheet" :size="16" />
                    <span>Download current draft</span>
                </a>
            </div>
        </div>
    </section>

    @if ($successMessage)
        <div class="osds-pmis-flash" role="status">{{ $successMessage }}</div>
    @endif

    <section class="osds-pmis-tools" aria-labelledby="osds-pmis-tools-heading">
        <div class="osds-pmis-tools-header">
            <div>
                <h2 id="osds-pmis-tools-heading">Use an existing workbook</h2>
                <p class="osds-pmis-help">Upload a completed copy to import its values into the shared online draft. Your uploaded original remains downloadable.</p>
            </div>
            @if ($document->uploaded_file_path && \Illuminate\Support\Facades\Storage::disk('local')->exists($document->uploaded_file_path))
                <a class="osds-pmis-uploaded" href="{{ route('osds.pmis.uploaded.download') }}">
                    Download uploaded original: {{ $document->uploaded_file_name }}
                </a>
            @endif
        </div>
        <form class="osds-pmis-import" wire:submit.prevent="importWorkbook">
            <div class="osds-pmis-field" style="flex: 1 1 320px">
                <label for="osdsPmisUpload">Completed 2027 PMIS/WFP OSDS workbook (.xlsx)</label>
                <input id="osdsPmisUpload" type="file" accept=".xlsx" wire:model="uploadedWorkbook">
                @error('uploadedWorkbook') <span class="osds-pmis-errors">{{ $message }}</span> @enderror
            </div>
            <button type="submit" wire:loading.attr="disabled" wire:target="importWorkbook,uploadedWorkbook">
                <x-icon name="upload" :size="16" />
                <span wire:loading.remove wire:target="importWorkbook">Upload and import</span>
                <span wire:loading wire:target="importWorkbook">Importing…</span>
            </button>
        </form>
        @if ($document->uploaded_at)
            <p class="osds-pmis-uploaded">Last workbook import: {{ $document->uploaded_at->format('M j, Y g:i A') }}</p>
        @endif
    </section>

    <section class="osds-pmis-records" aria-labelledby="osds-pmis-records-heading">
        <div class="osds-pmis-records-header">
            <div>
                <h2 id="osds-pmis-records-heading">2027 PMIS/WFP Records</h2>
                <p class="osds-pmis-help">Browse the template lines and saved values for {{ $divisionLabel }}. Choose a row to enter or update its details.</p>
            </div>
            <div class="osds-pmis-actions">
                <button class="osds-pmis-open" type="button" wire:click="openEditor({{ $selectedRow }})">
                    <x-icon name="pencil" :size="16" />
                    <span>Fill Up Form</span>
                </button>
            </div>
            <div class="osds-pmis-search-wrap">
                <input
                    class="osds-pmis-search"
                    type="search"
                    wire:model.live.debounce.250ms="rowSearch"
                    placeholder="Search output, activity, expense item"
                    aria-label="Search PMIS records"
                >
            </div>
        </div>
        <div class="table-wrap">
            <table class="data-table osds-pmis-record-table">
                <thead>
                    <tr>
                        <th scope="col">Record</th>
                        <th scope="col" class="users-actions-col">Action</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($records as $record)
                        <tr wire:key="pmis-record-{{ $record['row'] }}">
                            <td class="osds-pmis-record-name">
                                <span>Row {{ $record['row'] }}</span>
                                <span class="osds-pmis-record-label">{{ $record['label'] !== '' ? $record['label'] : $record['pap'] }}</span>
                            </td>
                            <td class="users-actions-col">
                                <button class="osds-pmis-edit" type="button" wire:click="openPreview({{ $record['row'] }})" title="Preview row {{ $record['row'] }}">
                                    <x-icon name="eye" :size="14" />
                                    <span>Preview</span>
                                </button>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td class="table-empty" colspan="2">No PMIS template lines match your search.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <p class="osds-pmis-help" style="margin-top: 12px">{{ count($records) }} template line(s) shown. Your downloadable draft includes all saved records.</p>
    </section>

    @if ($showPreviewModal && $previewEntry)
        <div
            class="modal-backdrop is-open"
            role="presentation"
            wire:key="pmis-preview-modal-{{ $previewEntry['row'] }}"
            @click.self="$wire.closePreview()"
            @keydown.escape.window="$wire.closePreview()"
        >
            <section class="modal osds-pmis-modal" role="dialog" aria-modal="true" aria-labelledby="osds-pmis-preview-heading">
                <div class="modal-head">
                    <h2 id="osds-pmis-preview-heading">Record Preview</h2>
                    <button class="modal-close" type="button" wire:click="closePreview" aria-label="Close" title="Close">×</button>
                </div>
                <div class="osds-pmis-modal-content">
                    <p class="osds-pmis-context">
                        Row {{ $previewEntry['row'] }} · {{ $previewEntry['pap'] }}
                        @if ($previewEntry['program'] !== '')
                            · {{ $previewEntry['program'] }}
                        @endif
                    </p>
                    <div class="osds-pmis-preview-grid" style="margin-top: 16px">
                        <div class="osds-pmis-preview-item">
                            <dl><dt>Office Code</dt><dd>{{ $previewOfficeCode !== '' ? $previewOfficeCode : '—' }}</dd></dl>
                        </div>
                        <div class="osds-pmis-preview-item">
                            <dl><dt>Office Name</dt><dd>{{ $previewOfficeName !== '' ? $previewOfficeName : '—' }}</dd></dl>
                        </div>
                        @foreach ($previewFields as $field)
                            <div class="osds-pmis-preview-item">
                                <dl><dt>{{ $field['label'] }}</dt><dd>{{ $field['value'] !== '' ? $field['value'] : '—' }}</dd></dl>
                            </div>
                        @endforeach
                    </div>

                    @foreach ($previewSchedules as $schedule)
                        <section class="osds-pmis-preview-schedule">
                            <h3>{{ $schedule['title'] }}</h3>
                            <div class="osds-pmis-preview-grid">
                                @foreach ($schedule['months'] as $month)
                                    <div class="osds-pmis-preview-item">
                                        <dl><dt>{{ $month['label'] }}</dt><dd>{{ $month['value'] !== '' ? $month['value'] : '—' }}</dd></dl>
                                    </div>
                                @endforeach
                            </div>
                        </section>
                    @endforeach
                </div>
            </section>
        </div>
    @endif

    @if ($showEditorModal)
        <div
            class="modal-backdrop is-open"
            role="presentation"
            wire:key="pmis-editor-modal-{{ $selectedEntry['row'] }}"
            @click.self="$wire.closeEditor()"
            @keydown.escape.window="$wire.closeEditor()"
        >
            <section class="modal osds-pmis-modal" role="dialog" aria-modal="true" aria-labelledby="osds-pmis-entry-heading">
                <div class="modal-head">
                    <h2 id="osds-pmis-entry-heading">Fill the form online</h2>
                    <button class="modal-close" type="button" wire:click="closeEditor" aria-label="Close" title="Close">×</button>
                </div>
                <div class="osds-pmis-modal-content">
                    <p class="osds-pmis-context">
                        {{ $selectedEntry['pap'] }}
                        @if ($selectedEntry['program'] !== '')
                            · {{ $selectedEntry['program'] }}
                        @endif
                        · Template row {{ $selectedEntry['row'] }}
                    </p>
                    <p class="osds-pmis-help" style="margin-bottom: 16px">Changes are saved to the shared {{ $divisionLabel }} draft when you select Save draft.</p>

                    <form wire:submit.prevent="saveDraft">
                        <div class="osds-pmis-field-grid" style="margin-bottom: 18px">
                            <div class="osds-pmis-field">
                                <label for="pmis-office-code">Office Code</label>
                                <input id="pmis-office-code" type="text" wire:model="officeCode">
                                @error('officeCode') <span class="osds-pmis-errors">{{ $message }}</span> @enderror
                            </div>
                            <div class="osds-pmis-field">
                                <label for="pmis-office-name">Office Name</label>
                                <input id="pmis-office-name" type="text" wire:model="officeName">
                                @error('officeName') <span class="osds-pmis-errors">{{ $message }}</span> @enderror
                            </div>
                        </div>
                        <div class="osds-pmis-data-grid">
                            @foreach ($descriptiveFields as $column => $field)
                                <div class="osds-pmis-field">
                                    <label for="pmis-{{ $column }}">{{ $field['label'] }}</label>
                                    @if ($field['type'] === 'yes_no')
                                        <select id="pmis-{{ $column }}" wire:model="form.{{ $column }}">
                                            <option value="">Not set</option>
                                            <option value="Y">Yes</option>
                                            <option value="N">No</option>
                                        </select>
                                    @elseif (in_array($column, ['D', 'F', 'G', 'H', 'BV'], true))
                                        <textarea id="pmis-{{ $column }}" wire:model="form.{{ $column }}"></textarea>
                                    @else
                                        <input
                                            id="pmis-{{ $column }}"
                                            type="{{ in_array($field['type'], ['integer', 'number'], true) ? 'number' : 'text' }}"
                                            @if ($field['type'] === 'integer') step="1" min="0"
                                            @elseif ($field['type'] === 'number') step="0.01" min="0" @endif
                                            wire:model="form.{{ $column }}"
                                        >
                                    @endif
                                    @error('form.'.$column) <span class="osds-pmis-errors">{{ $message }}</span> @enderror
                                </div>
                            @endforeach
                        </div>

                        <div class="osds-pmis-data-grid" style="margin-top: 18px">
                            @foreach ($monthGroups as $group)
                                <section class="osds-pmis-schedule">
                                    <h3>{{ $group['title'] }}</h3>
                                    <div class="osds-pmis-month-grid">
                                        @foreach ($group['months'] as $column => $month)
                                            <div class="osds-pmis-month">
                                                <label for="pmis-{{ $column }}">{{ $month }}</label>
                                                <input id="pmis-{{ $column }}" type="number" step="0.01" min="0" wire:model="form.{{ $column }}">
                                                @error('form.'.$column) <span class="osds-pmis-errors">{{ $message }}</span> @enderror
                                            </div>
                                        @endforeach
                                    </div>
                                </section>
                            @endforeach
                        </div>

                        <div class="osds-pmis-modal-footer">
                            <span class="osds-pmis-help">
                                Last saved {{ $document->updated_at?->diffForHumans() ?? 'not yet' }}
                                @if ($document->updater)
                                    by {{ $document->updater->name ?: $document->updater->username }}
                                @endif
                            </span>
                            <div class="osds-pmis-actions">
                                <button class="btn-ghost" type="button" wire:click="closeEditor">Cancel</button>
                                <button class="osds-pmis-save" type="submit" wire:loading.attr="disabled" wire:target="saveDraft">
                                    <x-icon name="check" :size="16" />
                                    <span wire:loading.remove wire:target="saveDraft">Save draft</span>
                                    <span wire:loading wire:target="saveDraft">Saving…</span>
                                </button>
                            </div>
                        </div>
                    </form>
                </div>
            </section>
        </div>
    @endif
</div>
