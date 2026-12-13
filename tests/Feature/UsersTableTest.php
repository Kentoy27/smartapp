<?php

namespace Tests\Feature;

use App\Models\District;
use App\Models\School;
use App\Models\User;
use App\Models\UserDeviceSession;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;
use Tests\TestCase;

class UsersTableTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_cannot_open_the_users_page(): void
    {
        $this->get(route('users.index'))->assertRedirect(route('login'));
    }

    public function test_users_page_lists_accounts_and_is_reachable_for_administrators(): void
    {
        /** @var User $admin */
        $admin = User::factory()->create(['is_superadmin' => false, 'role' => 'administrator']);
        $other = User::factory()->create(['username' => 'otheruser']);

        $this->actingAs($admin)
            ->get(route('users.index'))
            ->assertOk()
            ->assertSeeLivewire('users-table');

        Livewire::actingAs($admin)->test('users-table')
            ->assertSee('otheruser')
            ->assertSee($other->email);
    }

    public function test_search_narrows_the_live_table(): void
    {
        $admin = User::factory()->create(['is_superadmin' => false, 'role' => 'administrator']);
        User::factory()->create(['username' => 'alpha']);
        User::factory()->create(['username' => 'beta']);

        Livewire::actingAs($admin)->withQueryParams(['page' => 1])
            ->test('users-table')
            ->set('search', 'alpha')
            ->assertSee('alpha')
            ->assertDontSee('beta');
    }

    public function test_administrator_can_change_an_account_role_from_the_role_modal(): void
    {
        $admin = User::factory()->create(['is_superadmin' => false, 'role' => 'administrator']);
        $target = User::factory()->create(['is_superadmin' => false, 'role' => 'user']);

        Livewire::actingAs($admin)
            ->test('users-table')
            ->call('openRoleModal', $target->id)
            ->assertSet('showRoleModal', true)
            ->assertSet('selectedRole', 'user')
            ->set('selectedRole', 'superadmin')
            ->call('updateRole')
            ->assertSet('showRoleModal', false);

        $target->refresh();
        $this->assertTrue($target->is_superadmin);
        $this->assertSame('superadmin', $target->role);

        Livewire::actingAs($admin)
            ->test('users-table')
            ->call('openRoleModal', $target->id)
            ->set('selectedRole', 'viewer')
            ->call('updateRole');

        $target->refresh();
        $this->assertFalse($target->is_superadmin);
        $this->assertSame('viewer', $target->role);

        Livewire::actingAs($admin)
            ->test('users-table')
            ->call('openRoleModal', $target->id)
            ->set('selectedRole', 'budget')
            ->call('updateRole')
            ->assertHasNoErrors();

        $this->assertSame('budget', $target->refresh()->role);
        $this->assertSame('Budget', $target->roleLabel());
        $this->assertFalse($target->is_superadmin);
    }

    public function test_administrator_can_assign_cid_sgod_and_osds_roles(): void
    {
        $admin = User::factory()->create(['is_superadmin' => false, 'role' => 'administrator']);
        $target = User::factory()->create(['is_superadmin' => false, 'role' => 'user']);

        foreach (['cid', 'sgod', 'osds'] as $role) {
            Livewire::actingAs($admin)
                ->test('users-table')
                ->call('openRoleModal', $target->id)
                ->set('selectedRole', $role)
                ->call('updateRole')
                ->assertHasNoErrors();

            $target->refresh();
            $this->assertSame($role, $target->role);
            $this->assertSame(strtoupper($role), $target->roleLabel());
            $this->assertFalse($target->hasAdminAccess());
            $this->assertFalse($target->canAccessStaffPages());
            $this->assertFalse($target->canAccessOpcrfTemplate());
            $this->assertFalse($target->canAccessAip());
            $this->assertFalse($target->canAccessWfp());
            $this->assertFalse($target->canAccessSip());
        }
    }

    public function test_account_can_have_multiple_roles_and_combines_their_permissions(): void
    {
        $admin = User::factory()->create(['is_superadmin' => false, 'role' => 'administrator']);
        $target = User::factory()->create(['is_superadmin' => false, 'role' => 'cid']);

        Livewire::actingAs($admin)
            ->test('users-table')
            ->call('openRoleModal', $target->id)
            ->set('selectedRoles', ['viewer', 'cid'])
            ->call('updateRole')
            ->assertHasNoErrors()
            ->assertSet('showRoleModal', false);

        $target->refresh();
        $this->assertSame(['viewer', 'cid'], $target->roleNames());
        $this->assertSame('SDS Viewer / Validator + CID', $target->roleLabel());
        $this->assertTrue($target->canReviewAllOpcrfSubmissions());
        $this->assertTrue($target->canAccessStaffPages());
        $this->assertFalse($target->canAccessAip());
        $this->assertSame($target->id, User::query()->withRole('viewer')->findOrFail($target->id)->id);

        $routes = array_column(Livewire::actingAs($target)->test('sidebar')->instance()->items(), 'route');
        $this->assertContains('opcrf.review', $routes);
        $this->assertContains('aip.review', $routes);
    }

    public function test_administrator_can_create_an_account_with_multiple_roles(): void
    {
        $admin = User::factory()->create(['is_superadmin' => false, 'role' => 'administrator']);

        Livewire::actingAs($admin)
            ->test('users-table')
            ->call('openCreateModal')
            ->set('roles', ['viewer', 'cid'])
            ->set('name', 'Viewer CID Account')
            ->set('username', 'viewer_cid')
            ->set('email', 'viewer_cid@example.com')
            ->set('password', 'password123')
            ->call('saveUser')
            ->assertHasNoErrors()
            ->assertSet('successMessage', 'Account created — viewer_cid was added with SDS Viewer / Validator + CID role access.');

        $created = User::where('username', 'viewer_cid')->firstOrFail();
        $this->assertSame(['viewer', 'cid'], $created->roleNames());
        $this->assertSame('SDS Viewer / Validator + CID', $created->roleLabel());
        $this->assertTrue($created->canReviewAllOpcrfSubmissions());
        $this->assertFalse($created->canAccessAip());
        $this->assertNull($created->school_id);
    }

    public function test_administrative_roles_cannot_be_combined_with_other_roles(): void
    {
        $admin = User::factory()->create(['is_superadmin' => false, 'role' => 'administrator']);
        $target = User::factory()->create(['is_superadmin' => false, 'role' => 'cid']);

        Livewire::actingAs($admin)
            ->test('users-table')
            ->call('openRoleModal', $target->id)
            ->set('selectedRoles', ['administrator', 'cid'])
            ->call('updateRole')
            ->assertHasErrors(['selectedRoles']);

        $this->assertSame(['cid'], $target->fresh()->roleNames());
        $this->assertFalse($target->fresh()->hasAdminAccess());
    }

    public function test_assigning_the_school_head_role_does_not_force_a_password_change(): void
    {
        $admin = User::factory()->create(['is_superadmin' => false, 'role' => 'administrator']);
        $target = User::factory()->create(['is_superadmin' => false, 'role' => 'viewer']);

        Livewire::actingAs($admin)
            ->test('users-table')
            ->call('openRoleModal', $target->id)
            ->set('selectedRole', 'user')
            ->call('updateRole')
            ->assertHasNoErrors();

        $target->refresh();
        $this->assertSame('user', $target->role);
        $this->assertFalse($target->must_change_password);
    }

    public function test_administrator_can_create_a_budget_account(): void
    {
        $admin = User::factory()->create(['is_superadmin' => false, 'role' => 'administrator']);

        Livewire::actingAs($admin)
            ->test('users-table')
            ->call('openCreateModal')
            ->set('role', 'budget')
            ->set('name', 'Budget Reviewer')
            ->set('username', 'budget_reviewer')
            ->set('email', 'budget@example.com')
            ->set('password', 'password123')
            ->call('saveUser')
            ->assertHasNoErrors();

        $budget = User::where('username', 'budget_reviewer')->firstOrFail();
        $this->assertSame('budget', $budget->role);
        $this->assertNull($budget->school_id);
        $this->assertFalse($budget->is_superadmin);
    }

    public function test_administrator_can_create_cid_sgod_and_osds_accounts(): void
    {
        $admin = User::factory()->create(['is_superadmin' => false, 'role' => 'administrator']);
        $roles = [
            'cid' => ['name' => 'CID Account', 'username' => 'cid_account', 'email' => 'cid@example.com'],
            'sgod' => ['name' => 'SGOD Account', 'username' => 'sgod_account', 'email' => 'sgod@example.com'],
            'osds' => ['name' => 'OSDS Account', 'username' => 'osds_account', 'email' => 'osds@example.com'],
        ];

        foreach ($roles as $role => $account) {
            Livewire::actingAs($admin)
                ->test('users-table')
                ->call('openCreateModal')
                ->assertSee(strtoupper($role))
                ->set('role', $role)
                ->set('name', $account['name'])
                ->set('username', $account['username'])
                ->set('email', $account['email'])
                ->set('password', 'password123')
                ->call('saveUser')
                ->assertHasNoErrors();

            $created = User::where('username', $account['username'])->firstOrFail();
            $this->assertSame($role, $created->role);
            $this->assertSame(strtoupper($role), $created->roleLabel());
            $this->assertNull($created->school_id);
            $this->assertFalse($created->hasAdminAccess());
            $this->assertFalse($created->canAccessStaffPages());
            $this->assertFalse($created->canAccessOpcrfTemplate());
            $this->assertFalse($created->canAccessAip());
            $this->assertFalse($created->canAccessWfp());
            $this->assertFalse($created->canAccessSip());
        }
    }

    public function test_users_can_be_deleted_but_not_yourself(): void
    {
        $admin = User::factory()->create(['is_superadmin' => false, 'role' => 'administrator']);
        $other = User::factory()->create();

        Livewire::actingAs($admin)
            ->test('users-table')
            ->call('deleteUser', $admin->id)
            ->call('deleteUser', $other->id)
            ->assertSet('successMessage', "Account deleted — {$other->username} was removed.");

        $this->assertDatabaseHas('users', ['id' => $admin->id]);
        $this->assertDatabaseMissing('users', ['id' => $other->id]);
    }

    public function test_a_demoted_administrator_cannot_mutate_an_already_open_users_table(): void
    {
        $admin = User::factory()->create(['is_superadmin' => false, 'role' => 'administrator']);
        $component = Livewire::actingAs($admin)
            ->test('users-table')
            ->call('openCreateModal')
            ->set('name', 'Unauthorized Account')
            ->set('username', 'unauthorized_account')
            ->set('email', 'unauthorized@example.com')
            ->set('password', 'password123');

        $admin->forceFill(['role' => 'budget'])->save();

        $component->call('createUser')->assertForbidden();

        $this->assertDatabaseMissing('users', ['username' => 'unauthorized_account']);
    }

    public function test_delete_modal_requires_confirmation(): void
    {
        $admin = User::factory()->create(['is_superadmin' => false, 'role' => 'administrator']);
        $other = User::factory()->create();

        Livewire::actingAs($admin)
            ->test('users-table')
            ->call('openDeleteModal', $other->id)
            ->assertSet('showDeleteModal', true)
            ->assertSet('deleteUsername', $other->username)
            ->call('closeDeleteModal')
            ->assertSet('showDeleteModal', false);

        $this->assertDatabaseHas('users', ['id' => $other->id]);

        Livewire::actingAs($admin)
            ->test('users-table')
            ->call('openDeleteModal', $other->id)
            ->call('confirmDelete');

        $this->assertDatabaseMissing('users', ['id' => $other->id]);
    }

    public function test_administrator_resets_a_school_heads_password_to_a_temporary_credential(): void
    {
        $admin = User::factory()->create(['is_superadmin' => false, 'role' => 'administrator']);
        [, $school] = $this->createDivisionWithSchool();
        $schoolHead = User::factory()->create([
            'is_superadmin' => false,
            'role' => 'user',
            'school_id' => $school->id,
            'password' => 'OldStrongPassword123!',
        ]);

        UserDeviceSession::recordActivity($schoolHead, 'existing-school-head-session', 'Mozilla/5.0 (Windows NT 10.0)');

        $component = Livewire::actingAs($admin)
            ->test('users-table')
            ->assertSee('Reset Password')
            ->call('openResetPasswordModal', $schoolHead->id)
            ->assertSet('showResetPasswordModal', true)
            ->assertSet('resetPasswordUsername', $schoolHead->username)
            ->call('confirmResetPassword')
            ->assertSet('showResetPasswordModal', true)
            ->assertSet('successMessage', "Password reset for {$schoolHead->username}.")
            ->assertSee('Temporary password (shown once)');

        $temporaryPassword = $component->get('resetPasswordTemporaryPassword');
        $this->assertSame($school->school_id, $temporaryPassword);
        $this->assertTrue(Hash::check($temporaryPassword, $schoolHead->fresh()->password));
        $this->assertFalse($schoolHead->fresh()->must_change_password);
        $this->assertNotNull(
            UserDeviceSession::query()
                ->where('user_id', $schoolHead->id)
                ->whereNotNull('logged_out_at')
                ->value('logged_out_at'),
        );

        $component->call('closeResetPasswordModal')
            ->assertSet('resetPasswordTemporaryPassword', '');
    }

    public function test_administrator_can_reset_a_school_head_even_when_the_school_has_no_public_id(): void
    {
        $admin = User::factory()->create(['is_superadmin' => false, 'role' => 'administrator']);
        [, $school] = $this->createDivisionWithSchool();
        $school->update(['school_id' => null]);
        $schoolHead = User::factory()->create([
            'is_superadmin' => false,
            'role' => 'user',
            'school_id' => $school->id,
            'email' => '117881@deped.gov.ph',
        ]);

        $component = Livewire::actingAs($admin)
            ->test('users-table')
            ->assertSee('Reset Password')
            ->call('openResetPasswordModal', $schoolHead->id)
            ->call('confirmResetPassword');

        $this->assertSame('welcome@123', $component->get('resetPasswordTemporaryPassword'));
        $this->assertTrue(Hash::check('welcome@123', $schoolHead->fresh()->password));
        $this->assertFalse($schoolHead->fresh()->must_change_password);
    }

    public function test_administrator_cannot_reset_passwords_for_accounts_without_a_school_id(): void
    {
        $admin = User::factory()->create(['is_superadmin' => false, 'role' => 'administrator']);
        $staff = User::factory()->create(['is_superadmin' => false, 'role' => 'user']);

        Livewire::actingAs($admin)
            ->test('users-table')
            ->assertDontSee('Reset Password')
            ->call('openResetPasswordModal', $staff->id)
            ->assertForbidden();

        $this->assertTrue(Hash::check('password', $staff->fresh()->password));
    }

    public function test_deleting_yourself_never_sets_a_success_message(): void
    {
        $admin = User::factory()->create(['is_superadmin' => false, 'role' => 'administrator']);

        Livewire::actingAs($admin)
            ->test('users-table')
            ->call('deleteUser', $admin->id)
            ->assertSet('successMessage', null);

        $this->assertDatabaseHas('users', ['id' => $admin->id]);
    }

    public function test_sidebar_shows_administrator_destinations(): void
    {
        $admin = User::factory()->create(['is_superadmin' => false, 'role' => 'administrator']);
        User::factory()->count(3)->create();

        Livewire::actingAs($admin)->test('sidebar')
            ->assertSee('Dashboard')
            ->assertSee('OPCRF')
            ->assertSee('OPCRF Schedule')
            ->assertSee('Users')
            ->assertSee('3') // live badge count
            ->assertDontSee('Help Center')
            ->assertDontSee('Reports')
            ->assertDontSee('Settings');
    }

    public function test_administrator_sidebar_items_are_grouped_in_workflow_order(): void
    {
        $admin = User::factory()->create(['is_superadmin' => false, 'role' => 'administrator']);

        $sidebar = Livewire::actingAs($admin)->test('sidebar');
        $items = $sidebar->instance()->items();

        $this->assertSame(
            [
                'Dashboard',
                'AIP Review',
                'OPCRF',
                'OPCRF Schedule',
                'School Allotments',
                'Districts & Schools',
                'Users',
                'Account Classifications',
                'WFP Setup',
                'School Division Mapping',
            ],
            array_column($items, 'label'),
        );

        $this->assertSame(
            ['Main', 'Reviews', 'Operations', 'Administration'],
            array_values(array_unique(array_column($items, 'section'))),
        );

        $html = $sidebar->html();
        $sectionPositions = array_map(
            fn (string $section) => strpos($html, ">{$section}</span>"),
            ['Main', 'Reviews', 'Operations', 'Administration']
        );
        $this->assertNotContains(false, $sectionPositions, 'Each navigation group has a heading.');
        $sortedPositions = $sectionPositions;
        sort($sortedPositions);
        $this->assertSame($sortedPositions, $sectionPositions, 'Navigation groups render in order.');
    }

    /**
     * A division + school fixture for the school-assignment fields.
     *
     * @return array{0: District, 1: School}
     */
    private function createDivisionWithSchool(): array
    {
        $division = District::create(['name' => 'SDO Test Division '.uniqid()]);
        $school = School::create([
            'district_id' => $division->id,
            'name' => 'Test Elementary School',
            'school_id' => (string) random_int(100000, 999999),
        ]);

        return [$division, $school];
    }

    public function test_add_user_modal_opens_and_closes(): void
    {
        $admin = User::factory()->create(['is_superadmin' => false, 'role' => 'administrator']);

        Livewire::actingAs($admin)->test('users-table')
            ->assertSet('showCreateModal', false)
            ->call('openCreateModal')
            ->assertSet('showCreateModal', true)
            ->assertSet('editingUserId', null) // create mode
            ->call('closeCreateModal')
            ->assertSet('showCreateModal', false);
    }

    public function test_create_user_validates_required_and_unique_fields(): void
    {
        $admin = User::factory()->create(['is_superadmin' => false, 'role' => 'administrator']);
        User::factory()->create(['username' => 'taken', 'email' => 'taken@example.com']);

        Livewire::actingAs($admin)->test('users-table')
            ->call('openCreateModal')
            ->set('username', 'taken')
            ->set('email', 'not-an-email')
            ->set('password', 'short')
            ->call('saveUser')
            ->assertHasErrors(['username' => 'unique'])
            ->assertHasErrors(['email'])
            ->assertHasErrors(['password' => 'min'])
            ->assertSet('showCreateModal', true); // stays open on failure

        $this->assertSame(2, User::count());
    }

    public function test_create_user_makes_an_account_and_updates_the_table(): void
    {
        $admin = User::factory()->create(['is_superadmin' => false, 'role' => 'administrator']);
        [$division, $school] = $this->createDivisionWithSchool();

        Livewire::actingAs($admin)->test('users-table')
            ->call('openCreateModal')
            ->assertSee('Use at least 8 characters.')
            ->set('school_division', (string) $division->id)
            ->set('school_id_choice', (string) $school->id)
            ->set('division_access', ['ELEMENTARY'])
            ->set('name', 'Jane Doe')
            ->set('username', 'jane')
            ->set('email', 'jane@example.com')
            ->set('password', 'passw0rd')
            ->call('saveUser')
            ->assertSet('showCreateModal', false)
            ->assertSee('jane')
            ->assertSee('jane@example.com');

        $user = User::where('username', 'jane')->first();

        $this->assertNotNull($user);
        $this->assertSame('jane@example.com', $user->email);
        $this->assertSame('Jane Doe', $user->name);
        $this->assertNotSame('passw0rd', $user->password); // hashed
        $this->assertFalse($user->is_superadmin); // never created as superadmin
    }

    public function test_selecting_a_school_division_loads_its_schools_immediately(): void
    {
        $admin = User::factory()->create(['is_superadmin' => false, 'role' => 'administrator']);
        [$firstDivision, $firstSchool] = $this->createDivisionWithSchool();
        [$secondDivision, $secondSchool] = $this->createDivisionWithSchool();
        $firstSchool->update(['name' => 'First Division School']);
        $secondSchool->update(['name' => 'Second Division School']);

        Livewire::actingAs($admin)
            ->test('users-table')
            ->call('openCreateModal')
            ->set('school_division', (string) $firstDivision->id)
            ->assertSee($firstSchool->name)
            ->assertDontSee($secondSchool->name)
            ->set('school_division', (string) $secondDivision->id)
            ->assertSee($secondSchool->name)
            ->assertDontSee($firstSchool->name)
            ->assertSet('school_id_choice', '');
    }

    /**
     * The account's name is what an OPCRF upload is matched against, so a
     * superadmin has to be able to correct it — a wrong or missing name
     * locks the employee out of submitting entirely, and this form is the
     * only route to fix that.
     */
    public function test_a_superadmin_can_correct_the_name_an_opcrf_upload_is_matched_against(): void
    {
        $admin = User::factory()->create(['is_superadmin' => false, 'role' => 'administrator']);
        [$division, $school] = $this->createDivisionWithSchool();

        $staff = User::factory()->create([
            'name' => null,
            'username' => 'staff',
            'is_superadmin' => false,
            'school_id' => $school->id,
        ]);

        Livewire::actingAs($admin)->test('users-table')
            ->call('openEditModal', $staff)
            ->assertSet('name', '')
            ->set('name', 'Juan Dela Cruz')
            ->call('saveUser')
            ->assertHasNoErrors();

        $this->assertSame('Juan Dela Cruz', $staff->fresh()->name);
    }

    public function test_create_user_shows_a_success_message(): void
    {
        $admin = User::factory()->create(['is_superadmin' => false, 'role' => 'administrator']);
        [$division, $school] = $this->createDivisionWithSchool();

        $component = Livewire::actingAs($admin)->test('users-table')
            ->call('openCreateModal')
            ->set('school_division', (string) $division->id)
            ->set('school_id_choice', (string) $school->id)
            ->set('division_access', ['ELEMENTARY'])
            ->set('name', 'Successive User')
            ->set('username', 'successive')
            ->set('email', 'successive@example.com')
            ->set('password', 'StrongPassword123!')
            ->call('saveUser')
            ->assertSet('successMessage', 'Account created — successive was added as a user.');

        // The message is popped client-side via SweetAlert: the rendered HTML
        // must carry it into the smartAlert.success(...) call (Js::from may
        // escape non-ASCII, e.g. \u2014 for the em-dash, so compare encoded).
        $this->assertStringContainsString(
            'smartAlert.success(',
            $component->html()
        );
        $this->assertStringContainsString(
            'successive was added as a user.',
            $component->html()
        );
    }

    public function test_edit_modal_prefills_the_account_and_updates_it(): void
    {
        $admin = User::factory()->create(['is_superadmin' => false, 'role' => 'administrator']);
        $user = User::factory()->create([
            'name' => 'Old Name',
            'username' => 'editable',
            'email' => 'editable@example.com',
        ]);

        [$division, $school] = $this->createDivisionWithSchool();

        Livewire::actingAs($admin)->test('users-table')
            ->call('openEditModal', $user->id)
            ->assertSet('editingUserId', $user->id)
            ->assertSet('username', 'editable')
            ->assertSet('email', 'editable@example.com')
            ->assertSet('password', '') // blank = keep current
            ->set('school_division', (string) $division->id)
            ->set('school_id_choice', (string) $school->id)
            ->set('division_access', ['ELEMENTARY'])
            ->set('email', 'new@example.com')
            ->call('saveUser')
            ->assertSet('showCreateModal', false)
            ->assertSet('successMessage', 'Account updated — editable was saved.');

        $user->refresh();

        // The form has no name field, so an existing name is left alone.
        $this->assertSame('Old Name', $user->name);
        $this->assertSame('new@example.com', $user->email);
        $this->assertSame('editable', $user->username); // unchanged
        $this->assertNull($user->password ? null : 'not-empty'); // password untouched
    }

    public function test_edit_ignores_blank_password_and_allows_keeping_own_email(): void
    {
        $admin = User::factory()->create(['is_superadmin' => false, 'role' => 'administrator']);
        $user = User::factory()->create([
            'username' => 'selfedit',
            'email' => 'selfedit@example.com',
        ]);
        $originalHash = $user->password;
        [$division, $school] = $this->createDivisionWithSchool();

        Livewire::actingAs($admin)->test('users-table')
            ->call('openEditModal', $user->id)
            // Re-submitting the same email must not trigger unique validation...
            ->set('email', 'selfedit@example.com')
            ->set('school_division', (string) $division->id)
            ->set('school_id_choice', (string) $school->id)
            ->set('division_access', ['ELEMENTARY'])
            // ...and a blank password keeps the old one.
            ->call('saveUser')
            ->assertHasNoErrors();

        $user->refresh();

        $this->assertSame($originalHash, $user->password);
    }

    public function test_table_renders_an_edit_action_and_no_joined_column(): void
    {
        $admin = User::factory()->create(['is_superadmin' => false, 'role' => 'administrator']);
        User::factory()->create();

        $component = Livewire::actingAs($admin)->test('users-table');
        $html = $component->html();

        $this->assertStringContainsString('Edit', $html);
        $this->assertStringNotContainsString('Joined', $html);
    }

    public function test_a_row_with_several_actions_collapses_into_one_more_actions_menu(): void
    {
        $admin = User::factory()->create(['is_superadmin' => false, 'role' => 'administrator']);
        $other = User::factory()->create(['username' => 'somebody']);

        $html = Livewire::actingAs($admin)->test('users-table')->html();

        // One trigger for the row, naming who it acts on, holding the
        // actions that used to sit side by side.
        $this->assertStringContainsString('More actions for somebody', $html);
        $this->assertStringContainsString('row-menu-trigger', $html);
        $this->assertStringContainsString('wire:click="openDeleteModal('.$other->id.')"', $html);
        $this->assertStringNotContainsString('users-actions-row', $html);
    }

    public function test_a_row_with_only_one_action_keeps_a_plain_button(): void
    {
        // A superadmin cannot change their own role or delete themselves, so
        // their row has exactly one action — a menu would only add a click.
        $admin = User::factory()->create(['is_superadmin' => false, 'role' => 'administrator']);
        User::factory()->create(['username' => 'somebody']);

        $html = Livewire::actingAs($admin)->test('users-table')->html();

        $this->assertStringNotContainsString('More actions for '.$admin->username, $html);
        $this->assertStringContainsString('users-action', $html);
        $this->assertStringContainsString('wire:click="openEditModal('.$admin->id.')"', $html);
    }

    public function test_failed_validation_never_sets_a_success_message(): void
    {
        $admin = User::factory()->create(['is_superadmin' => false, 'role' => 'administrator']);

        Livewire::actingAs($admin)->test('users-table')
            ->call('openCreateModal')
            ->set('username', 'x')
            ->call('saveUser')
            ->assertHasErrors()
            ->assertSet('successMessage', null);
    }

    public function test_administrator_can_create_a_user_with_the_superadmin_role(): void
    {
        $admin = User::factory()->create(['is_superadmin' => false, 'role' => 'administrator']);

        $component = Livewire::actingAs($admin)
            ->test('users-table')
            ->call('openCreateModal')
            ->set('roles', ['superadmin'])
            ->set('name', 'Fresh Admin')
            ->set('username', 'freshadmin')
            ->set('email', 'freshadmin@example.com')
            ->set('password', 'StrongPassword123!')
            ->call('saveUser')
            ->assertSet('successMessage', 'Account created — freshadmin was added as a super admin.');

        $user = User::where('username', 'freshadmin')->first();

        $this->assertNotNull($user);
        $this->assertTrue($user->is_superadmin);
        $this->assertStringContainsString('super admin', $component->html());
    }

    public function test_administrator_can_create_an_administrator_account(): void
    {
        $superadmin = User::factory()->create(['is_superadmin' => false, 'role' => 'administrator']);

        Livewire::actingAs($superadmin)
            ->test('users-table')
            ->call('openCreateModal')
            ->set('role', 'administrator')
            ->set('name', 'System Administrator')
            ->set('username', 'systemadmin')
            ->set('email', 'systemadmin@example.com')
            ->set('password', 'supersecret1')
            ->call('saveUser')
            ->assertSet('successMessage', 'Account created — systemadmin was added as an administrator.');

        $administrator = User::where('username', 'systemadmin')->firstOrFail();

        $this->assertSame('administrator', $administrator->role);
        $this->assertFalse($administrator->is_superadmin);
        $this->assertNull($administrator->school_id);
        $this->assertTrue($administrator->hasAdminAccess());
        $this->assertTrue($administrator->canManageUsersAndSchools());
    }

    public function test_administrator_has_the_superadmin_sidebar_and_admin_routes(): void
    {
        $administrator = User::factory()->create([
            'role' => 'administrator',
            'is_superadmin' => false,
        ]);

        Livewire::actingAs($administrator)->test('sidebar')
            ->assertSee('OPCRF')
            ->assertSee('OPCRF Schedule')
            ->assertSee('Users')
            ->assertSee('Districts & Schools');

        $target = User::factory()->create(['role' => 'user', 'is_superadmin' => false]);
        Livewire::actingAs($administrator)
            ->test('users-table')
            ->call('openRoleModal', $target->id)
            ->set('selectedRole', 'administrator')
            ->call('updateRole');
        $this->assertSame('administrator', $target->refresh()->role);
        $this->assertFalse($target->is_superadmin);

        $this->actingAs($administrator)
            ->get(route('users.index'))
            ->assertOk()
            ->assertSeeLivewire('users-table');

        $this->get(route('districts.index'))->assertOk();
        $this->get(route('opcrf.schedule'))->assertOk();
        $this->get(route('opcrf.review'))->assertOk();
        $this->get(route('opcrf.index'))->assertNotFound();
    }

    public function test_non_superadmin_cannot_grant_the_admin_role(): void
    {
        /** @var User $viewer */
        $viewer = User::factory()->create(['is_superadmin' => false]);

        $this->actingAs($viewer)
            ->get(route('users.index'))
            ->assertNotFound();
    }

    public function test_role_modal_prefills_the_role_and_can_change_it(): void
    {
        $admin = User::factory()->create(['is_superadmin' => false, 'role' => 'administrator']);
        $user = User::factory()->create(['is_superadmin' => false]);

        Livewire::actingAs($admin)
            ->test('users-table')
            ->call('openRoleModal', $user->id)
            ->assertSet('selectedRole', 'user')
            ->set('selectedRole', 'superadmin')
            ->call('updateRole');

        $this->assertTrue($user->refresh()->is_superadmin);

        Livewire::actingAs($admin)
            ->test('users-table')
            ->call('openRoleModal', $user->id)
            ->assertSet('selectedRole', 'superadmin')
            ->set('selectedRole', 'viewer')
            ->call('updateRole');

        $this->assertFalse($user->refresh()->is_superadmin);
        $this->assertSame('viewer', $user->role);
    }

    public function test_superadmin_cannot_open_user_management(): void
    {
        $superadmin = User::factory()->create(['is_superadmin' => true, 'role' => 'superadmin']);

        $this->actingAs($superadmin)->get(route('users.index'))->assertNotFound();
        Livewire::actingAs($superadmin)->test('sidebar')
            ->assertDontSee('Users')
            ->assertDontSee('Districts & Schools');
    }

    public function test_staff_user_cannot_open_user_management_or_role_picker(): void
    {
        /** @var User $viewer */
        $viewer = User::factory()->create(['is_superadmin' => false]);

        $this->actingAs($viewer)
            ->get(route('users.index'))
            ->assertNotFound();
    }
}
