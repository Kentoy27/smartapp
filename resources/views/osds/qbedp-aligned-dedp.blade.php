@extends('layouts.dashboard')

@section('title', $title.' — SmartApp')

@section('content')
    <div class="page-header">
        <h1>{{ $title }}</h1>
    </div>

    <section class="card qbedp-page"
        x-data="{ tableOpen: false, previewOpen: false }"
        @keydown.escape.window="previewOpen = false">
        <div class="card-body">
            <p>{{ $description }}</p>
            <p>QBEDP and DEDP are presented together in this 2026–2035 plan.</p>

            <button
                type="button"
                class="qbedp-button qbedp-button-primary"
                @click="tableOpen = !tableOpen"
                :aria-expanded="tableOpen.toString()"
                aria-controls="qbedp-documents">
                <span x-text="tableOpen ? 'Hide available documents' : 'View available documents'"></span>
            </button>

            <div id="qbedp-documents" class="qbedp-table-wrap" x-show="tableOpen" x-cloak>
                <table class="qbedp-table">
                    <thead>
                        <tr>
                            <th scope="col">Document</th>
                            <th scope="col">Coverage</th>
                            <th scope="col">Format</th>
                            <th scope="col">Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr>
                            <td>QBEDP-Aligned-DEDP-2026-2035</td>
                            <td>2026–2035</td>
                            <td>PDF</td>
                            <td>
                                <button
                                    type="button"
                                    class="qbedp-button"
                                    @click="previewOpen = true">
                                    Preview
                                </button>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <template x-if="previewOpen">
                <div
                    class="qbedp-modal"
                    x-transition.opacity
                    @click.self="previewOpen = false"
                    role="presentation">
                    <section
                        class="qbedp-modal-panel"
                        role="dialog"
                        aria-modal="true"
                        aria-labelledby="qbedp-preview-title"
                        @click.stop>
                        <header class="qbedp-modal-header">
                            <h2 id="qbedp-preview-title">QBEDP-Aligned DEDP 2026–2035 Preview</h2>
                            <button
                                type="button"
                                class="qbedp-button"
                                aria-label="Close preview"
                                @click="previewOpen = false">
                                Close
                            </button>
                        </header>
                        <div
                            class="qbedp-pdf-preview"
                            x-data="sipPdfPreview()"
                            x-init="load($el)"
                            data-pdf-url="{{ route('osds.resources.qbedp-aligned-dedp.preview') }}"
                            data-pdfjs-url="{{ public_asset('vendor/pdfjs/pdf.min.js') }}"
                            data-pdf-worker-url="{{ public_asset('vendor/pdfjs/pdf.worker.min.js') }}"
                            data-cmap-url="{{ public_asset('vendor/pdfjs/cmaps').'/' }}"
                            data-standard-font-url="{{ public_asset('vendor/pdfjs/standard_fonts').'/' }}"
                        >
                            <div class="qbedp-pdf-status" x-show="loading" role="status">Loading plan preview…</div>
                            <div class="qbedp-pdf-status qbedp-pdf-status-error" x-show="error" x-text="error" role="alert"></div>
                            <div class="sip-pdf-preview__viewport" x-show="!loading && !error">
                                <div class="sip-pdf-preview__pages"></div>
                            </div>
                        </div>
                    </section>
                </div>
            </template>
        </div>
    </section>

    <style>
        [x-cloak] {
            display: none !important;
        }

        .qbedp-page p {
            margin: 0 0 12px;
        }

        .qbedp-button {
            align-items: center;
            background: var(--bg-panel);
            border: 1px solid var(--border);
            border-radius: 8px;
            color: var(--text-strong, var(--text));
            cursor: pointer;
            display: inline-flex;
            font: inherit;
            font-weight: 650;
            justify-content: center;
            min-height: 40px;
            padding: 8px 14px;
        }

        .qbedp-button:hover {
            background: var(--bg-hover, #f8fafc);
        }

        .qbedp-button-primary {
            background: var(--primary);
            border-color: var(--primary);
            color: #fff;
        }

        .qbedp-table-wrap {
            margin-top: 20px;
            overflow-x: auto;
        }

        .qbedp-table {
            border-collapse: collapse;
            min-width: 560px;
            width: 100%;
        }

        .qbedp-table th,
        .qbedp-table td {
            border-bottom: 1px solid var(--border);
            padding: 12px;
            text-align: left;
            vertical-align: middle;
        }

        .qbedp-table th {
            color: var(--text-faint, #64748b);
            font-size: .86rem;
        }

        .qbedp-modal {
            align-items: center;
            background: rgba(15, 23, 42, .72);
            display: flex;
            inset: 0;
            justify-content: center;
            padding: 20px;
            position: fixed;
            z-index: 1300;
        }

        .qbedp-modal-panel {
            background: var(--bg-panel);
            border: 1px solid var(--border);
            border-radius: 12px;
            display: flex;
            flex-direction: column;
            height: min(92vh, 1100px);
            max-width: 1200px;
            overflow: hidden;
            width: 100%;
        }

        .qbedp-modal-header {
            align-items: center;
            border-bottom: 1px solid var(--border);
            display: flex;
            flex-wrap: wrap;
            gap: 12px;
            justify-content: space-between;
            padding: 12px 16px;
        }

        .qbedp-modal-header h2 {
            font-size: 1.05rem;
            margin: 0;
        }

        .qbedp-pdf-preview {
            background: #252525;
            display: flex;
            flex: 1;
            min-height: 0;
            position: relative;
        }

        .qbedp-pdf-status {
            align-items: center;
            color: #fff;
            display: flex;
            inset: 0;
            justify-content: center;
            padding: 20px;
            position: absolute;
        }

        .qbedp-pdf-status-error {
            color: #fecaca;
        }

        @media (max-width: 600px) {
            .qbedp-modal {
                padding: 8px;
            }

            .qbedp-modal-panel {
                height: 96vh;
            }
        }
    </style>
@endsection
