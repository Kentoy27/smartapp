<div class="osds-rmea">
    <style>
        .osds-rmea {
            display: grid;
            gap: 18px;
        }

        .osds-rmea-card {
            background: var(--bg-panel);
            border: 1px solid var(--border);
            border-radius: 14px;
            box-shadow: var(--shadow-sm, 0 2px 8px rgba(20, 38, 63, .06));
            padding: 20px;
        }

        .osds-rmea-toolbar,
        .osds-rmea-heading,
        .osds-rmea-actions,
        .osds-rmea-upload {
            align-items: center;
            display: flex;
            flex-wrap: wrap;
            gap: 12px;
            justify-content: space-between;
        }

        .osds-rmea-heading {
            align-items: flex-start;
        }

        .osds-rmea h2,
        .osds-rmea h3,
        .osds-rmea p {
            margin-top: 0;
        }

        .osds-rmea h2 {
            margin-bottom: 6px;
        }

        .osds-rmea h3 {
            margin-bottom: 8px;
        }

        .osds-rmea-help,
        .osds-rmea-summary {
            color: var(--text-faint);
        }

        .osds-rmea-actions {
            justify-content: flex-start;
        }

        .osds-rmea-actions a,
        .osds-rmea button {
            align-items: center;
            background: var(--bg-panel);
            border: 1px solid var(--border);
            border-radius: 9px;
            color: var(--text-strong);
            cursor: pointer;
            display: inline-flex;
            font: inherit;
            font-weight: 650;
            justify-content: center;
            min-height: 40px;
            padding: 8px 13px;
            text-decoration: none;
        }

        .osds-rmea button.primary {
            background: var(--primary);
            border-color: var(--primary);
            color: #fff;
        }

        .osds-rmea button:disabled {
            cursor: wait;
            opacity: .65;
        }

        .osds-rmea-field-grid {
            display: grid;
            gap: 14px;
            grid-template-columns: repeat(auto-fit, minmax(min(100%, 220px), 1fr));
        }

        .osds-rmea-field {
            display: grid;
            gap: 6px;
            min-width: 0;
        }

        .osds-rmea-field label {
            color: var(--text-faint);
            font-size: .84rem;
            font-weight: 650;
        }

        .osds-rmea-field input,
        .osds-rmea-field select,
        .osds-rmea-field textarea,
        .osds-rmea-upload input[type="file"] {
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

        .osds-rmea-field textarea {
            min-height: 100px;
            resize: vertical;
        }

        .osds-rmea-table-wrap {
            overflow-x: auto;
        }

        .osds-rmea table {
            border-collapse: collapse;
            min-width: 620px;
            width: 100%;
        }

        .osds-rmea th,
        .osds-rmea td {
            border-bottom: 1px solid var(--border);
            padding: 11px 10px;
            text-align: left;
            vertical-align: top;
        }

        .osds-rmea th {
            color: var(--text-faint);
            font-size: .82rem;
        }

        .osds-rmea-modal {
            align-items: center;
            background: rgba(15, 23, 42, .55);
            display: flex;
            inset: 0;
            justify-content: center;
            padding: 20px;
            position: fixed;
            z-index: 1200;
        }

        .osds-rmea-modal-panel {
            background: var(--bg-panel);
            border: 1px solid var(--border);
            border-radius: 14px;
            max-height: min(90vh, 900px);
            max-width: 850px;
            overflow-y: auto;
            padding: 22px;
            width: 100%;
        }

        .osds-rmea-modal-footer {
            border-top: 1px solid var(--border);
            display: flex;
            flex-wrap: wrap;
            gap: 10px;
            justify-content: flex-end;
            margin-top: 18px;
            padding-top: 16px;
        }

        .osds-rmea-error {
            color: #b42318;
            font-size: .86rem;
        }

        @media (max-width: 640px) {
            .osds-rmea-card {
                padding: 15px;
            }
        }
    </style>

    @if (session()->has('rmea-status'))
        <div class="osds-rmea-card" role="status">{{ session('rmea-status') }}</div>
    @endif

    <section class="osds-rmea-card">
        <div class="osds-rmea-heading">
            <div>
                <h2>FY {{ \App\Support\OsdsRmeaReport::FISCAL_YEAR }} report</h2>
                <p class="osds-rmea-help">Drafts are shared with authorized staff in your selected division and are kept separately for each quarter.</p>
            </div>
            <div class="osds-rmea-field">
                <label for="rmea-quarter">Reporting quarter</label>
                <select id="rmea-quarter" wire:model.live="quarter">
                    @foreach ([1, 2, 3, 4] as $quarterOption)
                        <option value="{{ $quarterOption }}">Quarter {{ $quarterOption }}</option>
                    @endforeach
                </select>
                @error('quarter') <span class="osds-rmea-error">{{ $message }}</span> @enderror
            </div>
        </div>

        <div class="osds-rmea-actions" style="margin-top: 16px">
            <a href="{{ route('osds.rmea.template') }}">Download blank template</a>
            <a href="{{ route('osds.rmea.draft.download', ['quarter' => $quarter]) }}">Download current draft</a>
            @if ($this->hasUploadedOriginal())
                <a href="{{ route('osds.rmea.uploaded.download', ['quarter' => $quarter]) }}">Download uploaded original</a>
            @endif
            <button type="button" class="primary" wire:click="openFillUpForm">Fill Up Form</button>
        </div>
    </section>

    <section class="osds-rmea-card">
        <h2>Report details</h2>
        <p class="osds-rmea-help">These details appear in the official Word report.</p>
        <div class="osds-rmea-field-grid">
            <div class="osds-rmea-field">
                <label for="rmea-office">School Division Office</label>
                <input id="rmea-office" type="text" wire:model="reportDetails.office">
                @error('reportDetails.office') <span class="osds-rmea-error">{{ $message }}</span> @enderror
            </div>
            <div class="osds-rmea-field">
                <label for="rmea-ppa">PPA Reference</label>
                <input id="rmea-ppa" type="text" wire:model="reportDetails.ppa_reference">
                @error('reportDetails.ppa_reference') <span class="osds-rmea-error">{{ $message }}</span> @enderror
            </div>
            <div class="osds-rmea-field">
                <label for="rmea-lead">Lead / Process Owner</label>
                <input id="rmea-lead" type="text" wire:model="reportDetails.lead_owner">
                @error('reportDetails.lead_owner') <span class="osds-rmea-error">{{ $message }}</span> @enderror
            </div>
            <div class="osds-rmea-field">
                <label for="rmea-date">Date Submitted</label>
                <input id="rmea-date" type="text" wire:model="reportDetails.date_submitted" placeholder="e.g. 15 April 2027">
                @error('reportDetails.date_submitted') <span class="osds-rmea-error">{{ $message }}</span> @enderror
            </div>
        </div>
        <div class="osds-rmea-actions" style="margin-top: 14px">
            <button type="button" class="primary" wire:click="saveMetadata">Save report details</button>
        </div>
    </section>

    <section class="osds-rmea-card">
        <h2>Download or import a Word report</h2>
        <p class="osds-rmea-help">You can fill the report here, download the completed DOCX, or upload a completed 2027 RMEA DOCX to import its editable fields into this quarter's shared draft.</p>
        <form class="osds-rmea-upload" wire:submit="uploadCompletedReport">
            <div class="osds-rmea-field" style="flex: 1 1 300px">
                <label for="rmea-upload">Completed RMEA DOCX (maximum 10 MB)</label>
                <input id="rmea-upload" type="file" accept=".docx" wire:model="completedReport">
                @error('completedReport') <span class="osds-rmea-error">{{ $message }}</span> @enderror
            </div>
            <button type="submit" class="primary" wire:loading.attr="disabled" wire:target="uploadCompletedReport">Upload and import</button>
        </form>
    </section>

    @foreach ($sections as $sectionId => $section)
        <section class="osds-rmea-card">
            <h2>{{ $section['title'] }}</h2>
            <p class="osds-rmea-help">{{ $section['description'] }}</p>
            <div class="osds-rmea-table-wrap">
                <table>
                    <thead>
                        <tr>
                            <th>Record</th>
                            <th>Current entry</th>
                            <th>Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($section['records'] as $record)
                            <tr>
                                <td>{{ $record['label'] }}</td>
                                <td class="osds-rmea-summary">{{ $record['summary'] ?: 'Not entered' }}</td>
                                <td><button type="button" wire:click="openRecord('{{ $sectionId }}', {{ $record['row'] }})">Preview</button></td>
                            </tr>
                        @empty
                            <tr><td colspan="3">No editable rows are available in this section.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </section>
    @endforeach

    @if ($showRecordModal)
        <div class="osds-rmea-modal" role="presentation" wire:click.self="$set('showRecordModal', false)">
            <section class="osds-rmea-modal-panel" role="dialog" aria-modal="true" aria-labelledby="rmea-record-title">
                @if ($isSelectingRecord)
                    <h2 id="rmea-record-title">Fill Up Form</h2>
                    <p class="osds-rmea-help">Choose the report section and template row to complete.</p>
                    <div class="osds-rmea-field-grid">
                        <div class="osds-rmea-field">
                            <label for="rmea-section">Report section</label>
                            <select id="rmea-section" wire:model.live="selectedSection">
                                @foreach ($sections as $sectionId => $section)
                                    <option value="{{ $sectionId }}">{{ $section['title'] }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="osds-rmea-field">
                            <label for="rmea-row">Template row</label>
                            <select id="rmea-row" wire:model="selectedRow">
                                @foreach (($sections[$selectedSection]['records'] ?? []) as $record)
                                    <option value="{{ $record['row'] }}">{{ $record['label'] }}</option>
                                @endforeach
                            </select>
                        </div>
                    </div>
                @else
                    <h2 id="rmea-record-title">{{ $selectedRecordLabel }}</h2>
                    @foreach ($rowForm as $column => $value)
                        @php
                            $field = $sections[$selectedSection]['records'][$selectedRow]['fields'][$column] ?? null;
                        @endphp
                        @if ($field)
                            <div class="osds-rmea-field" style="margin-top: 14px">
                                <label for="rmea-field-{{ $column }}">{{ $field['label'] }}</label>
                                @if ($editingRecord)
                                    <textarea id="rmea-field-{{ $column }}" wire:model="rowForm.{{ $column }}"></textarea>
                                    @error('rowForm.'.$column) <span class="osds-rmea-error">{{ $message }}</span> @enderror
                                @else
                                    <div>{{ $value !== '' ? $value : 'Not entered' }}</div>
                                @endif
                            </div>
                        @endif
                    @endforeach
                @endif
                <div class="osds-rmea-modal-footer">
                    <button type="button" wire:click="$set('showRecordModal', false)">Close</button>
                    @if ($isSelectingRecord)
                        <button type="button" class="primary" wire:click="loadSelectedFillUpRecord">Fill selected row</button>
                    @elseif ($editingRecord)
                        <button type="button" class="primary" wire:click="saveRecord">Save entry</button>
                    @else
                        <button type="button" class="primary" wire:click="startEditing">Edit entry</button>
                    @endif
                </div>
            </section>
        </div>
    @endif
</div>
