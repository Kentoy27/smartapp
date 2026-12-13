<?php

namespace App\Support;

use Illuminate\Support\Facades\Cache;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use RuntimeException;

class OsdsPmisWorkbook
{
    public const FISCAL_YEAR = 2027;

    private const TEMPLATE_FILE = '2027-PMIS-OSDS.xlsx';

    private const MONTH_GROUPS = [
        'physical_2026' => [
            'title' => 'FY 2026 Physical Target',
            'months' => [
                'Y' => 'July', 'Z' => 'August', 'AA' => 'September',
                'AB' => 'October', 'AC' => 'November', 'AD' => 'December',
            ],
        ],
        'physical_2027' => [
            'title' => 'FY 2027 Physical Target',
            'months' => [
                'AF' => 'January', 'AG' => 'February', 'AH' => 'March',
                'AI' => 'April', 'AJ' => 'May', 'AK' => 'June',
                'AL' => 'July', 'AM' => 'August', 'AN' => 'September',
                'AO' => 'October', 'AP' => 'November', 'AQ' => 'December',
            ],
        ],
        'obligation_2027' => [
            'title' => 'FY 2027 Financial Obligation Program',
            'months' => [
                'AS' => 'January', 'AT' => 'February', 'AU' => 'March',
                'AV' => 'April', 'AW' => 'May', 'AX' => 'June',
                'AY' => 'July', 'AZ' => 'August', 'BA' => 'September',
                'BB' => 'October', 'BC' => 'November', 'BD' => 'December',
            ],
        ],
        'disbursement_2027' => [
            'title' => 'FY 2027 Financial Disbursement Program',
            'months' => [
                'BF' => 'January', 'BG' => 'February', 'BH' => 'March',
                'BI' => 'April', 'BJ' => 'May', 'BK' => 'June',
                'BL' => 'July', 'BM' => 'August', 'BN' => 'September',
                'BO' => 'October', 'BP' => 'November', 'BQ' => 'December',
            ],
        ],
        'disbursement_2028' => [
            'title' => 'FY 2028 Financial Disbursement Program',
            'months' => [
                'BS' => 'January', 'BT' => 'February', 'BU' => 'March',
            ],
        ],
    ];

    private const DESCRIPTIVE_FIELDS = [
        'D' => ['label' => 'Output', 'type' => 'text'],
        'E' => ['label' => 'Output Priority Rank', 'type' => 'integer'],
        'F' => ['label' => 'Output Milestone', 'type' => 'text'],
        'G' => ['label' => 'Activity', 'type' => 'text'],
        'H' => ['label' => 'Performance Indicator', 'type' => 'text'],
        'I' => ['label' => 'Expense Class (PS / MOOE / CO)', 'type' => 'text'],
        'J' => ['label' => 'Expense Object DBM Grouping', 'type' => 'text'],
        'L' => ['label' => 'GAA by Object', 'type' => 'text'],
        'N' => ['label' => 'Expense Item', 'type' => 'text'],
        'O' => ['label' => 'Quantity', 'type' => 'number'],
        'P' => ['label' => 'Unit Cost', 'type' => 'number'],
        'Q' => ['label' => 'Frequency', 'type' => 'number'],
        'S' => ['label' => 'Location for TEV', 'type' => 'text'],
        'T' => ['label' => 'PPMP', 'type' => 'yes_no'],
        'U' => ['label' => 'APP-Supplies', 'type' => 'yes_no'],
        'V' => ['label' => 'APP-Airline Ticket', 'type' => 'yes_no'],
        'W' => ['label' => 'Manner of Release', 'type' => 'text'],
        'BV' => ['label' => 'For Clearance Review', 'type' => 'text'],
    ];

    public function templatePath(): string
    {
        $path = storage_path('forms/'.self::TEMPLATE_FILE);

        if (! is_file($path)) {
            throw new RuntimeException('The 2027 PMIS/WFP OSDS template could not be found.');
        }

        return $path;
    }

    /**
     * @return array{B3: string, B4: string, B5: string}
     */
    public function templateHeader(): array
    {
        return $this->templateStructure()['header'];
    }

    /**
     * @return array<int, array{row: int, pap: string, program: string, output: string, activity: string, expense_item: string, label: string, defaults: array<string, string>}>
     */
    public function entryRows(): array
    {
        return $this->templateStructure()['rows'];
    }

    /**
     * @return array<string, array{title: string, months: array<string, string>}>
     */
    public static function monthGroups(): array
    {
        return self::MONTH_GROUPS;
    }

    /**
     * @return array<string, array{label: string, type: string}>
     */
    public static function descriptiveFields(): array
    {
        return self::DESCRIPTIVE_FIELDS;
    }

    /**
     * @return array<string, string>
     */
    public function importData(string $filePath): array
    {
        $spreadsheet = $this->loadWorkbook($filePath);
        $sheet = $spreadsheet->getSheetByName('Expenditure Form');

        if ($sheet === null
            || trim((string) $sheet->getCell('A9')->getFormattedValue()) !== 'PAP'
            || trim((string) $sheet->getCell('G9')->getFormattedValue()) !== 'Activities'
            || (int) $sheet->getCell('B5')->getCalculatedValue() !== self::FISCAL_YEAR) {
            throw new RuntimeException('Choose a completed copy of the 2027-PMIS-OSDS template.');
        }

        $data = [
            'B3' => trim((string) $sheet->getCell('B3')->getFormattedValue()),
            'B4' => trim((string) $sheet->getCell('B4')->getFormattedValue()),
            'B5' => (string) self::FISCAL_YEAR,
        ];

        $rows = $this->entryRows();
        $columns = $this->editableColumns();

        foreach ($columns as $column) {
            foreach ($rows as $row) {
                $cell = $column.$row['row'];
                $value = $sheet->getCell($cell)->getValue();

                if (is_string($value) && str_starts_with($value, '=')) {
                    continue;
                }

                $normalized = $this->normalizeImportedValue($column, $value, $cell);
                if ($normalized !== null) {
                    $data[$cell] = $normalized;
                }
            }
        }

        return $data;
    }

    /**
     * Build the official workbook with the saved cell values applied.
     *
     * @param array<string, mixed> $data
     */
    public function exportBytes(array $data): string
    {
        $spreadsheet = $this->loadWorkbook($this->templatePath());
        $sheet = $spreadsheet->getSheetByName('Expenditure Form');

        if ($sheet === null) {
            throw new RuntimeException('The 2027 PMIS/WFP OSDS template is missing its Expenditure Form sheet.');
        }

        $allowed = array_fill_keys($this->allowedCellReferences(), true);

        foreach ($data as $reference => $value) {
            if (! is_string($reference) || ! isset($allowed[$reference])) {
                continue;
            }

            if ($reference === 'B3' || $reference === 'B4') {
                $sheet->setCellValueExplicit($reference, (string) $value, DataType::TYPE_STRING);

                continue;
            }

            $column = preg_replace('/\d+$/', '', $reference) ?? '';
            $type = self::DESCRIPTIVE_FIELDS[$column]['type'] ?? 'number';

            if ($value === null || $value === '') {
                $sheet->setCellValue($reference, null);
            } elseif ($type === 'text' || $type === 'yes_no') {
                $sheet->setCellValueExplicit($reference, (string) $value, DataType::TYPE_STRING);
            } elseif (is_numeric($value)) {
                $sheet->setCellValue($reference, (float) $value);
            }
        }

        $writer = new Xlsx($spreadsheet);
        $writer->setPreCalculateFormulas(false);
        $temporaryPath = tempnam(sys_get_temp_dir(), 'pmis-osds-');

        if ($temporaryPath === false) {
            throw new RuntimeException('The PMIS/WFP OSDS workbook could not be prepared for download.');
        }

        try {
            $writer->save($temporaryPath);
            $bytes = file_get_contents($temporaryPath);

            if ($bytes === false) {
                throw new RuntimeException('The PMIS/WFP OSDS workbook could not be read after export.');
            }

            return $bytes;
        } finally {
            @unlink($temporaryPath);
        }
    }

    /**
     * @return array{header: array{B3: string, B4: string, B5: string}, rows: array<int, array{row: int, pap: string, program: string, output: string, activity: string, expense_item: string, label: string, defaults: array<string, string>}>}
     */
    private function templateStructure(): array
    {
        $path = $this->templatePath();
        $cacheKey = 'osds-pmis-template-structure-'.hash_file('sha256', $path);

        return Cache::rememberForever($cacheKey, function () use ($path): array {
            $spreadsheet = $this->loadWorkbook($path);
            $sheet = $spreadsheet->getSheetByName('Expenditure Form');

            if ($sheet === null) {
                throw new RuntimeException('The 2027 PMIS/WFP OSDS template is missing its Expenditure Form sheet.');
            }

            $entryRows = [];
            $currentPap = '';
            $currentProgram = '';
            $columns = $this->editableColumns();

            for ($rowNumber = 12; $rowNumber <= $sheet->getHighestDataRow(); $rowNumber++) {
                $pap = trim((string) $sheet->getCell('A'.$rowNumber)->getFormattedValue());
                $program = trim((string) $sheet->getCell('C'.$rowNumber)->getFormattedValue());

                if ($pap !== '') {
                    $currentPap = $pap;
                }

                if ($program !== '') {
                    $currentProgram = $program;
                }

                $output = trim((string) $sheet->getCell('D'.$rowNumber)->getFormattedValue());
                $activity = trim((string) $sheet->getCell('G'.$rowNumber)->getFormattedValue());
                $expenseItem = trim((string) $sheet->getCell('N'.$rowNumber)->getFormattedValue());

                if ($output === '' && $activity === '' && $expenseItem === '') {
                    continue;
                }

                $defaults = [];
                foreach ($columns as $column) {
                    $value = $sheet->getCell($column.$rowNumber)->getValue();
                    if (is_string($value) && str_starts_with($value, '=')) {
                        continue;
                    }
                    $defaults[$column] = $value === null ? '' : (string) $value;
                }

                $entryRows[] = [
                    'row' => $rowNumber,
                    'pap' => $currentPap,
                    'program' => $currentProgram,
                    'output' => $output,
                    'activity' => $activity,
                    'expense_item' => $expenseItem,
                    'label' => $activity !== '' ? $activity : ($output !== '' ? $output : $expenseItem),
                    'defaults' => $defaults,
                ];
            }

            return [
                'header' => [
                    'B3' => (string) $sheet->getCell('B3')->getFormattedValue(),
                    'B4' => (string) $sheet->getCell('B4')->getFormattedValue(),
                    'B5' => (string) self::FISCAL_YEAR,
                ],
                'rows' => $entryRows,
            ];
        });
    }

    /**
     * @return array<int, string>
     */
    private function editableColumns(): array
    {
        $columns = array_keys(self::DESCRIPTIVE_FIELDS);

        foreach (self::MONTH_GROUPS as $group) {
            $columns = array_merge($columns, array_keys($group['months']));
        }

        return array_values(array_unique($columns));
    }

    /**
     * @return array<int, string>
     */
    private function allowedCellReferences(): array
    {
        $references = ['B3', 'B4', 'B5'];

        foreach ($this->entryRows() as $row) {
            foreach ($this->editableColumns() as $column) {
                $references[] = $column.$row['row'];
            }
        }

        return $references;
    }

    private function normalizeImportedValue(string $column, mixed $value, string $cell): ?string
    {
        if ($value === null || $value === '') {
            return '';
        }

        $type = self::DESCRIPTIVE_FIELDS[$column]['type'] ?? 'number';
        $normalized = trim((string) $value);

        if ($type === 'yes_no') {
            $normalized = strtoupper($normalized);
            if (in_array($normalized, ['YES', 'Y'], true)) {
                return 'Y';
            }
            if (in_array($normalized, ['NO', 'N'], true)) {
                return 'N';
            }
            throw new RuntimeException("Cell {$cell} must be Y, N, Yes, or No.");
        }

        if ($type === 'number' || $type === 'integer') {
            if (! is_numeric($normalized) || (float) $normalized < 0) {
                throw new RuntimeException("Cell {$cell} must contain a non-negative number.");
            }

            if ($type === 'integer' && (float) $normalized !== (float) (int) $normalized) {
                throw new RuntimeException("Cell {$cell} must contain a whole number.");
            }
        }

        return $normalized;
    }

    private function loadWorkbook(string $path): Spreadsheet
    {
        try {
            return IOFactory::load($path);
        } catch (\PhpOffice\PhpSpreadsheet\Reader\Exception $exception) {
            throw new RuntimeException('The PMIS/WFP OSDS workbook could not be opened. Check that it is a valid .xlsx file.', previous: $exception);
        }
    }
}
