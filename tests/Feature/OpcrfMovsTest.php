<?php

namespace Tests\Feature;

use App\Livewire\OpcrfMovs;
use App\Models\OpcrfSubmission;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\Concerns\BuildsOpcrfWorkbooks;
use Tests\TestCase;

/**
 * "Your OPCRF submissions" table — the staff member's submission history.
 * MOVs tooling was removed from the staff flow: the table shows the
 * submissions and their review status, plus the download action for an
 * approved submission's official copy.
 */
class OpcrfMovsTest extends TestCase
{
    use BuildsOpcrfWorkbooks;
    use RefreshDatabase;

    private function staffUser(): User
    {
        return User::create([
            'name' => 'Staff Member',
            'username' => 'staff',
            'email' => 'staff@example.com',
            'password' => Hash::make('password123'),
            'is_superadmin' => false,
        ]);
    }

    private function otherStaffUser(): User
    {
        return User::create([
            'name' => 'Other Member',
            'username' => 'other',
            'email' => 'other@example.com',
            'password' => Hash::make('password123'),
            'is_superadmin' => false,
        ]);
    }

    private function superadmin(): User
    {
        return User::create([
            'name' => 'Admin User',
            'username' => 'adminuser',
            'email' => 'adminuser@example.com',
            'password' => Hash::make('password123'),
            'is_superadmin' => true,
        ]);
    }

    private function createSubmission(User $user): OpcrfSubmission
    {
        return OpcrfSubmission::create([
            'user_id' => $user->id,
            'employee_name' => 'Staff Member',
            'position' => 'Teacher I',
            'review_period' => 'January to December 2026',
            'division_office' => 'Schools Division Office',
            'objectives' => 'Objective 1',
            'accomplishments' => 'Accomplished objective 1',
            'self_rating' => 4.5,
            'remarks' => null,
            'opcrf_year' => \App\Support\OpcrfAccess::currentYear(),
            'submitted_at' => now()->subDay(),
        ]);
    }

    public function test_the_table_lists_the_users_submissions(): void
    {
        $user = $this->staffUser();
        $this->createSubmission($user);

        Livewire::actingAs($user)
            ->test(OpcrfMovs::class)
            ->assertSee('Your OPCRF submissions')
            ->assertSee('Teacher I')
            // MOVs tooling is gone from the staff flow entirely.
            ->assertDontSee('Upload your MOVs')
            ->assertDontSee('MOVs');
    }

    public function test_the_table_can_switch_between_submission_years(): void
    {
        $user = $this->staffUser();
        $submission2026 = $this->createSubmission($user);
        $submission2026->update(['opcrf_year' => 2026, 'review_period' => 'January to December 2026']);

        $submission2027 = $this->createSubmission($user);
        $submission2027->update(['opcrf_year' => 2027, 'review_period' => 'January to December 2027']);

        Livewire::actingAs($user)
            ->test(OpcrfMovs::class)
            ->call('selectYear', 2026)
            ->assertSee('January to December 2026')
            ->assertDontSee('January to December 2027')
            ->call('selectYear', 2027)
            ->assertSee('January to December 2027')
            ->assertDontSee('January to December 2026');
    }

    public function test_the_table_lists_only_the_users_own_submissions(): void
    {
        $user = $this->staffUser();
        $other = $this->otherStaffUser();
        $this->createSubmission($other);

        Livewire::actingAs($user)
            ->test(OpcrfMovs::class)
            ->assertDontSee('Teacher I');
    }

    public function test_the_school_head_can_view_superadmin_remarks_in_their_submitted_workbook(): void
    {
        Storage::fake('local');

        $user = $this->staffUser();
        $submission = $this->createSubmission($user);
        $workbookPath = $this->buildThreePartOpcrf();
        Storage::disk('local')->put(
            'opcrf-submissions/'.$user->id.'/reviewed.xlsx',
            file_get_contents($workbookPath)
        );
        $submission->update([
            'file_path' => 'opcrf-submissions/'.$user->id.'/reviewed.xlsx',
            'file_original_name' => 'OPCRF-TEMPLATE.xlsx',
            'reviewer_remarks' => [0 => [0 => 'Clarify the target measurement.']],
        ]);

        Livewire::actingAs($user)
            ->test(OpcrfMovs::class)
            ->assertSee('View OPCRF')
            ->call('openSubmission', $submission->id)
            ->assertSee('Your submitted OPCRF')
            ->assertSee('Superadmin Remarks')
            ->assertSee('Clarify the target measurement.');
    }

    public function test_a_school_head_cannot_open_another_users_submitted_workbook(): void
    {
        $user = $this->staffUser();
        $otherSubmission = $this->createSubmission($this->otherStaffUser());

        Livewire::actingAs($user)
            ->test(OpcrfMovs::class)
            ->call('openSubmission', $otherSubmission->id)
            ->assertNotFound();
    }

    public function test_a_submission_can_be_archived_and_restored_from_the_archived_list(): void
    {
        $user = $this->staffUser();
        $submission = $this->createSubmission($user);
        $submission->update(['status' => OpcrfSubmission::STATUS_RETURNED]);

        $component = Livewire::actingAs($user)
            ->test(OpcrfMovs::class)
            ->assertSee('Your OPCRF submissions')
            ->assertSee('Archive')
            ->call('openArchive', $submission->id)
            ->assertSee('Archive OPCRF submission?')
            ->assertSee('It will not be deleted');

        $component->call('confirmArchive')
            ->assertDontSee('Teacher I');
        $this->assertDatabaseHas('opcrf_submissions', [
            'id' => $submission->id,
            'user_id' => $user->id,
        ]);
        $this->assertNotNull($submission->fresh()->archived_at);

        $component->call('toggleArchived')
            ->assertSee('Your OPCRF submissions')
            ->assertSee('Archived OPCRF submissions')
            ->assertSee('January to December 2026')
            ->assertSee('Restore')
            ->assertSee('aria-modal="true"', false);

        $component->call('restoreArchive', $submission->id)
            ->assertSee('Archived OPCRF submissions')
            ->assertSee('No archived OPCRF submissions');
        $component->call('closeArchived')
            ->assertDontSee('Archived OPCRF submissions')
            ->assertSee('Your OPCRF submissions')
            ->assertSee('Teacher I');
        $this->assertNull($submission->fresh()->archived_at);
    }

    public function test_pending_submissions_cannot_be_archived(): void
    {
        $user = $this->staffUser();
        $submission = $this->createSubmission($user);

        Livewire::actingAs($user)
            ->test(OpcrfMovs::class)
            ->assertSee('Pending Review')
            ->assertDontSee('Archive this OPCRF submission')
            ->call('openArchive', $submission->id)
            ->assertNotFound();

        $this->assertNull($submission->fresh()->archived_at);
    }

    public function test_a_user_cannot_archive_another_users_submission(): void
    {
        $owner = $this->staffUser();
        $other = $this->otherStaffUser();
        $submission = $this->createSubmission($owner);

        Livewire::actingAs($other)
            ->test(OpcrfMovs::class)
            ->call('openArchive', $submission->id)
            ->assertNotFound();

        $this->assertNull($submission->fresh()->archived_at);

        $submission->update(['archived_at' => now()]);

        Livewire::actingAs($other)
            ->test(OpcrfMovs::class)
            ->call('restoreArchive', $submission->id)
            ->assertNotFound();

        $this->assertNotNull($submission->fresh()->archived_at);
    }

    public function test_an_approved_submission_offers_the_official_download(): void
    {
        Storage::fake('local');

        $user = $this->staffUser();
        $submission = $this->createSubmission($user);

        Storage::disk('local')->put('opcrf-submissions/approved.xlsx', 'approved-bytes');
        $submission->update([
            'file_path' => 'opcrf-submissions/approved.xlsx',
            'file_original_name' => 'OPCRF-TEMPLATE.xlsx',
        ]);
        $submission->markCompliant($this->superadmin());

        Livewire::actingAs($user)
            ->test(OpcrfMovs::class)
            ->assertSee('Approved')
            ->assertSee(route('opcrf.submission.download', $submission), false);
    }

    public function test_a_pending_submission_has_no_download_action(): void
    {
        $user = $this->staffUser();
        $submission = $this->createSubmission($user);

        Livewire::actingAs($user)
            ->test(OpcrfMovs::class)
            ->assertSee('Pending Review')
            ->assertDontSee(route('opcrf.submission.download', $submission), false);
    }

    public function test_owner_can_download_their_mov(): void
    {
        Storage::fake('local');

        $user = $this->staffUser();
        $submission = $this->createSubmission($user);
        $mov = $submission->movs()->create([
            'original_name' => 'proof.pdf',
            'stored_path' => 'opcrf-movs/'.$submission->id.'/stored-proof.pdf',
            'size_bytes' => 10,
        ]);
        Storage::disk('local')->put($mov->stored_path, 'pdf-bytes');

        $response = $this->actingAs($user)->get(route('opcrf.movs.download', $mov));

        $response->assertOk();
        $response->assertDownload('proof.pdf');
    }

    public function test_other_users_cannot_download_someone_elses_mov(): void
    {
        Storage::fake('local');

        $user = $this->staffUser();
        $other = $this->otherStaffUser();
        $submission = $this->createSubmission($other);
        $mov = $submission->movs()->create([
            'original_name' => 'secret.pdf',
            'stored_path' => 'opcrf-movs/'.$submission->id.'/secret.pdf',
            'size_bytes' => 10,
        ]);
        Storage::disk('local')->put($mov->stored_path, 'bytes');

        $this->actingAs($user)
            ->get(route('opcrf.movs.download', $mov))
            ->assertForbidden();
    }

    public function test_guests_are_redirected_to_login_for_mov_downloads(): void
    {
        Storage::fake('local');

        $submission = $this->createSubmission($this->staffUser());
        $mov = $submission->movs()->create([
            'original_name' => 'secret.pdf',
            'stored_path' => 'opcrf-movs/'.$submission->id.'/secret.pdf',
            'size_bytes' => 10,
        ]);
        Storage::disk('local')->put($mov->stored_path, 'bytes');

        // No actingAs — a real guest hits the auth middleware first.
        $this->get(route('opcrf.movs.download', $mov))
            ->assertRedirect(route('login'));
    }

    public function test_superadmins_have_no_submissions_table(): void
    {
        $admin = $this->superadmin();
        $this->createSubmission($this->staffUser());

        // Superadmins have their own review tooling; the staff table is
        // embedded only on staff pages.
        $this->actingAs($admin)
            ->get(route('home'))
            ->assertOk()
            ->assertDontSee('Your OPCRF submissions');
    }

    public function test_the_upload_refresh_event_brings_a_new_submission_into_the_table(): void
    {
        $user = $this->staffUser();

        $component = Livewire::actingAs($user)->test(OpcrfMovs::class);
        $component->assertDontSee('Teacher I');

        // The upload window confirms a submission and then fires this event.
        $this->createSubmission($user);
        $component->call('refreshSubmissions');

        $component->assertSee('Your OPCRF submissions')->assertSee('Teacher I');
    }

    public function test_the_table_reflects_a_superadmins_status_change_without_a_reload(): void
    {
        $user = $this->staffUser();
        $reviewer = $this->superadmin();
        $submission = $this->createSubmission($user);

        $component = Livewire::actingAs($user)->test(OpcrfMovs::class);
        $component->assertSee('Pending Review');

        // The reviewer routes the submission onward from their own session;
        // the same mounted component — what a poll cycle renders — shows
        // the new status without a reload.
        $submission->update([
            'status' => OpcrfSubmission::STATUS_FORWARDED,
            'assigned_to' => $reviewer->id,
        ]);
        $component->call('$refresh');

        $component->assertSee('Forwarded to Superadmin '.$reviewer->username);
    }
}
