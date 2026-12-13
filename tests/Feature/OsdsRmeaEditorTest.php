<?php

namespace Tests\Feature;

use App\Models\OsdsRmeaDocument;
use App\Models\User;
use App\Support\OsdsRmeaReport;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class OsdsRmeaEditorTest extends TestCase
{
    use RefreshDatabase;

    public function test_authorized_role_can_open_the_editor_and_download_the_official_template(): void
    {
        $cid = $this->user('cid');

        $this->actingAs($cid)
            ->get(route('osds.resources.rmea-quarterly-reporting-template'))
            ->assertOk()
            ->assertSee('Report details')
            ->assertSee('Part I')
            ->assertSee('Part V')
            ->assertSee('Fill Up Form')
            ->assertSee('Download current draft')
            ->assertSee('Upload and import');

        $this->actingAs($cid)
            ->get(route('osds.rmea.template'))
            ->assertOk()
            ->assertDownload('RMEA-Reporting-2027.docx');
    }

    public function test_online_entries_are_shared_within_a_division_but_isolated_by_quarter(): void
    {
        $cid = $this->user('cid');
        $sgod = $this->user('sgod');

        Livewire::actingAs($cid)
            ->test('osds-rmea-editor')
            ->call('openRecord', 'previous_issues', 1)
            ->call('startEditing')
            ->set('rowForm.0', 'Delayed procurement')
            ->set('rowForm.1', 'Ongoing')
            ->set('rowForm.2', 'Procurement documents are being finalized.')
            ->call('saveRecord')
            ->assertHasNoErrors()
            ->assertSee('RMEA report entry saved.');

        $this->assertDatabaseHas('osds_rmea_documents', [
            'school_division' => 'ELEMENTARY',
            'fiscal_year' => 2027,
            'quarter' => 1,
        ]);

        Livewire::actingAs($sgod)
            ->test('osds-rmea-editor')
            ->call('openRecord', 'previous_issues', 1)
            ->assertSet('rowForm.0', 'Delayed procurement')
            ->assertSet('rowForm.1', 'Ongoing');

        Livewire::actingAs($cid)
            ->test('osds-rmea-editor')
            ->set('quarter', 2)
            ->call('openRecord', 'previous_issues', 1)
            ->assertSet('rowForm.0', '');
    }

    public function test_generated_draft_preserves_the_template_and_exports_online_values(): void
    {
        $report = app(OsdsRmeaReport::class);
        $bytes = $report->exportBytes([
            $report->cellKey(1, 1, 0) => 'Procurement delay',
            $report->cellKey(1, 1, 1) => 'Ongoing',
            $report->cellKey(1, 1, 2) => 'Finalizing the documents.',
        ], [
            'office' => 'Schools Division Office - Elementary',
            'ppa_reference' => 'PPA-2027-01',
            'lead_owner' => 'Planning Unit',
            'date_submitted' => '15 April 2027',
        ], 2);

        $temporaryPath = tempnam(sys_get_temp_dir(), 'rmea-test-');
        $this->assertNotFalse($temporaryPath);
        $docxPath = $temporaryPath.'.docx';
        rename($temporaryPath, $docxPath);

        try {
            file_put_contents($docxPath, $bytes);
            $tables = $report->tableText($docxPath);

            $this->assertSame('Procurement delay', $tables[1][1][0]);
            $this->assertSame('Ongoing', $tables[1][1][1]);
            $this->assertSame('Quarter 2', $tables[0][1][1]);
            $this->assertSame('PPA-2027-01', $tables[0][0][4]);
            $this->assertSame('15 April 2027', $tables[0][2][4]);
            $this->assertNotEmpty($tables[2][0][0]);
            $this->assertCount(7, $tables);
        } finally {
            if (is_file($docxPath)) {
                unlink($docxPath);
            }
        }
    }

    public function test_upload_imports_values_and_keeps_the_uploaded_original_downloadable(): void
    {
        Storage::fake('local');
        $user = $this->user('cid');
        $report = app(OsdsRmeaReport::class);
        $bytes = $report->exportBytes([
            $report->cellKey(1, 1, 0) => 'Uploaded concern',
            $report->cellKey(1, 1, 1) => 'Resolved',
            $report->cellKey(1, 1, 2) => 'Completed the corrective action.',
        ], [], 1);
        $file = UploadedFile::fake()->createWithContent('completed-rmea.docx', $bytes);

        Livewire::actingAs($user)
            ->test('osds-rmea-editor')
            ->set('completedReport', $file)
            ->call('uploadCompletedReport')
            ->assertHasNoErrors()
            ->assertSee('The uploaded report was imported into the online draft.')
            ->assertSee('Uploaded concern');

        $document = OsdsRmeaDocument::query()->firstOrFail();
        $this->assertSame(
            'Uploaded concern',
            $document->cell_data[$report->cellKey(1, 1, 0)],
        );
        Storage::disk('local')->assertExists($document->uploaded_file_path);

        $this->actingAs($user)
            ->get(route('osds.rmea.uploaded.download'))
            ->assertOk()
            ->assertDownload('completed-rmea.docx');
    }

    public function test_non_resource_accounts_cannot_open_or_download_rmea_documents(): void
    {
        $viewer = $this->user('viewer');

        $this->actingAs($viewer)
            ->get(route('osds.resources.rmea-quarterly-reporting-template'))
            ->assertNotFound();

        $this->actingAs($viewer)
            ->get(route('osds.rmea.draft.download'))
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
