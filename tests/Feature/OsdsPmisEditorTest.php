<?php

namespace Tests\Feature;

use App\Models\OsdsPmisDocument;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\TestCase;

class OsdsPmisEditorTest extends TestCase
{
    use RefreshDatabase;

    public function test_authorized_role_can_open_the_online_editor_and_download_the_official_template(): void
    {
        $cid = $this->user('cid');

        $this->actingAs($cid)
            ->get(route('osds.resources.pmis-wfp-osds'))
            ->assertOk()
            ->assertSee('Fill Up Form')
            ->assertSee('Upload and import')
            ->assertSee('Download blank template')
            ->assertSee('Download current draft');

        $this->actingAs($cid)
            ->get(route('osds.pmis.template'))
            ->assertOk()
            ->assertDownload('2027-PMIS-OSDS.xlsx');
    }

    public function test_the_online_draft_is_shared_with_authorized_users_in_the_same_division(): void
    {
        $cid = $this->user('cid');
        $sgod = $this->user('sgod');

        Livewire::actingAs($cid)
            ->test('osds-pmis-editor')
            ->set('officeCode', '06016')
            ->set('officeName', 'Shared Division Office')
            ->set('form.D', 'Updated Division Output')
            ->set('form.O', '3')
            ->set('form.P', '100.50')
            ->set('form.Q', '2')
            ->call('saveDraft')
            ->assertHasNoErrors()
            ->assertSee('Shared 2027 PMIS/WFP OSDS draft saved.');

        $this->assertDatabaseHas('osds_pmis_documents', [
            'school_division' => 'ELEMENTARY',
            'fiscal_year' => 2027,
        ]);

        Livewire::actingAs($sgod)
            ->test('osds-pmis-editor')
            ->assertSet('officeName', 'Shared Division Office')
            ->assertSet('form.D', 'Updated Division Output')
            ->assertSet('form.O', '3');

        $this->actingAs($sgod)
            ->get(route('osds.pmis.draft.download'))
            ->assertOk()
            ->assertDownload('2027-PMIS-OSDS-elementary.xlsx');
    }

    public function test_switching_template_lines_saves_the_line_being_edited(): void
    {
        $cid = $this->user('cid');

        Livewire::actingAs($cid)
            ->test('osds-pmis-editor')
            ->set('form.D', 'Saved before switching')
            ->call('selectRow', 15)
            ->assertSet('selectedRow', 15)
            ->assertSet('form.G', 'Approved conduct of DEDP review and adjustment')
            ->assertHasNoErrors();

        $document = OsdsPmisDocument::query()->firstOrFail();
        $this->assertSame('Saved before switching', $document->cell_data['D14']);
    }

    public function test_online_form_opens_in_a_modal_and_records_are_shown_in_a_table(): void
    {
        $cid = $this->user('cid');

        $component = Livewire::actingAs($cid)->test('osds-pmis-editor');

        $component->call('openPreview', 14)
            ->assertSet('showPreviewModal', true)
            ->assertSet('previewRow', 14)
            ->assertSee('Record Preview')
            ->call('closePreview')
            ->assertSet('showPreviewModal', false)
            ->call('openEditor', 14)
            ->assertSet('showEditorModal', true)
            ->set('form.D', 'Edited from modal')
            ->call('saveDraft')
            ->assertSet('showEditorModal', false)
            ->call('openPreview', 14)
            ->assertSee('Edited from modal');
    }

    public function test_drafts_are_isolated_between_divisions(): void
    {
        $elementary = User::factory()->create([
            'role' => 'cid',
            'is_superadmin' => false,
            'division_access' => ['ELEMENTARY'],
        ]);
        $juniorHigh = User::factory()->create([
            'role' => 'sgod',
            'is_superadmin' => false,
            'division_access' => ['JUNIOR_HIGH'],
        ]);

        Livewire::actingAs($elementary)
            ->test('osds-pmis-editor')
            ->set('officeName', 'Elementary Office')
            ->set('form.D', 'Elementary draft output')
            ->call('saveDraft')
            ->assertHasNoErrors();

        Livewire::actingAs($juniorHigh)
            ->test('osds-pmis-editor')
            ->assertSet('division', 'JUNIOR_HIGH')
            ->assertSet('form.D', fn (string $value): bool => trim($value) === 'Updated Division Education Development Plan')
            ->set('officeName', 'Junior High Office')
            ->set('form.D', 'Junior High draft output')
            ->call('saveDraft')
            ->assertHasNoErrors();

        $this->assertDatabaseCount('osds_pmis_documents', 2);
        $this->assertDatabaseHas('osds_pmis_documents', [
            'school_division' => 'ELEMENTARY',
            'fiscal_year' => 2027,
        ]);
        $this->assertDatabaseHas('osds_pmis_documents', [
            'school_division' => 'JUNIOR_HIGH',
            'fiscal_year' => 2027,
        ]);
    }

    public function test_online_edits_are_exported_into_the_official_workbook_without_losing_formulas_or_tabs(): void
    {
        $workbook = app(\App\Support\OsdsPmisWorkbook::class);
        $bytes = $workbook->exportBytes([
            'B3' => '06016',
            'B4' => 'Division Office Test',
            'B5' => '2027',
            'D14' => 'Online output',
            'G15' => 'Online activity',
            'O190' => '5',
            'P190' => '12.5',
        ]);
        $temporaryPath = tempnam(sys_get_temp_dir(), 'pmis-export-test-');
        file_put_contents($temporaryPath, $bytes);

        try {
            $spreadsheet = IOFactory::load($temporaryPath);
            $sheet = $spreadsheet->getSheetByName('Expenditure Form');

            $this->assertNotNull($sheet);
            $this->assertSame('06016', (string) $sheet->getCell('B3')->getValue());
            $this->assertSame('Division Office Test', $sheet->getCell('B4')->getValue());
            $this->assertSame('Online output', $sheet->getCell('D14')->getValue());
            $this->assertSame('Online activity', $sheet->getCell('G15')->getValue());
            $this->assertSame(5.0, $sheet->getCell('O190')->getValue());
            $this->assertSame('=O190*P190*Q190', $sheet->getCell('R190')->getValue());
            $this->assertNotNull($spreadsheet->getSheetByName('links'));
        } finally {
            @unlink($temporaryPath);
        }
    }

    public function test_upload_imports_values_and_keeps_a_downloadable_copy_of_the_uploaded_workbook(): void
    {
        Storage::fake('local');
        $cid = $this->user('cid');

        $temporaryPath = tempnam(sys_get_temp_dir(), 'pmis-test-');
        $spreadsheet = IOFactory::load(storage_path('forms/2027-PMIS-OSDS.xlsx'));
        $sheet = $spreadsheet->getSheetByName('Expenditure Form');
        $sheet->setCellValue('B4', 'Imported Division Office');
        $sheet->setCellValue('D14', 'Imported output');
        $writer = IOFactory::createWriter($spreadsheet, 'Xlsx');
        $writer->save($temporaryPath);
        $content = file_get_contents($temporaryPath);
        @unlink($temporaryPath);

        $this->assertIsString($content);

        Livewire::actingAs($cid)
            ->test('osds-pmis-editor')
            ->set('uploadedWorkbook', UploadedFile::fake()->createWithContent('2027-PMIS-OSDS-completed.xlsx', $content))
            ->call('importWorkbook')
            ->assertHasNoErrors()
            ->assertSee('Workbook imported. Its values are now in the shared online draft.');

        $document = OsdsPmisDocument::query()->firstOrFail();
        $this->assertSame('Imported Division Office', $document->cell_data['B4']);
        $this->assertSame('Imported output', $document->cell_data['D14']);
        $this->assertSame('2027-PMIS-OSDS-completed.xlsx', $document->uploaded_file_name);
        Storage::disk('local')->assertExists($document->uploaded_file_path);

        $this->actingAs($cid)
            ->get(route('osds.pmis.uploaded.download'))
            ->assertOk()
            ->assertDownload('2027-PMIS-OSDS-completed.xlsx');

        $this->actingAs($cid)
            ->get(route('osds.pmis.draft.download'))
            ->assertOk()
            ->assertDownload('2027-PMIS-OSDS-elementary.xlsx');
    }

    public function test_users_without_osds_cid_or_sgod_cannot_open_pmis_routes_or_editor(): void
    {
        $viewer = $this->user('viewer');

        $this->actingAs($viewer)
            ->get(route('osds.resources.pmis-wfp-osds'))
            ->assertNotFound();

        $this->actingAs($viewer)
            ->get(route('osds.pmis.template'))
            ->assertNotFound();

        Livewire::actingAs($viewer)
            ->test('osds-pmis-editor')
            ->assertNotFound();
    }

    private function user(string $role): User
    {
        return User::factory()->create([
            'role' => $role,
            'is_superadmin' => false,
        ]);
    }
}
