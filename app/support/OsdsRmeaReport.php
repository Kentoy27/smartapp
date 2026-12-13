<?php

namespace App\Support;

use Illuminate\Support\Str;
use PhpOffice\PhpWord\Element\AbstractContainer;
use PhpOffice\PhpWord\Element\Table;
use PhpOffice\PhpWord\Element\Text;
use PhpOffice\PhpWord\IOFactory;
use PhpOffice\PhpWord\PhpWord;
use RuntimeException;

class OsdsRmeaReport
{
    public const FISCAL_YEAR = 2027;

    private const RESOURCE_FILENAME = 'RMEA-Reporting-2027.docx';

    /**
     * The table/cell mapping follows the official 2027 template. Static
     * headers and reference values are omitted from editable fields.
     *
     * @return array<string, array{table: int, title: string, description: string, start: int, end: int, columns: array<int, string>, filter: string}>
     */
    private function definitions(): array
    {
        return [
            'previous_issues' => [
                'table' => 1,
                'title' => 'Part I — Previously Reported Issues and Concerns',
                'description' => 'Record the current status and actions taken or remaining gaps for previously reported concerns.',
                'start' => 1,
                'end' => 6,
                'columns' => [
                    0 => 'Previously reported issue or concern',
                    1 => 'Current status',
                    2 => 'Action taken, remaining gap, or reason unresolved',
                ],
                'filter' => 'all',
            ],
            'pap_performance' => [
                'table' => 2,
                'title' => 'Part II — PAP Performance and Financial Data',
                'description' => 'Update the performance and financial columns for each prelisted program, activity, and project.',
                'start' => 2,
                'end' => 32,
                'columns' => [
                    2 => 'Cumulative Q1–Q3 target',
                    3 => 'Cumulative Q1–Q3 actual',
                    4 => 'Status code (C / OG / NC)',
                    5 => 'Allocated budget',
                    6 => 'Obligated budget',
                    7 => 'Disbursed budget',
                    8 => 'Utilization rate (%)',
                    9 => 'Means of verification (MOV)',
                ],
                'filter' => 'pap',
            ],
            'bemef_indicators' => [
                'table' => 3,
                'title' => 'Part III — BEMEF Indicators',
                'description' => 'Enter the latest indicator results and supporting remarks.',
                'start' => 2,
                'end' => 38,
                'columns' => [
                    1 => 'Target',
                    2 => 'Accomplishment',
                    3 => 'Variance',
                    4 => 'Remarks / MOV',
                ],
                'filter' => 'indicator',
            ],
            'bottlenecks' => [
                'table' => 4,
                'title' => 'Part IV — Operational Bottlenecks and Regional Office TA Requests',
                'description' => 'Describe operational issues, their impact, actions taken, and technical assistance requested.',
                'start' => 2,
                'end' => 27,
                'columns' => [
                    1 => 'Bottleneck / issue',
                    2 => 'Impact',
                    3 => 'Action taken',
                    4 => 'Technical assistance requested',
                    5 => 'Target RO functional division',
                ],
                'filter' => 'bottleneck',
            ],
            'action_plan' => [
                'table' => 5,
                'title' => 'Part V — SMART Action Plan',
                'description' => 'Set the next steps, responsible office or person, timeline, and success measure.',
                'start' => 1,
                'end' => 8,
                'columns' => [
                    0 => 'Priority / focus area',
                    1 => 'SMART action',
                    2 => 'Expected target output',
                    3 => 'Lead SDO office / focal person',
                    4 => 'Target completion date',
                ],
                'filter' => 'action',
            ],
        ];
    }

    public function templatePath(): string
    {
        $path = storage_path('forms/'.self::RESOURCE_FILENAME);
        abort_unless(is_file($path), 404, 'The official RMEA template is not available.');

        return $path;
    }

    /**
     * @return array<int, Table>
     */
    public function readTables(string $path): array
    {
        $document = IOFactory::load($path);
        $tables = [];

        foreach ($document->getSections() as $section) {
            $this->collectTables($section, $tables);
        }

        return $tables;
    }

    /**
     * @return array<int, array<int, string>>
     */
    public function tableText(string $path): array
    {
        return $this->tablesText($this->readTables($path));
    }

    /**
     * Return only editable values, keyed by table/row/cell.
     *
     * @return array<string, string>
     */
    public function importData(string $path): array
    {
        $tables = $this->readTables($path);
        $text = $this->tablesText($tables);
        $this->assertCompatibleDocument($text);
        $editable = $this->editableCells($text);
        $data = [];

        foreach ($editable as $key => $cell) {
            $data[$key] = $this->cellText($tables, $cell['table'], $cell['row'], $cell['column']);
        }

        foreach ([['meta.office', 0, 0, 1], ['meta.ppa_reference', 0, 0, 4], ['meta.lead_owner', 0, 2, 1], ['meta.date_submitted', 0, 2, 4]] as [$key, $table, $row, $column]) {
            $data[$key] = $this->cellText($tables, $table, $row, $column);
        }

        return $data;
    }

    /**
     * @param array<string, string> $values
     * @param array<string, string> $details
     */
    public function exportBytes(array $values, array $details, int $quarter): string
    {
        $path = $this->templatePath();
        $document = IOFactory::load($path);
        $tables = [];

        foreach ($document->getSections() as $section) {
            $this->collectTables($section, $tables);
        }
        $text = $this->tablesText($tables);
        $this->assertCompatibleDocument($text);

        foreach ($this->editableCells($text) as $key => $cell) {
            if (array_key_exists($key, $values)) {
                $this->setCellText($tables, $cell['table'], $cell['row'], $cell['column'], $values[$key]);
            }
        }

        $this->setCellText($tables, 0, 0, 1, $details['office'] ?? $text[0][0][1] ?? '');
        $this->setCellText($tables, 0, 0, 4, $details['ppa_reference'] ?? '');
        $this->setCellText($tables, 0, 1, 1, 'Quarter '.$quarter);
        $this->setCellText($tables, 0, 2, 1, $details['lead_owner'] ?? '');
        $this->setCellText($tables, 0, 2, 4, $details['date_submitted'] ?? '');

        $temporaryPath = tempnam(sys_get_temp_dir(), 'rmea-');
        if ($temporaryPath === false) {
            throw new RuntimeException('Unable to create a temporary RMEA document.');
        }

        try {
            IOFactory::createWriter($document, 'Word2007')->save($temporaryPath);
            $bytes = file_get_contents($temporaryPath);
            if ($bytes === false) {
                throw new RuntimeException('Unable to read the generated RMEA document.');
            }

            return $bytes;
        } finally {
            if (is_file($temporaryPath)) {
                unlink($temporaryPath);
            }
        }
    }

    /**
     * @return array<string, array{table: int, row: int, column: int, label: string, value: string, summary: string}>
     */
    public function records(array $values): array
    {
        $tables = $this->readTables($this->templatePath());
        $text = $this->tablesText($tables);
        $editable = $this->editableCells($text);
        $records = [];

        foreach ($this->definitions() as $sectionId => $section) {
            for ($rowIndex = $section['start']; $rowIndex <= $section['end']; $rowIndex++) {
                if (!$this->isRecordRow($sectionId, $section, $text, $rowIndex)) {
                    continue;
                }

                $cells = $text[$section['table']][$rowIndex] ?? [];
                $recordFields = [];
                foreach ($editable as $key => $cell) {
                    if ($cell['table'] !== $section['table'] || $cell['row'] !== $rowIndex) {
                        continue;
                    }

                    $column = $cell['column'];
                    $recordFields[$column] = [
                        'key' => $key,
                        'label' => $section['columns'][$column],
                        'value' => $values[$key] ?? $this->cellText($tables, $section['table'], $rowIndex, $column),
                    ];
                }

                $label = $this->recordLabel($sectionId, $rowIndex, $cells);
                $records[$sectionId][$rowIndex] = [
                    'row' => $rowIndex,
                    'label' => $label,
                    'summary' => $this->recordSummary($sectionId, $recordFields),
                    'fields' => $recordFields,
                    'template_cells' => $cells,
                ];
            }
        }

        return $records;
    }

    /**
     * @return array<string, array{table: int, row: int, column: int, label: string}>
     */
    public function editableCells(?array $text = null): array
    {
        $text ??= $this->tableText($this->templatePath());
        $editable = [];

        foreach ($this->definitions() as $sectionId => $section) {
            for ($rowIndex = $section['start']; $rowIndex <= $section['end']; $rowIndex++) {
                if (!$this->isRecordRow($sectionId, $section, $text, $rowIndex)) {
                    continue;
                }

                foreach ($section['columns'] as $column => $label) {
                    if ($sectionId === 'previous_issues' || $sectionId === 'action_plan' || $column !== 0) {
                        $key = $this->cellKey($section['table'], $rowIndex, $column);
                        $editable[$key] = [
                            'table' => $section['table'],
                            'row' => $rowIndex,
                            'column' => $column,
                            'label' => $label,
                        ];
                    }
                }
            }
        }

        return $editable;
    }

    /**
     * @return array<string, array{title: string, description: string, records: array<int, array<string, mixed>>}>
     */
    public function sections(array $values): array
    {
        $definitions = $this->definitions();
        $records = $this->records($values);
        $sections = [];

        foreach ($definitions as $key => $definition) {
            $sections[$key] = [
                'title' => $definition['title'],
                'description' => $definition['description'],
                'records' => $records[$key] ?? [],
            ];
        }

        return $sections;
    }

    public function cellKey(int $table, int $row, int $column): string
    {
        return "cell.{$table}.{$row}.{$column}";
    }

    private function assertCompatibleDocument(array $tables): void
    {
        if (count($tables) < 7
            || !isset($tables[0][0][0], $tables[2][0][0], $tables[3][0][0], $tables[4][0][0], $tables[5][0][0])
            || !Str::contains(Str::lower($tables[0][0][0]), 'division office')
            || !Str::contains(Str::lower(implode(' ', $tables[2][0])), 'target')
            || !Str::contains(Str::lower(implode(' ', $tables[3][0])), 'indicator')
            || !Str::contains(Str::lower(implode(' ', $tables[4][0])), 'bottleneck')
            || !Str::contains(Str::lower(implode(' ', $tables[5][0])), 'action')) {
            throw new RuntimeException('The uploaded file does not match the 2027 RMEA reporting template.');
        }
    }

    private function isRecordRow(string $sectionId, array $section, array $tables, int $row): bool
    {
        $cells = $tables[$section['table']][$row] ?? [];

        if ($sectionId === 'previous_issues') {
            return true;
        }

        if ($sectionId === 'action_plan') {
            return true;
        }

        $first = trim((string) ($cells[0] ?? ''));
        if ($first === '' || preg_match('/^[A-E]\s*[\.\)]/i', $first) === 1) {
            return false;
        }

        if ($sectionId === 'pap_performance') {
            return trim((string) ($cells[1] ?? '')) !== '';
        }

        return true;
    }

    private function recordLabel(string $section, int $row, array $cells): string
    {
        if ($section === 'previous_issues') {
            return 'Issue '.($row);
        }

        $label = trim((string) ($cells[0] ?? ''));
        if ($label === '') {
            return 'Additional priority action '.($row - 5);
        }

        if ($section === 'pap_performance') {
            return trim($label.' — '.(string) ($cells[1] ?? ''));
        }

        return $label;
    }

    private function recordSummary(string $section, array $fields): string
    {
        $column = match ($section) {
            'previous_issues' => 1,
            'pap_performance' => 8,
            'bemef_indicators' => 4,
            'bottlenecks' => 1,
            'action_plan' => 1,
            default => null,
        };

        return $column !== null ? (string) ($fields[$column]['value'] ?? '') : '';
    }

    private function collectTables(AbstractContainer $container, array &$tables): void
    {
        foreach ($container->getElements() as $element) {
            if ($element instanceof Table) {
                $tables[] = $element;
            }

            if ($element instanceof AbstractContainer) {
                $this->collectTables($element, $tables);
            }
        }
    }

    /**
     * @param array<int, Table> $tables
     * @return array<int, array<int, array<int, string>>>
     */
    private function tablesText(array $tables): array
    {
        $result = [];
        foreach ($tables as $tableIndex => $table) {
            foreach ($table->getRows() as $rowIndex => $row) {
                $result[$tableIndex][$rowIndex] = [];
                foreach ($row->getCells() as $column => $cell) {
                    $result[$tableIndex][$rowIndex][$column] = $this->elementText($cell);
                }
            }
        }

        return $result;
    }

    private function elementText(AbstractContainer $container): string
    {
        $text = '';
        foreach ($container->getElements() as $element) {
            if ($element instanceof Text) {
                $text .= $element->getText();
            } elseif ($element instanceof AbstractContainer) {
                $text .= $this->elementText($element);
            }
        }

        return html_entity_decode($text, ENT_QUOTES | ENT_XML1, 'UTF-8');
    }

    /**
     * @param array<int, Table> $tables
     */
    private function cellText(array $tables, int $tableIndex, int $rowIndex, int $column): string
    {
        $cell = $tables[$tableIndex]->getRows()[$rowIndex]->getCells()[$column];

        return $this->elementText($cell);
    }

    /**
     * @param array<int, Table> $tables
     */
    private function setCellText(array $tables, int $tableIndex, int $rowIndex, int $column, string $value): void
    {
        $cell = $tables[$tableIndex]->getRows()[$rowIndex]->getCells()[$column];
        foreach (array_keys($cell->getElements()) as $index) {
            $cell->removeElement($index);
        }
        $cell->addText($value, [], ['spaceAfter' => 0]);
    }
}
