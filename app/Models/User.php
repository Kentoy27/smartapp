<?php

namespace App\Models;

use App\Support\SchoolDivision;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\ResponseHeaderBag;

class User extends Authenticatable
{
    use HasFactory, Notifiable;

    protected $fillable = [
        'name',
        'position',
        'role',
        'username',
        'email',
        'password',
        'is_superadmin',
        'google_id',
        'school_id',
        'school_level',
        'school_sublevel',
        'division_access',
    ];

    protected $hidden = [
        'password',
        'remember_token',
    ];

    protected $casts = [
        'password' => 'hashed',
        'is_superadmin' => 'boolean',
        'must_change_password' => 'boolean',
        'signature_size' => 'integer',
        'signature_uploaded_at' => 'datetime',
        'signature_updated_at' => 'datetime',
        'division_access' => 'array',
    ];

    /**
     * Additional role assignments that contribute permissions to this
     * account. `users.role` remains the primary role for compatibility.
     */
    public function assignedRoles(): HasMany
    {
        return $this->hasMany(UserRole::class)->orderBy('id');
    }

    /**
     * Roles assigned to this account, with a legacy fallback for rows that
     * predate the role-assignment table or are written outside the UI.
     *
     * @return array<int, string>
     */
    public function roleNames(): array
    {
        $this->loadMissing('assignedRoles');
        $roles = $this->assignedRoles->pluck('role')->all();

        if ($roles === []) {
            $roles[] = $this->is_superadmin ? 'superadmin' : ((string) ($this->role ?: 'user'));
        }

        return array_values(array_unique(array_map('strval', $roles)));
    }

    public function hasRole(string $role): bool
    {
        return in_array($role, $this->roleNames(), true);
    }

    /**
     * Query users that carry a role, including legacy rows whose role has
     * not yet been copied into the assignment table.
     */
    public function scopeWithRole(Builder $query, string $role): Builder
    {
        return $query->where(function (Builder $users) use ($role): void {
            $users->whereHas('assignedRoles', fn (Builder $roles) => $roles->where('role', $role))
                ->orWhere(function (Builder $legacy) use ($role): void {
                    $legacy->where('role', $role)
                        ->whereDoesntHave('assignedRoles');
                });
        });
    }

    /**
     * Replace an account's role assignments after the caller validates them.
     *
     * @param array<int, string> $roles
     */
    public function syncRoles(array $roles): void
    {
        $roles = array_values(array_unique(array_map('strval', $roles)));

        if ($roles === []) {
            throw new \InvalidArgumentException('An account must have at least one role.');
        }

        DB::transaction(function () use ($roles): void {
            $this->assignedRoles()->delete();

            foreach ($roles as $role) {
                $this->assignedRoles()->create(['role' => $role]);
            }
        });
        $this->unsetRelation('assignedRoles');
    }

    /**
     * The school this account belongs to (District → School → User) —
     * null for superadmins and accounts created before a school was
     * assigned. This is the account's ONE base school (the School Head's own
     * school; the Bookkeeper's station); the schools it may READ are the
     * assignedSchools() list.
     */
    public function school(): BelongsTo
    {
        return $this->belongsTo(School::class);
    }

    /**
     * The schools this account is assigned to — the Bookkeeper's readable
     * roster. `users.school_id` (the base school) is always seeded into it
     * when a school-attached account is created, and the assignment list is
     * what User::canAccessSchool() consults.
     *
     * @return BelongsToMany<School, $this>
     */
    public function assignedSchools(): BelongsToMany
    {
        return $this->belongsToMany(School::class, 'user_school_assignments')->withTimestamps();
    }

    /**
     * The districts this account is assigned to — the PSDS's monitoring
     * reach. District membership is the whole rule: every school currently
     * in an assigned district is in reach (see User::canAccessDistrict()),
     * so a school transferred to another district follows its current
     * district automatically and nothing per school is ever assigned.
     *
     * @return BelongsToMany<District, $this>
     */
    public function assignedDistricts(): BelongsToMany
    {
        return $this->belongsToMany(District::class, 'user_district_assignments')->withTimestamps();
    }

    /**
     * An account created with a school is assigned to it from the start:
     * `users.school_id` records where the account is based, and the
     * assignment list records what it may read — a freshly created
     * Bookkeeper must never begin with a school it cannot open. The
     * migration backfills the same rule for accounts that predate the list.
     */
    protected static function booted(): void
    {
        static::created(function (User $user): void {
            $user->syncRoles([
                $user->is_superadmin ? 'superadmin' : ((string) ($user->role ?: 'user')),
            ]);

            if ($user->school_id !== null) {
                $user->assignedSchools()->syncWithoutDetaching([(int) $user->school_id]);
            }
        });

        static::updated(function (User $user): void {
            if ($user->wasChanged('role') || $user->wasChanged('is_superadmin')) {
                $user->syncRoles([
                    $user->is_superadmin ? 'superadmin' : ((string) ($user->role ?: 'user')),
                ]);
            }
        });
    }

    /**
     * Whether this account has access to administrative workflows.
     */
    public function hasAdminAccess(): bool
    {
        return $this->is_superadmin || $this->hasRole('administrator');
    }

    public function requiresPasswordChange(): bool
    {
        return $this->must_change_password && ! $this->hasRole('viewer');
    }

    public function isBudgetRole(): bool
    {
        return ! $this->is_superadmin && $this->hasRole('budget');
    }

    /**
     * Whether this account is a Bookkeeper — the role that checks the
     * correctness of the schools' account titles and codes.
     *
     * The Bookkeeper works the Budget office-style checking pages (Monthly
     * Expenditure and Per Line Item Expenditure — see
     * {@see canCheckLineItems()}), narrowed to the schools on its own
     * assignment list ({@see assignedSchoolIds()}), never writes a school's
     * plan, and signs the annual report's "Checked as to the Correctness of
     * Account Titles and Codes" block.
     */
    public function isBookkeeperRole(): bool
    {
        return ! $this->is_superadmin && $this->hasRole('bookkeeper');
    }

    /**
     * Whether this account is a PSDS (Public Schools District Supervisor) —
     * the strictly view-only monitoring role.
     *
     * A PSDS monitors AIP, OPCRF, WFP and school-head MOV progress for schools
     * in assigned districts ({@see assignedDistrictIds()}). MOV files are
     * read-only; the role cannot author, upload, review, approve or manage
     * accounts. Its only workspace is School Submission Monitoring.
     */
    public function isPsdsRole(): bool
    {
        return ! $this->is_superadmin && $this->hasRole('psds');
    }

    /**
     * Whether this account oversees every school division rather than being
     * tied to one school's work. The administrative side, the Budget office
     * and the SDS Viewer all read the district-wide financial pages; the
     * School Head and the Bookkeeper are bound to the divisions of their own
     * school.
     */
    public function isDivisionOverseer(): bool
    {
        return $this->hasAdminAccess()
            || $this->isBudgetRole()
            || (! $this->is_superadmin && $this->hasRole('viewer'));
    }

    /** The school level assigned to this account ("ELEMENTARY" / "HIGH_SCHOOL"). */
    public function schoolLevel(): string
    {
        $level = (string) ($this->school_level ?? '');

        return SchoolDivision::isValidLevel($level) ? $level : SchoolDivision::LEVEL_ELEMENTARY;
    }

    /** The school sublevel assigned to this account ("NONE" / "JUNIOR_HIGH" / "SENIOR_HIGH"). */
    public function schoolSublevel(): string
    {
        $sublevel = (string) ($this->school_sublevel ?? '');

        return SchoolDivision::isValidSublevel($sublevel) ? $sublevel : SchoolDivision::SUBLEVEL_NONE;
    }

    /**
     * Every division this account may read.
     *
     * Overseers are division-wide by definition. A school account is limited
     * to what its classification and explicit access list authorize — never
     * to what a request payload claims.
     *
     * @return array<int, string>
     */
    public function authorizedDivisions(): array
    {
        if ($this->isDivisionOverseer()) {
            return SchoolDivision::all();
        }

        $configured = $this->schoolAvailableDivisions();
        $assigned = SchoolDivision::validAccessList($this->division_access);

        // Rows written before the explicit access list existed carry only a
        // classification; read it the same way the old model did.
        if ($assigned === []) {
            $assigned = SchoolDivision::authorizedFor(
                $this->schoolLevel(),
                $this->schoolSublevel(),
                null,
            );
        }

        $allowed = array_values(array_intersect($configured, $assigned));

        if ($allowed !== []) {
            return $allowed;
        }

        // A malformed list — or a division the school has since stopped
        // offering — must never widen access. The school's first division is
        // the narrowest useful fallback.
        return $configured !== [] ? [$configured[0]] : [SchoolDivision::ELEMENTARY];
    }

    /**
     * The divisions the account's school offers.
     *
     * @return array<int, string>
     */
    private function schoolAvailableDivisions(): array
    {
        if ($this->school_id === null) {
            return SchoolDivision::all();
        }

        $school = $this->relationLoaded('school')
            ? $this->school
            : $this->school()->with('divisionSettings')->first();

        return $school?->availableDivisions() ?? SchoolDivision::all();
    }

    /** The division this account acts in when it has not switched. */
    public function defaultDivision(): string
    {
        if ($this->isDivisionOverseer()) {
            return SchoolDivision::ELEMENTARY;
        }

        $authorized = $this->authorizedDivisions();
        $sublevel = $this->schoolSublevel();

        if (in_array($sublevel, $authorized, true)) {
            return $sublevel;
        }

        $assigned = array_values(array_intersect(
            SchoolDivision::validAccessList($this->division_access),
            $authorized,
        ));

        return $assigned[0] ?? ($authorized[0] ?? SchoolDivision::ELEMENTARY);
    }

    /** Whether this account may read records belonging to the division. */
    public function canAccessDivision(?string $division): bool
    {
        return is_string($division) && in_array($division, $this->authorizedDivisions(), true);
    }

    /**
     * The division the account is currently working in: the session's choice
     * when it is still authorized, otherwise the account's default. The
     * session is only a preference — the authorization check is re-run on
     * every read, so a revoked division is never honoured.
     */
    public function activeDivision(): string
    {
        $selected = session('active_school_division');

        if (is_string($selected) && $this->canAccessDivision($selected)) {
            return $selected;
        }

        return $this->defaultDivision();
    }

    /** Whether this account can choose among multiple financial divisions. */
    public function canSwitchDivision(): bool
    {
        return count($this->authorizedDivisions()) > 1;
    }

    /** The readable name of the division the account is working in. */
    public function activeDivisionLabel(): string
    {
        return SchoolDivision::label($this->activeDivision());
    }

    /** Whether this account may review submitted AIP plans. */
    public function canReviewAip(): bool
    {
        return $this->hasAdminAccess()
            || $this->isBudgetRole()
            || $this->canReviewAllOpcrfSubmissions();
    }

    /** Whether this account may read and download submitted WFP workbooks. */
    public function canReviewWfp(): bool
    {
        return $this->hasAdminAccess()
            || $this->isBudgetRole()
            || (! $this->is_superadmin && $this->hasRole('viewer'));
    }

    /** Whether this account may view submitted OPCRFs across School Heads. */
    public function canReviewAllOpcrfSubmissions(): bool
    {
        return ! $this->is_superadmin && $this->hasRole('viewer');
    }

    /** Whether this account may download its own OPCRF template. */
    public function canAccessOpcrfTemplate(): bool
    {
        return ! $this->is_superadmin
            && $this->hasRole('user');
    }

    /** Whether this account may view the OPCRF parts and schedule page. */
    public function canViewOpcrfParts(): bool
    {
        return $this->canAccessOpcrfTemplate()
            || (! $this->is_superadmin && $this->hasRole('viewer'));
    }

    /**
     * Whether this account may set the school allotment budgets the School
     * Heads consume through their Monthly Expenditure Matrices.
     *
     * Setting the ceiling is the Budget office's job (the Budget role); the
     * administrative side that oversees the schools may also set it. It is
     * never the School Head's own call — the SH reads the ceiling on their
     * own report, they do not write it.
     */
    public function canManageAllotments(): bool
    {
        return $this->isBudgetRole() || $this->hasAdminAccess();
    }

    /**
     * Whether this account may certify that a school's allotment is available.
     *
     * The certification is the Budget Officer's statement on the School
     * Head's report, so it belongs to the Budget role alone. The
     * administrative side may set the ceiling but does not sign for the
     * Budget office; it still sees the certification status on the page.
     */
    public function canCertifyAllotments(): bool
    {
        return $this->isBudgetRole();
    }

    /**
     * Whether this account may read the per-line expenditure items the
     * schools encode in their Monthly Expenditure Matrices, school by
     * school, and each school's annual MOOE allotment report.
     *
     * Checking the lines — their account titles, codes and amounts — is the
     * Budget office's work, and the school Bookkeeper's: both work the same
     * read-only pages (Monthly Expenditure and Per Line Item Expenditure).
     * The Budget office's reach is the whole division; the Bookkeeper's is
     * the schools on its assignment list ({@see canAccessSchool()}). The
     * School Head owns the lines and never checks their own entry, so
     * neither is the SH's.
     */
    public function canCheckLineItems(): bool
    {
        return $this->isBudgetRole() || $this->isBookkeeperRole();
    }

    /** Whether this account may manage accounts and school organization. */
    public function canManageUsersAndSchools(): bool
    {
        return $this->hasRole('administrator') && ! $this->is_superadmin;
    }

    public function roleLabel(): string
    {
        if ($this->is_superadmin || $this->role === 'superadmin') {
            return 'Super Admin';
        }

        return implode(' + ', array_map(
            fn (string $role): string => self::roleDisplayName($role),
            $this->roleNames(),
        ));
    }

    public static function roleDisplayName(string $role): string
    {
        return match ($role) {
            'superadmin' => 'Super Admin',
            'administrator' => 'Administrator',
            'bookkeeper' => 'Bookkeeper',
            'budget' => 'Budget',
            'psds' => 'PSDS',
            'cid' => 'CID',
            'sgod' => 'SGOD',
            'osds' => 'OSDS',
            'viewer' => 'SDS Viewer / Validator',
            default => 'SH',
        };
    }

    /**
     * Whether this account may access the School Head's Work and Financial
     * Plan authoring workspace. Budget and Bookkeeper have separate
     * read-only sign-off access through {@see canViewWfpSignoffs()}.
     */
    public function canAccessWfp(): bool
    {
        return ! $this->is_superadmin && $this->hasRole('user');
    }

    /**
     * Whether this account may open the read-only WFP sign-off surfaces.
     * The School Head reads their own work, the Budget and Bookkeeper roles
     * read their division/school-assigned reports, and the approving official
     * reads submitted plans. This does not grant any write permission.
     */
    public function canViewWfpSignoffs(): bool
    {
        return $this->canAccessWfp()
            || $this->canCheckLineItems()
            || $this->canApproveWfp();
    }

    /**
     * Whether this account may author the WFP work: edit matrices, generate
     * and download workbooks, upload completed plans. WFP is written by the
     * School Head (SH) role alone — the one account that owns a school's
     * plan.
     */
    public function canManageWfp(): bool
    {
        return ! $this->is_superadmin && $this->hasRole('user');
    }

    /**
     * Whether this account may give the WFP its final approval — or return it
     * for revision. That is the Superadmin alone: the administrative role
     * reads the school's work, but does not stand in for the Schools Division
     * Superintendent's sign-off.
     */
    public function canApproveWfp(): bool
    {
        return (bool) $this->is_superadmin;
    }

    /**
     * Whether this account may sign the report's "Checked as to the
     * Correctness of Account Titles and Codes" block.
     *
     * The check is the Bookkeeper's statement about the lines' account
     * titles and codes, so it belongs to the Bookkeeper role alone. The
     * School Head whose lines are checked never signs for the checking, and
     * the administrative side reads the status but does not stand for the
     * Bookkeeper's office.
     */
    public function canCheckWfpReport(): bool
    {
        return $this->isBookkeeperRole();
    }

    /**
     * The ids of the schools this account is assigned to, in assignment
     * order.
     *
     * @return array<int, int>
     */
    public function assignedSchoolIds(): array
    {
        return $this->assignedSchools()
            ->orderBy('user_school_assignments.id')
            ->pluck('schools.id')
            ->map(fn ($id): int => (int) $id)
            ->all();
    }

    /**
     * The ids of the schools this account may read on the school-scoped
     * financial pages, or null when the account is not school-restricted.
     *
     * The Bookkeeper is bound to its assigned schools; every other role's
     * reach is governed elsewhere (the Budget office and the administrative
     * side are division-wide, the School Head is fixed to their own school by
     * the WFP gates), so null means "no extra narrowing here" rather than
     * "every school".
     *
     * @return array<int, int>|null
     */
    public function visibleSchoolIds(): ?array
    {
        return $this->isBookkeeperRole() ? $this->assignedSchoolIds() : null;
    }

    /**
     * Whether this account may read a school's records on the school-scoped
     * pages — Monthly Expenditure, Per Line Item Expenditure, their exports
     * and the report's correctness check.
     *
     * For the Bookkeeper the answer is membership in the assignment list,
     * never a request payload: an unassigned school is refused even when its
     * id is crafted into a URL or a Livewire call, and removing an assignment
     * revokes the access on the next request. Every other role passes here —
     * their scoping is enforced by their own gates — so callers must still
     * apply the role gate (canCheckLineItems() etc.) first.
     */
    public function canAccessSchool(?int $schoolId): bool
    {
        if ($schoolId === null) {
            return false;
        }

        if (! $this->isBookkeeperRole()) {
            return true;
        }

        return in_array($schoolId, $this->assignedSchoolIds(), true);
    }

    /**
     * Replace this account's assignment list in one transaction — the list is
     * saved whole, so a failure never leaves it partially written. Only real
     * schools are attached (a crafted payload must not reach the pivot), and
     * duplicates collapse to one row.
     *
     * @param  array<int, mixed>  $schoolIds
     */
    public function syncAssignedSchools(array $schoolIds): void
    {
        $ids = array_values(array_unique(array_map(intval(...), $schoolIds)));

        $valid = $ids === []
            ? []
            : School::query()->whereIn('id', $ids)->pluck('id')->map(fn ($id): int => (int) $id)->all();

        DB::transaction(function () use ($valid): void {
            $this->assignedSchools()->sync($valid);
        });
    }

    /**
     * The ids of the districts this account is assigned to, in assignment
     * order.
     *
     * Never memoized: the list is read fresh from the pivot on every call,
     * so an administrator's change takes effect on the next request rather
     * than at the next login.
     *
     * @return array<int, int>
     */
    public function assignedDistrictIds(): array
    {
        return $this->assignedDistricts()
            ->orderBy('user_district_assignments.id')
            ->pluck('districts.id')
            ->map(fn ($id): int => (int) $id)
            ->all();
    }

    /**
     * Whether this account may read a district's schools on the monitoring
     * pages.
     *
     * For the PSDS the answer is membership in the assignment list, never a
     * request payload: an unassigned district is refused even when its id is
     * crafted into a URL or a Livewire call, and removing an assignment
     * revokes the access on the next request. Every other role passes here —
     * their scoping is enforced by their own gates — so callers must still
     * apply the role gate (isPsdsRole()) first.
     */
    public function canAccessDistrict(?int $districtId): bool
    {
        if ($districtId === null) {
            return false;
        }

        if (! $this->isPsdsRole()) {
            return true;
        }

        return in_array($districtId, $this->assignedDistrictIds(), true);
    }

    /**
     * Whether this account may read a school on the PSDS monitoring pages.
     *
     * A school is in reach while it sits in one of the account's assigned
     * districts. The school's current `district_id` is read here, never a
     * district id supplied by the request, so a crafted id cannot open a
     * school outside the assignment list. The role is part of the answer: a
     * non-PSDS account has no monitoring reach at all.
     */
    public function canMonitorSchool(?int $schoolId): bool
    {
        if ($schoolId === null || ! $this->isPsdsRole()) {
            return false;
        }

        return School::query()
            ->whereKey($schoolId)
            ->whereIn('district_id', $this->assignedDistrictIds())
            ->exists();
    }

    /**
     * Replace this account's district assignment list in one transaction —
     * the list is saved whole, so a failure never leaves it partially
     * written. Only real districts are attached (a crafted payload must not
     * reach the pivot), and duplicates collapse to one row.
     *
     * @param  array<int, mixed>  $districtIds
     */
    public function syncAssignedDistricts(array $districtIds): void
    {
        $ids = array_values(array_unique(array_map(intval(...), $districtIds)));

        $valid = $ids === []
            ? []
            : District::query()->whereIn('id', $ids)->pluck('id')->map(fn ($id): int => (int) $id)->all();

        DB::transaction(function () use ($valid): void {
            $this->assignedDistricts()->sync($valid);
        });
    }

    /**
     * Whether this account uses the staff-facing school pages (OPCRF, MOV).
     *
     * Only School Heads and SDS Viewers have defined access to these pages.
     * Other roles, including newly added roles without an access policy,
     * remain denied until their permissions are specified.
     */
    public function canAccessStaffPages(): bool
    {
        return ! $this->is_superadmin
            && ($this->hasRole('user') || $this->hasRole('viewer'));
    }

    /**
     * Whether this account may author an Annual Implementation Plan (AIP).
     *
     * An AIP belongs to a school, so its author is the School Head (SH) —
     * the same role that owns the WFP and the Monthly Expenditure Matrix.
     * Administrative accounts review AIPs (hasAdminAccess()), they do not
     * author them, so they are excluded here.
     */
    public function canAccessAip(): bool
    {
        return ! $this->is_superadmin && $this->hasRole('user');
    }

    /**
     * Whether this account may view the School Improvement Plan library.
     *
     * School Heads and SDS Viewers use the library for their own work, while
     * administrators can review submissions across every school.
     */
    public function canAccessSip(): bool
    {
        return $this->hasAdminAccess()
            || (! $this->is_superadmin && ($this->hasRole('user') || $this->hasRole('viewer')));
    }

    /**
     * The account's one digital signature. It belongs to the account, not to a
     * role: a user and a superadmin manage theirs the same way, on the same
     * profile page.
     */
    public function hasSignature(): bool
    {
        return $this->signature_path !== null && $this->signature_path !== '';
    }

    /**
     * The account's stored signature bytes, for stamping into an exported
     * workbook, or null when no readable signature is on file.
     *
     * The extension prefers the uploaded file's original name and falls back
     * to the stored path, so a signature saved under a generated name still
     * carries the format its bytes were uploaded as.
     *
     * @return array{bytes: string, extension: string}|null
     */
    public function signatureImage(): ?array
    {
        if (! $this->hasSignature()) {
            return null;
        }

        $path = (string) $this->signature_path;
        $disk = Storage::disk('local');

        if (! $disk->exists($path)) {
            return null;
        }

        $bytes = (string) $disk->get($path);

        if (trim($bytes) === '') {
            return null;
        }

        $extension = strtolower(pathinfo((string) $this->signature_original_name, PATHINFO_EXTENSION));

        if ($extension === '') {
            $extension = strtolower(pathinfo($path, PATHINFO_EXTENSION)) ?: 'png';
        }

        return ['bytes' => $bytes, 'extension' => $extension];
    }

    /**
     * The label the profile page shows for the signature's state.
     */
    public function signatureStatusLabel(): string
    {
        return $this->hasSignature() ? 'Signature uploaded' : 'Not uploaded';
    }

    /**
     * The URL the profile page previews the signature from. Served through an
     * authorised route, never from the public directory: the file sits on the
     * private `local` disk.
     */
    public function signatureUrl(): ?string
    {
        return $this->hasSignature() ? route('profile.signature') : null;
    }

    /**
     * Serve this account's stored signature inline to an authorised caller.
     *
     * There are exactly two callers: the account itself (the profile page's
     * preview) and whoever may read a submission whose stamped workbook
     * encodes the same signature. The file is always resolved from this
     * account's own columns — no path ever comes from the client — and a
     * signature is personal data, so the response must never be cached by a
     * shared cache or kept in the browser's history as a downloadable file.
     */
    public function signatureImageResponse(): Response
    {
        /** @var FilesystemAdapter $disk */
        $disk = Storage::disk('local');

        abort_unless(
            $this->hasSignature() && $disk->exists((string) $this->signature_path),
            404
        );

        $extension = strtolower(pathinfo((string) $this->signature_original_name, PATHINFO_EXTENSION));
        $name = 'signature-'.$this->id.($extension !== '' ? '.'.$extension : '');

        $response = $disk->response((string) $this->signature_path, $name);

        $response->headers->set(
            'Content-Disposition',
            $response->headers->makeDisposition(ResponseHeaderBag::DISPOSITION_INLINE, $name),
        );

        if ($this->signature_mime_type) {
            $response->headers->set('Content-Type', $this->signature_mime_type);
        }

        $response->headers->set('Cache-Control', 'private, no-store, max-age=0');

        return $response;
    }

    /**
     * When the signature was first uploaded. Kept across replacements, so the
     * page can show both "uploaded" and "last updated".
     */
    public function signatureUploadedAt(): ?CarbonInterface
    {
        return $this->signature_uploaded_at;
    }

    /**
     * When the signature last changed — the first upload sets both dates; a
     * replacement only moves this one.
     */
    public function signatureUpdatedAt(): ?CarbonInterface
    {
        return $this->signature_updated_at;
    }

    /**
     * A human size for the stored file ("84.2 KB").
     */
    public function signatureHumanSize(): ?string
    {
        if ($this->signature_size === null) {
            return null;
        }

        $bytes = (int) $this->signature_size;

        if ($bytes < 1024) {
            return $bytes.' B';
        }

        if ($bytes < 1024 * 1024) {
            return round($bytes / 1024, 1).' KB';
        }

        return round($bytes / (1024 * 1024), 2).' MB';
    }

    /**
     * Forget the signature: the stored file first, then the columns.
     *
     * Removing the file never blocks removing the record — a signature the
     * profile no longer points at must not stay readable through the preview
     * route, so the columns are cleared even when the delete fails.
     */
    public function clearSignature(): void
    {
        if ($this->hasSignature()) {
            try {
                Storage::disk('local')->delete($this->signature_path);
            } catch (\Throwable) {
                // A file that is already gone is not an error here.
            }
        }

        $this->forceFill([
            'signature_path' => null,
            'signature_original_name' => null,
            'signature_mime_type' => null,
            'signature_size' => null,
            'signature_uploaded_at' => null,
            'signature_updated_at' => null,
        ])->save();
    }
}
