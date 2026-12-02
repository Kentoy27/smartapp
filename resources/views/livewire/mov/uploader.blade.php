<div class="mov-page" wire:poll.visible.60s>
    @if ($successMessage)
        <div
            wire:key="mov-alert-{{ md5($successMessage) }}"
            x-data
            x-init="
                if (window.smartAlert) {
                    smartAlert.success({{ \Illuminate\Support\Js::from($successMessage) }});
                }
                $wire.clearSuccess();
            "
            class="success-alert-sentinel"
            aria-hidden="true"
        ></div>
    @endif

    @php($progress = $this->progress())
    <section class="mov-progress-panel" aria-labelledby="mov-progress-title">
        <div class="mov-progress-panel__head">
            <div>
                <h2 id="mov-progress-title">MOV Submission Progress</h2>
                <p>{{ $progress['done'] }} of {{ $progress['required'] }} required MOVs completed</p>
            </div>
            <div style="display:flex; align-items:center; gap:12px">
                <strong>{{ $progress['percent'] }}%</strong>
                <button type="button" class="btn-ghost btn-ghost--small" wire:click="openArchivedFiles">
                    <x-icon name="archive" :size="14" />
                    <span>Archived files ({{ $this->archivedFileCount() }})</span>
                </button>
            </div>
        </div>
        <div
            class="mov-progress-panel__track"
            role="progressbar"
            aria-label="Required MOV submission progress"
            aria-valuemin="0"
            aria-valuemax="100"
            aria-valuenow="{{ $progress['percent'] }}"
        >
            <span style="width: {{ $progress['percent'] }}%"></span>
        </div>
        @if ($progress['returned'] > 0)
            <p class="mov-progress-panel__note">
                {{ $progress['returned'] }} {{ \Illuminate\Support\Str::plural('file', $progress['returned']) }} returned for revision.
            </p>
        @endif
    </section>

    @if ($focused !== null && ($mov = $this->focusedMov()))
        <article class="mov-evidence" id="mov-{{ $focused }}" data-mov-focus wire:key="mov-evidence-{{ $focused }}">
            <header class="mov-evidence__header">
                <div>
                    <div class="mov-evidence__eyebrow">{{ $mov['trail'] }}</div>
                    <div class="mov-evidence__title-row">
                        <h1>{{ $mov['label'] }}</h1>
                        @if ($mov['required'])
                            <span class="mov-required">Required</span>
                        @else
                            <span class="mov-optional">Optional</span>
                        @endif
                    </div>
                    <h2 class="mov-evidence__title">{{ $mov['title'] }}</h2>
                    @if ($mov['description'] !== '')
                        <p class="mov-evidence__description">{{ $mov['description'] }}</p>
                    @endif
                </div>
                <div class="mov-evidence__status">
                    <span class="mov-evidence__status-label">Submission status</span>
                    <span class="badge {{ $mov['submission_status_class'] }}">{{ $mov['submission_status'] }}</span>
                </div>
            </header>

            <section class="mov-evidence__records" aria-label="Uploaded evidence">
                @if ($mov['count'] > 0)
                    <div class="mov-evidence__records-head">
                        <div>
                            <h2>Evidence files</h2>
                            <p>{{ $mov['summary'] }}</p>
                        </div>
                        <span>{{ $mov['count'] }} {{ \Illuminate\Support\Str::plural('file', $mov['count']) }}</span>
                    </div>

                    <div class="mov-table-scroll" role="region" aria-label="Evidence files for {{ $mov['trail'] }}" tabindex="0">
                        <table class="mov-evidence-table">
                            <thead>
                                <tr>
                                    <th scope="col">File</th>
                                    <th scope="col">File Name</th>
                                    <th scope="col">Date Uploaded</th>
                                    <th scope="col">Status</th>
                                    <th scope="col">Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($mov['pictures'] as $picture)
                                    <tr
                                        class="{{ $picture['status'] === \App\Models\UserMov::STATUS_RETURNED ? 'is-returned' : '' }}"
                                        wire:key="mov-picture-{{ $picture['id'] }}"
                                    >
                                        <td data-label="Picture">
                                            @if ($picture['has_file'] && $picture['is_image'])
                                                <a href="{{ route('mov.view', $picture['id']) }}" target="_blank" rel="noopener" class="mov-evidence-thumb-link" aria-label="View {{ $picture['name'] }}">
                                                    <img
                                                        class="mov-evidence-thumb"
                                                        src="{{ route('mov.view', $picture['id']) }}"
                                                        alt="Preview of {{ $picture['name'] }}"
                                                        loading="lazy"
                                                    >
                                                </a>
                                            @else
                                                <span class="mov-evidence-placeholder">
                                                    <x-icon name="file-text" :size="18" />
                                                    <span>{{ $picture['has_file'] ? ($picture['extension'] ?: 'FILE') : 'Missing file' }}</span>
                                                </span>
                                            @endif
                                        </td>
                                        <td data-label="File Name">
                                            <span class="mov-evidence-filename" title="{{ $picture['name'] }}">{{ $picture['name'] }}</span>
                                            @if ($picture['remarks'] !== null && trim($picture['remarks']) !== '')
                                                <span class="mov-evidence-remarks"><strong>Remarks:</strong> {{ $picture['remarks'] }}</span>
                                            @endif
                                            @if (! $picture['has_file'])
                                                <span class="mov-evidence-missing">The stored file is missing. Replace it to restore the evidence.</span>
                                            @endif
                                        </td>
                                        <td data-label="Date Uploaded">
                                            <span class="mov-evidence-date">{{ $picture['uploaded_at'] ?? '—' }}</span>
                                            <span class="mov-evidence-size">{{ $picture['size'] }}</span>
                                        </td>
                                        <td data-label="Status">
                                            <span class="badge {{ $picture['status_class'] }}">{{ $picture['status_label'] }}</span>
                                            @if ($picture['reviewer'] !== null && $picture['status'] !== \App\Models\UserMov::STATUS_UPLOADED)
                                                <span class="mov-evidence-reviewer">Reviewed by {{ $picture['reviewer'] }}</span>
                                            @endif
                                        </td>
                                        <td data-label="Actions">
                                            @if ($removingId === $picture['id'])
                                                <div class="mov-evidence-actions mov-evidence-actions--confirm">
                                                    <span>Delete this file?</span>
                                                    <button type="button" class="btn-danger btn-danger--small" wire:click="confirmRemove({{ $picture['id'] }})">Delete</button>
                                                    <button type="button" class="btn-ghost btn-ghost--small" wire:click="cancelRemove">Cancel</button>
                                                </div>
                                            @else
                                                <div class="mov-evidence-actions">
                                                    @if ($picture['has_file'])
                                                        @if ($picture['is_image'] || $picture['extension'] === 'PDF')
                                                            <a class="btn-ghost btn-ghost--small" href="{{ route('mov.view', $picture['id']) }}" target="_blank" rel="noopener">
                                                                <x-icon name="eye" :size="14" /><span>View</span>
                                                            </a>
                                                        @endif
                                                        <a class="btn-ghost btn-ghost--small" href="{{ route('mov.download', $picture['id']) }}">
                                                            <x-icon name="download" :size="14" /><span>Download</span>
                                                        </a>
                                                    @endif
                                                    <button type="button" class="btn-ghost btn-ghost--small" wire:click="beginReplace({{ $picture['id'] }})">
                                                        <x-icon name="upload" :size="14" /><span>Replace</span>
                                                    </button>
                                                    <button
                                                        type="button"
                                                        class="btn-ghost btn-ghost--small"
                                                        wire:click="archiveFile({{ $picture['id'] }})"
                                                        title="Archive {{ $picture['name'] }}"
                                                    >
                                                        <x-icon name="archive" :size="14" /><span>Archive</span>
                                                    </button>
                                                    <button
                                                        type="button"
                                                        class="btn-ghost btn-ghost--small mov-evidence-delete"
                                                        wire:click="$set('removingId', {{ $picture['id'] }})"
                                                        title="Delete {{ $picture['name'] }}"
                                                    >
                                                        <x-icon name="trash" :size="14" /><span>Delete</span>
                                                    </button>
                                                </div>
                                            @endif
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @else
                    <div class="mov-evidence-empty">
                        <span class="mov-evidence-empty__icon" aria-hidden="true"><x-icon name="image" :size="22" /></span>
                        <div>
                            <h2>No MOV evidence uploaded yet</h2>
                            <p>Upload one or more pictures or documents. You can add more files at any time.</p>
                        </div>
                    </div>
                @endif
            </section>

            <section
                class="mov-upload-panel"
                aria-labelledby="mov-upload-title"
            >
                <div class="mov-upload-panel__head">
                    <div>
                        <span class="mov-upload-panel__eyebrow">{{ $replacingId !== null ? 'Replace selected evidence' : 'Add evidence' }}</span>
                        <h2 id="mov-upload-title">{{ $replacingId !== null ? 'Replace MOV Evidence' : 'Upload MOV Evidence' }}</h2>
                    </div>
                    <span class="mov-upload-panel__trail">{{ $mov['trail'] }}</span>
                </div>

                <label
                    class="mov-dropzone{{ $documents !== [] || $cameraPhoto ? ' has-file' : '' }}"
                    for="mov-evidence-file"
                    wire:key="mov-dropzone-{{ $focused }}-{{ $replacingId ?? 'new' }}"
                >
                    <input
                        id="mov-evidence-file"
                        type="file"
                        wire:model="documents"
                        accept="{{ implode(',', array_map(fn ($extension) => '.'.$extension, config('mov.allowed_extensions', []))) }}"
                        @unless ($replacingId !== null) multiple @endunless
                        aria-label="Choose MOV evidence files"
                    >
                    @if ($documents !== [] || $cameraPhoto)
                        <span class="mov-dropzone__icon" aria-hidden="true"><x-icon name="file-text" :size="24" /></span>
                        <strong>{{ count($documents) + ($cameraPhoto ? 1 : 0) }} {{ \Illuminate\Support\Str::plural('file', count($documents) + ($cameraPhoto ? 1 : 0)) }} selected</strong>
                        <span><span class="mov-dropzone__action">Choose more files</span></span>
                    @else
                        <span class="mov-dropzone__icon" aria-hidden="true"><x-icon name="upload" :size="24" /></span>
                        <strong>Drag &amp; drop your files here</strong>
                        <span>or <span class="mov-dropzone__action">Choose Files</span></span>
                    @endif
                    <span class="mov-dropzone__formats">
                        Supported formats: {{ $this->acceptedExtensions() }}
                        <span>Maximum size per file: {{ number_format($this->uploadLimitMegabytes(), 0) }} MB</span>
                    </span>
                </label>

                <label class="mov-camera-button btn-ghost btn-ghost--small" for="mov-camera-file">
                    <input
                        id="mov-camera-file"
                        class="mov-camera-input"
                        type="file"
                        wire:model="cameraPhoto"
                        accept="image/*"
                        capture="environment"
                        aria-label="Take a MOV evidence photo"
                    >
                    <x-icon name="image" :size="16" />
                    <span>Take Photo</span>
                </label>

                @if ($documents !== [] || $cameraPhoto)
                    <ul class="mov-selected-files" aria-label="Selected files">
                        @foreach ($documents as $selectedFile)
                            @php($extension = strtoupper(pathinfo($selectedFile->getClientOriginalName(), PATHINFO_EXTENSION)))
                            <li wire:key="mov-selected-file-{{ $loop->index }}">
                                <span class="mov-selected-files__type">{{ $extension ?: 'FILE' }}</span>
                                <span class="mov-selected-files__name">{{ $selectedFile->getClientOriginalName() }}</span>
                                <span class="mov-selected-files__size">{{ number_format($selectedFile->getSize() / 1048576, 2) }} MB</span>
                            </li>
                        @endforeach
                        @if ($cameraPhoto)
                            @php($cameraExtension = strtoupper(pathinfo($cameraPhoto->getClientOriginalName(), PATHINFO_EXTENSION)))
                            <li wire:key="mov-selected-camera-file">
                                <span class="mov-selected-files__type">{{ $cameraExtension ?: 'IMAGE' }}</span>
                                <span class="mov-selected-files__name">{{ $cameraPhoto->getClientOriginalName() }}</span>
                                <span class="mov-selected-files__size">{{ number_format($cameraPhoto->getSize() / 1048576, 2) }} MB</span>
                            </li>
                        @endif
                    </ul>
                @endif

                <div class="mov-upload-progress" wire:loading wire:target="documents" role="status" aria-live="polite">
                    <div class="mov-upload-progress__label">
                        <span>Uploading selected files…</span>
                    </div>
                    <div class="mov-upload-progress__track" aria-hidden="true">
                        <span></span>
                    </div>
                </div>
                <div class="mov-upload-progress" wire:loading wire:target="cameraPhoto" role="status" aria-live="polite">
                    <div class="mov-upload-progress__label">
                        <span>Uploading captured photo…</span>
                    </div>
                    <div class="mov-upload-progress__track" aria-hidden="true">
                        <span></span>
                    </div>
                </div>
                <div class="mov-upload-progress" wire:loading wire:target="saveDocuments({{ $mov['id'] }})" role="status" aria-live="polite">
                    <div class="mov-upload-progress__label">
                        <span>Checking and saving files…</span>
                    </div>
                </div>

                @if ($uploadFailedFor === $mov['id'] && ($errors->has('documents') || $errors->has('documents.*') || $errors->has('document') || $errors->has('cameraPhoto')))
                    <div class="error-text" role="alert">{{ $errors->first('documents') ?: $errors->first('documents.*') ?: $errors->first('document') ?: $errors->first('cameraPhoto') }}</div>
                @endif

                <div class="mov-upload-panel__actions">
                    <button type="button" class="btn-ghost btn-ghost--small" wire:click="cancelUpload">
                        Cancel
                    </button>
                    <button
                        type="button"
                        class="btn-primary btn-primary--small"
                        wire:click="saveDocuments({{ $mov['id'] }})"
                        wire:loading.attr="disabled"
                        wire:target="saveDocuments({{ $mov['id'] }})"
                        @disabled($documents === [] && ! $cameraPhoto && ! $document)
                    >
                        <span wire:loading.remove wire:target="saveDocuments({{ $mov['id'] }})">{{ $replacingId !== null ? 'Replace File' : 'Upload '.((count($documents) + ($cameraPhoto ? 1 : 0)) > 0 ? (count($documents) + ($cameraPhoto ? 1 : 0)).' Files' : 'Files') }}</span>
                        <span wire:loading wire:target="saveDocuments({{ $mov['id'] }})">
                            <span class="mov-upload-spinner" aria-hidden="true"></span>
                            Checking and saving files…
                        </span>
                    </button>
                </div>
            </section>
        </article>

        <div class="mov-focus-script" aria-hidden="true" wire:key="mov-focus-script" x-data x-init="
            setTimeout(function () {
                var card = document.getElementById('mov-{{ $focused }}');
                if (! card) return;
                card.scrollIntoView({ behavior: 'smooth', block: 'start' });
                card.classList.add('is-mov-focused');
                setTimeout(function () { card.classList.remove('is-mov-focused'); }, 5000);
            }, 150);
        "></div>
    @else
        <section class="mov-empty-selection">
            <h1>Select a MOV from the sidebar</h1>
            <p>Choose a Part, category, and MOV to view its evidence and submission status.</p>
        </section>
    @endif

    @if ($showArchivedFiles)
        <div
            class="modal-backdrop is-open"
            wire:key="mov-archived-files-modal"
            wire:click.self="closeArchivedFiles"
            role="presentation"
        >
            <section class="modal" role="dialog" aria-modal="true" aria-labelledby="mov-archived-files-title">
                <div class="modal-head">
                    <div>
                        <h2 id="mov-archived-files-title">Archived MOV files</h2>
                        <p class="role-modal-description">Archived files are grouped by upload year. Restoring a file returns it to its MOV checklist.</p>
                    </div>
                    <button type="button" class="modal-close" wire:click="closeArchivedFiles" aria-label="Close archived files">×</button>
                </div>
                <div class="modal-form">
                    @forelse ($this->archivedFiles->groupBy(fn ($file) => $file->uploaded_at?->format('Y') ?? $file->created_at->format('Y')) as $uploadYear => $files)
                        <section class="mov-archive-year" aria-labelledby="mov-archive-year-{{ $uploadYear }}">
                            <h3 id="mov-archive-year-{{ $uploadYear }}">Uploaded {{ $uploadYear }}</h3>
                            <div class="table-wrap">
                                <table class="data-table">
                                    <thead>
                                        <tr>
                                            <th scope="col">File</th>
                                            <th scope="col">MOV</th>
                                            <th scope="col">Archived</th>
                                            <th scope="col">Actions</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        @foreach ($files as $file)
                                            <tr wire:key="archived-mov-{{ $file->id }}">
                                                <td>{{ $file->original_name }}</td>
                                                <td>{{ $file->requirement?->trail() ?? 'MOV requirement unavailable' }}</td>
                                                <td>{{ $file->archived_at?->format('M j, Y') ?? '—' }}</td>
                                                <td>
                                                    <div class="mov-evidence-actions">
                                                        @if ($file->fileExists())
                                                            @if (in_array(strtolower(pathinfo($file->original_name, PATHINFO_EXTENSION)), ['jpg', 'jpeg', 'png', 'webp', 'pdf'], true))
                                                                <a class="btn-ghost btn-ghost--small" href="{{ route('mov.view', $file->id) }}" target="_blank" rel="noopener">
                                                                    <x-icon name="eye" :size="14" /><span>View</span>
                                                                </a>
                                                            @endif
                                                            <a class="btn-ghost btn-ghost--small" href="{{ route('mov.download', $file->id) }}">
                                                                <x-icon name="download" :size="14" /><span>Download</span>
                                                            </a>
                                                        @endif
                                                        <button type="button" class="btn-ghost btn-ghost--small" wire:click="restoreArchivedFile({{ $file->id }})">
                                                            <x-icon name="upload" :size="14" /><span>Restore</span>
                                                        </button>
                                                    </div>
                                                </td>
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            </div>
                        </section>
                    @empty
                        <p class="card-text">No archived MOV files yet. Use Archive beside a file to move it here without deleting it.</p>
                    @endforelse
                </div>
            </section>
        </div>
    @endif
</div>
