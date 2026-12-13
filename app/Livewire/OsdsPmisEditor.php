<?php

namespace App\Livewire;

use App\Http\Controllers\OsdsResourceController;
use App\Models\OsdsPmisDocument;
use App\Models\User;
use App\Support\OsdsPmisWorkbook;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithFileUploads;
use RuntimeException;

#[Title('PMIS/WFP OSDS — SmartApp')]
class OsdsPmisEditor extends Component
{
    use WithFileUploads;

    #[Locked]
    public string $division = '';

    #[Locked]
    public int $documentId = 0;

    #[Locked]
    public int $selectedRow = 0;

    public string $rowSearch = '';

    public bool $showEditorModal = false;

    public bool $showPreviewModal = false;

    #[Locked]
    public int $previewRow = 0;

    public string $officeCode = '';

    public string $officeName = '';

    public array $form = [];

    public $uploadedWorkbook;

    public ?string $successMessage = null;

    public function mount(OsdsPmisWorkbook $workbook): void
    {
        $user = $this->authorizedUser();
        $this->division = $user->activeDivision();

        $document = OsdsPmisDocument::query()->firstOrCreate(
            [
                'school_division' => $this->division,
                'fiscal_year' => OsdsPmisWorkbook::FISCAL_YEAR,
            ],
            [
                'cell_data' => $workbook->templateHeader(),
                'updated_by' => $user->id,
            ],
        );

        $rows = $workbook->entryRows();
        abort_if($rows === [], 404);

        $this->documentId = $document->id;
        $this->selectedRow = $rows[0]['row'];
        $this->loadForm($document, $rows[0]);
    }

    protected function rules(): array
    {
        $rules = [
            'officeCode' => ['required', 'string', 'max:50'],
            'officeName' => ['required', 'string', 'max:255'],
            'form' => ['array'],
        ];

        foreach (OsdsPmisWorkbook::descriptiveFields() as $column => $field) {
            $rules['form.'.$column] = match ($field['type']) {
                'integer' => ['nullable', 'numeric', 'integer', 'min:0', 'max:999999'],
                'number' => ['nullable', 'numeric', 'min:0', 'max:999999999999'],
                'yes_no' => ['nullable', 'in:Y,N'],
                default => ['nullable', 'string', 'max:2000'],
            };
        }

        foreach (OsdsPmisWorkbook::monthGroups() as $group) {
            foreach (array_keys($group['months']) as $column) {
                $rules['form.'.$column] = ['nullable', 'numeric', 'min:0', 'max:999999999999'];
            }
        }

        return $rules;
    }

    public function saveDraft(): void
    {
        $document = $this->guard();
        $validated = $this->validate();

        $this->persistCurrentRow($document, $validated);
        $this->showEditorModal = false;
        $this->successMessage = 'Shared 2027 PMIS/WFP OSDS draft saved.';
    }

    public function openEditor(int $row, OsdsPmisWorkbook $workbook): void
    {
        $document = $this->guard();
        $entry = collect($workbook->entryRows())->firstWhere('row', $row);
        abort_unless(is_array($entry), 404);

        $this->selectedRow = $row;
        $this->loadForm($document, $entry);
        $this->resetValidation();
        $this->successMessage = null;
        $this->showEditorModal = true;
    }

    public function closeEditor(): void
    {
        $this->showEditorModal = false;
        $this->resetValidation();
    }

    public function openPreview(int $row, OsdsPmisWorkbook $workbook): void
    {
        $this->guard();
        $entry = collect($workbook->entryRows())->firstWhere('row', $row);
        abort_unless(is_array($entry), 404);

        $this->previewRow = $row;
        $this->showPreviewModal = true;
    }

    public function closePreview(): void
    {
        $this->showPreviewModal = false;
        $this->previewRow = 0;
    }

    public function selectRow(int $row, OsdsPmisWorkbook $workbook): void
    {
        $document = $this->guard();
        $validated = $this->validate();
        $this->persistCurrentRow($document, $validated);

        $entry = collect($workbook->entryRows())->firstWhere('row', $row);
        abort_unless(is_array($entry), 404);

        $this->selectedRow = $row;
        $this->loadForm($document->fresh(), $entry);
        $this->successMessage = null;
        $this->showEditorModal = true;
    }

    public function importWorkbook(OsdsPmisWorkbook $workbook): void
    {
        $document = $this->guard();
        $this->validate([
            'uploadedWorkbook' => ['required', 'file', 'max:10240', 'extensions:xlsx'],
        ], [
            'uploadedWorkbook.required' => 'Choose a completed 2027 PMIS/WFP OSDS workbook to import.',
            'uploadedWorkbook.extensions' => 'Upload the completed workbook as an .xlsx file.',
            'uploadedWorkbook.max' => 'The workbook must be 10 MB or smaller.',
        ]);

        $realPath = $this->uploadedWorkbook->getRealPath();
        if (! is_string($realPath) || $realPath === '') {
            $this->addError('uploadedWorkbook', 'The selected workbook could not be read.');

            return;
        }

        try {
            $data = $workbook->importData($realPath);
        } catch (RuntimeException $exception) {
            $this->addError('uploadedWorkbook', $exception->getMessage());

            return;
        }

        $newPath = $this->uploadedWorkbook->storeAs(
            'osds-pmis/'.$this->division.'/'.OsdsPmisWorkbook::FISCAL_YEAR,
            Str::uuid()->toString().'.xlsx',
            'local',
        );

        if (! is_string($newPath)) {
            $this->addError('uploadedWorkbook', 'The uploaded workbook could not be stored. Please try again.');

            return;
        }

        $previousPath = $document->uploaded_file_path;
        $user = $this->authorizedUser();

        $document->fill([
            'cell_data' => $data,
            'uploaded_file_path' => $newPath,
            'uploaded_file_name' => $this->uploadedWorkbook->getClientOriginalName(),
            'uploaded_file_size' => $this->uploadedWorkbook->getSize(),
            'uploaded_at' => now(),
            'updated_by' => $user->id,
        ])->save();

        if (is_string($previousPath) && $previousPath !== $newPath) {
            Storage::disk('local')->delete($previousPath);
        }

        $this->officeCode = $data['B3'] ?? '';
        $this->officeName = $data['B4'] ?? '';
        $this->loadForm($document->fresh(), collect($workbook->entryRows())->firstWhere('row', $this->selectedRow));
        $this->uploadedWorkbook = null;
        $this->resetValidation();
        $this->successMessage = 'Workbook imported. Its values are now in the shared online draft.';
    }

    private function persistCurrentRow(OsdsPmisDocument $document, array $validated): void
    {
        abort_unless(
            collect(app(OsdsPmisWorkbook::class)->entryRows())->contains('row', $this->selectedRow),
            404,
        );

        $user = $this->authorizedUser();
        $data = $document->cell_data ?? [];
        $data['B3'] = trim($validated['officeCode']);
        $data['B4'] = trim($validated['officeName']);
        $data['B5'] = (string) OsdsPmisWorkbook::FISCAL_YEAR;

        foreach (array_keys(OsdsPmisWorkbook::descriptiveFields()) as $column) {
            $data[$column.$this->selectedRow] = $validated['form'][$column] ?? '';
        }

        foreach (OsdsPmisWorkbook::monthGroups() as $group) {
            foreach (array_keys($group['months']) as $column) {
                $data[$column.$this->selectedRow] = $validated['form'][$column] ?? '';
            }
        }

        $document->fill([
            'cell_data' => $data,
            'updated_by' => $user->id,
        ])->save();
    }

    /**
     * @param array{row: int, defaults: array<string, string>} $entry
     */
    private function loadForm(OsdsPmisDocument $document, array $entry): void
    {
        $data = $document->cell_data ?? [];
        $header = app(OsdsPmisWorkbook::class)->templateHeader();

        $this->officeCode = (string) ($data['B3'] ?? $header['B3']);
        $this->officeName = (string) ($data['B4'] ?? $header['B4']);
        $this->form = [];

        foreach (array_keys(OsdsPmisWorkbook::descriptiveFields()) as $column) {
            $this->form[$column] = (string) ($data[$column.$entry['row']] ?? $entry['defaults'][$column] ?? '');
        }

        foreach (OsdsPmisWorkbook::monthGroups() as $group) {
            foreach (array_keys($group['months']) as $column) {
                $this->form[$column] = (string) ($data[$column.$entry['row']] ?? $entry['defaults'][$column] ?? '');
            }
        }
    }

    private function guard(): OsdsPmisDocument
    {
        $user = $this->authorizedUser();
        abort_unless(
            $user->activeDivision() === $this->division
                && $user->canAccessDivision($this->division),
            404,
        );

        return OsdsPmisDocument::query()
            ->whereKey($this->documentId)
            ->where('school_division', $this->division)
            ->where('fiscal_year', OsdsPmisWorkbook::FISCAL_YEAR)
            ->firstOrFail();
    }

    private function authorizedUser(): User
    {
        $user = Auth::user();
        abort_unless(
            $user instanceof User
                && OsdsResourceController::canAccessResources($user)
                && $user->canAccessDivision($user->activeDivision()),
            404,
        );

        return $user;
    }

    public function render(OsdsPmisWorkbook $workbook)
    {
        $document = $this->guard()->load('updater');
        $documentData = $document->cell_data ?? [];
        $rows = $workbook->entryRows();
        $selectedEntry = collect($rows)->firstWhere('row', $this->selectedRow);

        abort_unless(is_array($selectedEntry), 404);

        $search = mb_strtolower(trim($this->rowSearch));
        $records = collect($rows)
            ->map(function (array $entry) use ($document): array {
                $data = $document->cell_data ?? [];
                $row = $entry['row'];
                $output = (string) ($data['D'.$row] ?? $entry['defaults']['D'] ?? '');
                $activity = (string) ($data['G'.$row] ?? $entry['defaults']['G'] ?? '');
                $expenseItem = (string) ($data['N'.$row] ?? $entry['defaults']['N'] ?? '');

                return [
                    'row' => $row,
                    'label' => $activity !== '' ? $activity : ($output !== '' ? $output : ($expenseItem !== '' ? $expenseItem : $entry['label'])),
                    'pap' => $entry['pap'],
                    'program' => $entry['program'],
                    'output' => $output,
                    'activity' => $activity,
                    'expense_item' => $expenseItem,
                ];
            })
            ->filter(function (array $record) use ($search): bool {
                if ($search === '') {
                    return true;
                }

                return str_contains(mb_strtolower(implode(' ', [
                    $record['row'],
                    $record['pap'],
                    $record['program'],
                    $record['label'],
                    $record['output'],
                    $record['activity'],
                    $record['expense_item'],
                ])), $search);
            })
            ->values()
            ->all();

        $previewEntry = $this->showPreviewModal
            ? collect($rows)->firstWhere('row', $this->previewRow)
            : null;
        abort_unless(! $this->showPreviewModal || is_array($previewEntry), 404);

        $previewFields = [];
        $previewSchedules = [];
        if (is_array($previewEntry)) {
            foreach (OsdsPmisWorkbook::descriptiveFields() as $column => $field) {
                $previewFields[] = [
                    'label' => $field['label'],
                    'value' => (string) ($documentData[$column.$this->previewRow] ?? $previewEntry['defaults'][$column] ?? ''),
                ];
            }

            foreach (OsdsPmisWorkbook::monthGroups() as $group) {
                $months = [];
                foreach ($group['months'] as $column => $month) {
                    $months[] = [
                        'label' => $month,
                        'value' => (string) ($documentData[$column.$this->previewRow] ?? $previewEntry['defaults'][$column] ?? ''),
                    ];
                }
                $previewSchedules[] = ['title' => $group['title'], 'months' => $months];
            }
        }

        return view('livewire.osds-pmis-editor', [
            'entryRows' => $rows,
            'records' => $records,
            'selectedEntry' => $selectedEntry,
            'previewEntry' => $previewEntry,
            'previewFields' => $previewFields,
            'previewSchedules' => $previewSchedules,
            'previewOfficeCode' => (string) ($documentData['B3'] ?? ''),
            'previewOfficeName' => (string) ($documentData['B4'] ?? ''),
            'document' => $document,
            'monthGroups' => OsdsPmisWorkbook::monthGroups(),
            'descriptiveFields' => OsdsPmisWorkbook::descriptiveFields(),
            'divisionLabel' => \App\Support\SchoolDivision::label($this->division),
        ]);
    }
}
