<?php

namespace App\Livewire;

use App\Models\OsdsRmeaDocument;
use App\Models\User;
use App\Http\Controllers\OsdsResourceController;
use App\Support\OsdsRmeaReport;
use Illuminate\Contracts\View\View;
use Illuminate\Validation\ValidationException;
use Livewire\Component;
use Livewire\WithFileUploads;

class OsdsRmeaEditor extends Component
{
    use WithFileUploads;

    public int $quarter = 1;

    public array $reportDetails = [
        'office' => '',
        'ppa_reference' => '',
        'lead_owner' => '',
        'date_submitted' => '',
    ];

    public array $sections = [];

    public $completedReport = null;

    public bool $showRecordModal = false;

    public bool $editingRecord = false;

    public bool $isSelectingRecord = false;

    public string $selectedSection = '';

    public int $selectedRow = 0;

    public string $selectedRecordLabel = '';

    public array $rowForm = [];

    public function mount(OsdsRmeaReport $report): void
    {
        $this->authorizedUser();
        $this->refreshDraft($report);
    }

    public function updatedQuarter(OsdsRmeaReport $report): void
    {
        if ($this->quarter < 1 || $this->quarter > 4) {
            $this->addError('quarter', 'Choose a quarter from 1 to 4.');
            $this->quarter = 1;
        }

        $this->refreshDraft($report);
    }

    public function updatedSelectedSection(OsdsRmeaReport $report): void
    {
        $records = $report->sections($this->document()->cell_data ?? [])[$this->selectedSection]['records'] ?? [];
        $firstRow = array_key_first($records);
        if (is_int($firstRow)) {
            $this->selectedRow = $firstRow;
        }
    }

    public function saveMetadata(OsdsRmeaReport $report): void
    {
        $this->authorizedUser();
        $this->validate([
            'reportDetails.office' => ['nullable', 'string', 'max:255'],
            'reportDetails.ppa_reference' => ['nullable', 'string', 'max:255'],
            'reportDetails.lead_owner' => ['nullable', 'string', 'max:255'],
            'reportDetails.date_submitted' => ['nullable', 'string', 'max:100'],
        ]);

        $document = $this->document();
        $data = $document->cell_data ?? [];
        foreach ($this->reportDetails as $key => $value) {
            $data['meta.'.$key] = trim((string) $value);
        }
        $document->cell_data = $data;
        $document->save();
        $this->refreshDraft($report);

        session()->flash('rmea-status', 'RMEA report details saved.');
    }

    public function openRecord(string $section, int $row, OsdsRmeaReport $report): void
    {
        $this->authorizedUser();
        $record = $this->findRecord($section, $row, $report);

        $this->selectedSection = $section;
        $this->selectedRow = $row;
        $this->selectedRecordLabel = $record['label'];
        $this->isSelectingRecord = false;
        $this->rowForm = array_map(
            static fn (array $field): string => (string) $field['value'],
            $record['fields'],
        );
        $this->editingRecord = false;
        $this->showRecordModal = true;
    }

    public function openFillUpForm(OsdsRmeaReport $report): void
    {
        $this->authorizedUser();
        $records = $report->sections($this->document()->cell_data ?? [])['previous_issues']['records'] ?? [];
        $firstRow = array_key_first($records);
        if (!is_int($firstRow)) {
            throw ValidationException::withMessages([
                'report' => 'The RMEA template does not contain an editable reporting row.',
            ]);
        }

        $this->selectedSection = 'previous_issues';
        $this->selectedRow = $firstRow;
        $this->selectedRecordLabel = '';
        $this->rowForm = [];
        $this->isSelectingRecord = true;
        $this->editingRecord = false;
        $this->showRecordModal = true;
    }

    public function loadSelectedFillUpRecord(OsdsRmeaReport $report): void
    {
        $this->authorizedUser();
        $this->openRecord($this->selectedSection, $this->selectedRow, $report);
        $this->editingRecord = true;
    }

    public function startEditing(): void
    {
        $this->authorizedUser();
        $this->editingRecord = true;
    }

    public function saveRecord(OsdsRmeaReport $report): void
    {
        $this->authorizedUser();
        $this->validate([
            'rowForm' => ['required', 'array'],
            'rowForm.*' => ['nullable', 'string', 'max:5000'],
        ]);
        $record = $this->findRecord($this->selectedSection, $this->selectedRow, $report);
        $data = $this->document()->cell_data ?? [];

        foreach ($record['fields'] as $column => $field) {
            $data[$field['key']] = trim((string) ($this->rowForm[$column] ?? ''));
        }

        $document = $this->document();
        $document->cell_data = $data;
        $document->save();
        $this->refreshDraft($report);
        $this->showRecordModal = false;
        $this->editingRecord = false;
        $this->isSelectingRecord = false;

        session()->flash('rmea-status', 'RMEA report entry saved.');
    }

    public function uploadCompletedReport(OsdsRmeaReport $report): void
    {
        $this->authorizedUser();
        $this->validate([
            'completedReport' => ['required', 'file', 'mimes:docx', 'max:10240'],
        ]);

        try {
            $importedData = $report->importData($this->completedReport->getRealPath());
        } catch (\RuntimeException $exception) {
            $this->addError('completedReport', $exception->getMessage());

            return;
        } catch (\Exception) {
            $this->addError('completedReport', 'The uploaded DOCX could not be read. Please use the 2027 RMEA template.');

            return;
        }

        $user = $this->authorizedUser();
        $division = $user->activeDivision();
        $fileName = basename($this->completedReport->getClientOriginalName());
        $path = $this->completedReport->storeAs(
            'osds/rmea/'.$division.'/'.OsdsRmeaReport::FISCAL_YEAR.'/q'.$this->quarter,
            now()->format('YmdHis').'-'.$fileName,
            'local',
        );

        $document = $this->document();
        $document->cell_data = array_merge($document->cell_data ?? [], $importedData);
        $document->uploaded_file_path = $path;
        $document->uploaded_file_name = $fileName;
        $document->save();

        $this->completedReport = null;
        $this->refreshDraft($report);
        session()->flash('rmea-status', 'The uploaded report was imported into the online draft.');
    }

    public function render(): View
    {
        return view('livewire.osds-rmea-editor');
    }

    public function hasUploadedOriginal(): bool
    {
        $path = $this->document()->uploaded_file_path;

        return is_string($path) && \Illuminate\Support\Facades\Storage::disk('local')->exists($path);
    }

    private function refreshDraft(OsdsRmeaReport $report): void
    {
        $document = $this->document();
        $savedData = $document->cell_data ?? [];
        $templateData = $report->importData($report->templatePath());

        foreach (['office', 'ppa_reference', 'lead_owner', 'date_submitted'] as $key) {
            $this->reportDetails[$key] = (string) ($savedData['meta.'.$key] ?? $templateData['meta.'.$key] ?? '');
        }

        $this->sections = $report->sections($savedData);
    }

    private function findRecord(string $section, int $row, OsdsRmeaReport $report): array
    {
        $record = $report->sections($this->document()->cell_data ?? [])[$section]['records'][$row] ?? null;
        if (!is_array($record)) {
            throw ValidationException::withMessages([
                'record' => 'Choose a valid row in the RMEA template.',
            ]);
        }

        return $record;
    }

    private function document(): OsdsRmeaDocument
    {
        $user = $this->authorizedUser();

        return OsdsRmeaDocument::query()->firstOrCreate(
            [
                'school_division' => $user->activeDivision(),
                'fiscal_year' => OsdsRmeaReport::FISCAL_YEAR,
                'quarter' => $this->quarter,
            ],
            ['cell_data' => []],
        );
    }

    private function authorizedUser(): User
    {
        $user = auth()->user();
        abort_unless(
            $user instanceof User
                && OsdsResourceController::canAccessResources($user)
                && $user->canAccessDivision($user->activeDivision()),
            404,
        );

        return $user;
    }
}
