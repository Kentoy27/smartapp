<?php

use App\Http\Controllers\AipUploadController;
use App\Http\Controllers\AndroidAppController;
use App\Http\Controllers\Auth\GoogleAuthController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\ForcedPasswordChangeController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\OsdsResourceController;
use App\Http\Controllers\OsdsPmisController;
use App\Http\Controllers\OsdsRmeaController;
use App\Models\AipPlan;
use App\Models\AipReview;
use App\Models\MonthlyExpenditureMatrix;
use App\Models\OpcrfMov;
use App\Models\OpcrfReview;
use App\Models\OpcrfSchedule;
use App\Models\OpcrfSubmission;
use App\Models\AccountClassification;
use App\Models\OpcrfTemplate;
use App\Models\School;
use App\Models\SipSubmission;
use App\Models\User;
use App\Models\UserMov;
use App\Models\WfpExportAudit;
use App\Models\WfpImportLog;
use App\Models\WfpPlan;
use App\Models\WfpSubmission;
use App\Support\MemDuplicateChecker;
use App\Support\MemTemplateExporter;
use App\Support\MemXlsxExporter;
use App\Support\MemYearInitializer;
use App\Support\MemYearXlsxExporter;
use App\Support\MovEvidencePreview;
use App\Support\OpcrfAccess;
use App\Support\OpcrfPartOne;
use App\Support\OpcrfPdfExporter;
use App\Support\OpcrfTemplatePersonalizer;
use App\Support\OpcrfWorkbookProgress;
use App\Support\OpcrfWorkbookTrim;
use App\Support\SipDocumentPreview;
use App\Support\PsdsMonitoringReport;
use App\Support\WfpAllotment;
use App\Support\WfpAllotmentXlsxExporter;
use App\Support\WfpPlanExporter;
use App\Support\WfpSetupExporter;
use App\Support\WfpTemplate;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\ResponseHeaderBag;

Route::get('/', function () {
    if (Auth::check()) {
        return redirect()->route('home');
    }

    return redirect()->route('login');
});

Route::get('/app.webmanifest', function () {
    $homePath = parse_url(route('home'), PHP_URL_PATH) ?: '/home';
    $basePath = rtrim(dirname($homePath), '/');
    $scope = $basePath === '' ? '/' : $basePath.'/';

    return response()->json([
        'id' => $scope,
        'name' => 'SmartApp',
        'short_name' => 'SmartApp',
        'description' => 'SmartApp school management workspace.',
        'start_url' => route('home'),
        'scope' => $scope,
        'display' => 'standalone',
        'background_color' => '#f1f5f9',
        'theme_color' => '#3b82f6',
        'icons' => [
            [
                'src' => public_asset('pwa-icon-192.png').'?v=5',
                'sizes' => '192x192',
                'type' => 'image/png',
                'purpose' => 'any',
            ],
            [
                'src' => public_asset('pwa-icon-512.png').'?v=5',
                'sizes' => '512x512',
                'type' => 'image/png',
                'purpose' => 'any maskable',
            ],
        ],
    ])->header('Cache-Control', 'public, max-age=3600');
})->name('pwa.manifest');

Route::get('/service-worker.js', function () {
    $homePath = parse_url(route('home'), PHP_URL_PATH) ?: '/home';
    $basePath = rtrim(dirname($homePath), '/');
    $scope = $basePath === '' ? '/' : $basePath.'/';

    return response()->file(public_path('service-worker.js'), [
        'Content-Type' => 'application/javascript; charset=utf-8',
        'Service-Worker-Allowed' => $scope,
        'Cache-Control' => 'no-cache',
    ]);
})->name('pwa.service-worker');

Route::get('/android-app/update', [AndroidAppController::class, 'update'])
    ->name('app.android.update');
Route::get('/android-app/download/{token}', [AndroidAppController::class, 'download'])
    ->where('token', '[a-f0-9]{64}')
    ->name('app.android.token-download');
Route::get('/downloads/smartapp-android.apk', [AndroidAppController::class, 'update'])
    ->name('app.android.download');

Route::get('/login', [LoginController::class, 'showLoginForm'])->name('login')->middleware('guest');
Route::post('/login', [LoginController::class, 'login']);
Route::post('/logout', [LoginController::class, 'logout'])->name('logout')->middleware('auth');
Route::get('/logout', function () {
    return redirect()->route('home');
})->middleware('auth');

Route::get('/auth/google/redirect', [GoogleAuthController::class, 'redirect'])->name('google.redirect')->middleware('guest');
Route::get('/auth/google/callback', [GoogleAuthController::class, 'callback'])->name('google.callback');

Route::middleware(['auth'])->group(function () {
    Route::get('/password/change', [ForcedPasswordChangeController::class, 'show'])->name('password.change');
    Route::post('/password/change', [ForcedPasswordChangeController::class, 'update'])->name('password.change.update');
});

Route::get('/home', [DashboardController::class, 'index'])
    ->middleware(['auth'])
    ->name('home');

Route::middleware(['auth'])->group(function () {
    /* ------------------------------------------------------------------
     * The financial division the account is working in. The choice is a
     * preference held in the session; it is only ever honoured while the
     * account still authorizes that division (User::activeDivision() re-checks
     * on every read), so a crafted switch cannot widen access.
     * ----------------------------------------------------------------- */

    Route::post('/division', function () {
        // Auth::user() is typed as the auth contract, so the analyzer has to
        // be told it is the account model; the guard below proves it.
        $user = Auth::user();
        abort_unless($user instanceof User, 404);

        /** @var User $user */
        $division = (string) request()->input('division');

        abort_unless($user->canAccessDivision($division), 403);

        session(['active_school_division' => $division]);

        return back();
    })->name('division.switch');

    foreach (OsdsResourceController::sidebarResources() as $slug => $resource) {
        Route::get('/osds/resources/'.$slug, [OsdsResourceController::class, 'show'])
            ->defaults('resource', $slug)
            ->name($resource['route']);
    }
    Route::get('/osds/resources/dedp-abridged', [OsdsResourceController::class, 'show'])
        ->defaults('resource', 'dedp-abridged')
        ->name('osds.resources.dedp-abridged');
    Route::get('/osds/resources/qbedp-aligned-dedp/preview', [OsdsResourceController::class, 'previewQbedp'])
        ->name('osds.resources.qbedp-aligned-dedp.preview');

    Route::get('/osds/pmis-wfp/template', [OsdsPmisController::class, 'downloadTemplate'])
        ->name('osds.pmis.template');
    Route::get('/osds/pmis-wfp/draft', [OsdsPmisController::class, 'downloadDraft'])
        ->name('osds.pmis.draft.download');
    Route::get('/osds/pmis-wfp/uploaded', [OsdsPmisController::class, 'downloadUploadedWorkbook'])
        ->name('osds.pmis.uploaded.download');

    Route::get('/osds/rmea/template', [OsdsRmeaController::class, 'downloadTemplate'])
        ->name('osds.rmea.template');
    Route::get('/osds/rmea/draft', [OsdsRmeaController::class, 'downloadDraft'])
        ->name('osds.rmea.draft.download');
    Route::get('/osds/rmea/uploaded', [OsdsRmeaController::class, 'downloadUploadedOriginal'])
        ->name('osds.rmea.uploaded.download');

    /* ------------------------------------------------------------------
     * Profile — the same page for every signed-in account.
     *
     * A digital signature belongs to an account rather than to a role, so a
     * user and a superadmin manage theirs identically here; there is no
     * separate "superadmin profile". The stored image lives on the private
     * `local` disk and is only readable through the route below, which
     * resolves the file from the caller's own row — no path is ever accepted
     * from the client, so one account can never read another's signature.
     * (The one deliberate second reader is a reviewer: an OPCRF submission
     * shows its ratee's signature through the submission's own route.)
     * ----------------------------------------------------------------- */

    Route::get('/profile', function () {
        return view('profile.index');
    })->name('profile.index');

    Route::get('/profile/signature', function () {
        $user = Auth::user();
        if (!($user instanceof User)) {
            abort(404);
        }

        abort_unless($user->hasSignature(), 404);

        // The account's own file, via the account: the headers (inline, no
        // shared caching) and the row-only path rule live in
        // User::signatureImageResponse(), shared with the OPCRF route below.
        return $user->signatureImageResponse();
    })->name('profile.signature');

    Route::get('/app', function () {
        return view('procurement.app.index');
    })->name('procurement.app.index');

    /* ------------------------------------------------------------------
     * PSDS — School Submission Monitoring.
     *
     * The PSDS role's one destination: the AIP, OPCRF and WFP submission
     * status of the schools in the districts the account is assigned. The
     * guard is the role alone (isPsdsRole()); every figure the page shows is
     * scoped inside the component by the account's own district list, never
     * by anything the request carries.
     * ----------------------------------------------------------------- */

    Route::get('/psds', function () {
        $user = Auth::user();
        abort_unless($user instanceof User && $user->isPsdsRole(), 404);

        return view('psds.monitoring');
    })->name('psds.monitoring');

    // The MOV-only half of the same monitoring workspace — the checklist
    // evidence view of the schools in the account's assigned districts. Same
    // read-only, district-scoped guard as the submission overview.
    Route::get('/psds/mov-monitoring', function () {
        $user = Auth::user();
        abort_unless($user instanceof User && $user->isPsdsRole(), 404);

        return view('psds.monitoring', ['monitoringMode' => 'mov']);
    })->name('psds.mov-monitoring');

    // The read-only CSV of the monitoring table. The role gate is the same
    // as the page, and every row is re-scoped inside the report from the
    // account's own district assignments — the query string only narrows.
    Route::get('/psds/report', function () {
        $user = Auth::user();
        abort_unless($user instanceof User && $user->isPsdsRole(), 404);

        $filters = [
            'district' => request()->query('district'),
            'school' => request()->query('school'),
            'year' => request()->query('year'),
            'aip' => request()->query('aip'),
            'opcrf' => request()->query('opcrf'),
            'wfp' => request()->query('wfp'),
            'overall' => request()->query('overall'),
            // `q` is the component's URL name; `search` is accepted too so a
            // hand-written export link still works.
            'search' => request()->query('q', request()->query('search', '')),
        ];

        // The filename names the reporting period. The report normalizes the
        // same raw filters itself, so nothing is normalized twice.
        $year = PsdsMonitoringReport::normalizeFilters($filters)['year'];

        $filename = 'psds-submission-monitoring-'
            . ($year !== null ? $year . '-' : '')
            . now()->format('Y-m-d') . '.csv';

        return response((new PsdsMonitoringReport($user))->csv($filters), 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="' . $filename . '"',
            'Cache-Control' => 'private, no-store, max-age=0',
        ]);
    })->name('psds.report');

    /* ------------------------------------------------------------------
     * AIP uploads are analyzed and submitted by School Heads. The records
     * and previews below are scoped to the signed-in School Head's school.
     * ----------------------------------------------------------------- */

    Route::get('/aip', function () {
        $user = Auth::user();
        abort_unless($user instanceof User && $user->canAccessAip(), 404);

        $plans = $user->school_id === null
            ? collect()
            : AipPlan::query()
                ->where('school_id', $user->school_id)
                ->where('created_by', $user->id)
                ->with(['latestReview.reviewer'])
                ->orderByDesc('year')
                ->orderByDesc('id')
                ->get();

        return view('aip.index', compact('plans'));
    })->name('aip.index');

    Route::get('/aip-template/download', [AipUploadController::class, 'downloadTemplate'])
        ->name('aip.template.download');

    Route::post('/aip/{plan}/submit', [AipUploadController::class, 'submitDraft'])
        ->name('aip.plans.submit')->where('plan', '[0-9]+');

    Route::get('/aip/{plan}/download', [AipUploadController::class, 'downloadPlan'])
        ->name('aip.plans.export')->where('plan', '[0-9]+');

    Route::get('/aip/{plan}/preview', [AipUploadController::class, 'preview'])
        ->name('aip.plans.preview')->where('plan', '[0-9]+');

    Route::get('/aip/{plan}/source', [AipUploadController::class, 'downloadSource'])
        ->name('aip.plans.source')->where('plan', '[0-9]+');

    Route::get('/sip', function () {
        $user = Auth::user();
        abort_unless($user instanceof User && $user->canAccessSip(), 404);

        return view('sip.index');
    })->name('sip.index');

    Route::get('/sip/{submission}/download', function (SipSubmission $submission) {
        $user = Auth::user();
        abort_unless($submission->canBeDownloadedBy($user), 404);
        abort_unless($submission->hasFile(), 404);

        /** @var FilesystemAdapter $disk */
        $disk = Storage::disk('local');

        return $disk->download(
            $submission->file_path,
            $submission->downloadName(),
        );
    })->name('sip.download')->where('submission', '[0-9]+');

    Route::get('/sip/{submission}/preview', function (SipSubmission $submission) {
        $user = Auth::user();
        abort_unless($submission->canBeDownloadedBy($user), 404);
        abort_unless($submission->hasFile(), 404);

        return SipDocumentPreview::response($submission);
    })->name('sip.preview')->where('submission', '[0-9]+');

    // Reviewers can read and decide submitted AIPs; the component enforces
    // the same permission on its actions.
    Route::get('/aip-review', function () {
        $user = Auth::user();
        abort_unless($user instanceof User && $user->canReviewAip(), 404);

        return view('aip.review');
    })->name('aip.review');

    Route::get('/aip/{plan}/signature/{signer}', function (AipPlan $plan, User $signer) {
        $viewer = Auth::user();

        if (!($viewer instanceof User)) {
            abort(404);
        }

        abort_unless($plan->submitted_at !== null, 404);
        abort_unless(
            $plan->managedBy($viewer)
            || AipPlan::query()->visibleTo($viewer)->whereKey($plan->id)->exists(),
            404
        );

        $latestSubmission = $plan->reviews()
            ->whereIn('action', [
                AipReview::ACTION_SUBMIT,
                AipReview::ACTION_RESUBMIT,
            ])
            ->reorder('id', 'desc')
            ->first();
        $isSubmitter = $latestSubmission !== null
            && (int) $latestSubmission->reviewer_id === (int) $signer->id;
        $isApprovingReviewer = $latestSubmission !== null && $plan->reviews()
            ->where('id', '>', $latestSubmission->id)
            ->where('reviewer_id', $signer->id)
            ->where('action', AipReview::ACTION_COMPLIANCE)
            ->exists();

        abort_unless($isSubmitter || $isApprovingReviewer, 404);
        abort_unless($signer->hasSignature(), 404);

        return $signer->signatureImageResponse();
    })->name('aip.signature')->where(['plan' => '[0-9]+', 'signer' => '[0-9]+']);

    Route::get('/aip/{plan}', function (AipPlan $plan) {
        abort_unless($plan->canEditContentsBy(Auth::user()), 404);

        return view('aip.edit', compact('plan'));
    })->name('aip.plans.edit')->where('plan', '[0-9]+');

    Route::get('/aip/{plan}/print', function (AipPlan $plan) {
        abort(404);
    })->name('aip.plans.print')->where('plan', '[0-9]+');

    Route::get('/users', function () {
        $user = Auth::user();
        abort_unless($user instanceof User && $user->canManageUsersAndSchools(), 404);

        return view('users.index');
    })->name('users.index');

    // Districts & Schools: the Administrator's page for the org structure —
    // every district with its schools, and the manager that adds, renames and
    // removes them. The sidebar item points here; the dashboard keeps its own
    // summary card, and both render the same DistrictList component.
    Route::get('/districts', function () {
        $user = Auth::user();
        abort_unless($user instanceof User && $user->canManageUsersAndSchools(), 404);

        return view('districts.index');
    })->name('districts.index');

    // ACCOUNT CLASSIFICATIONS: the master data behind the RCA / UACS reference
    // table (Account Title, RCA Code, UACS Sub-Object / Object Code, Covering
    // PPAS). Administrator-only — this master data belongs to the Administrator
    // side, so a superadmin gets the same 404 a non-admin would. The component
    // re-checks the same gate on every create/update/delete, so hiding the menu
    // item is never the boundary.
    Route::get('/admin/account-classifications', function () {
        $user = Auth::user();
        abort_unless($user instanceof User && $user->canManageUsersAndSchools(), 404);

        return view('account-classifications.index');
    })->name('account-classifications.index');

    // The CSV import template — the header row plus one worked example, so an
    // administrator can see the expected columns before filling their own file.
    // Same administrative gate as the module itself.
    Route::get('/admin/account-classifications/template', function () {
        $user = Auth::user();
        abort_unless($user instanceof User && $user->canManageUsersAndSchools(), 404);

        $csv = implode("\n", [
            'Account Title,RCA Code,UACS Sub-Object Code,UACS Object Code,Covering PPAS',
            'Office Supplies Expenses,50203010,00,5020301000,PPAS 1',
        ]) . "\n";

        return response($csv)
            ->header('Content-Type', 'text/csv; charset=UTF-8')
            ->header('Content-Disposition', 'attachment; filename="account-classifications-template.csv"');
    })->name('account-classifications.template');

    // Download every classification as a CSV the Import step can read back:
    // the header row matches the template, so an exported file can be edited
    // offline and re-imported without changes. Retired rows are included so
    // nothing is lost in a round-trip. Same administrative gate as the module.
    Route::get('/admin/account-classifications/export', function () {
        $user = Auth::user();
        abort_unless($user instanceof User && $user->canManageUsersAndSchools(), 404);

        $handle = fopen('php://temp', 'r+');

        fputcsv($handle, [
            'Account Title',
            'RCA Code',
            'UACS Sub-Object Code',
            'UACS Object Code',
            'Covering PPAS',
        ]);

        foreach (AccountClassification::query()->orderBy('account_title')->cursor() as $classification) {
            fputcsv($handle, [
                $classification->account_title,
                $classification->rca_code,
                $classification->uacs_sub_object_code,
                $classification->uacs_object_code,
                $classification->covering_ppas ?? '',
            ]);
        }

        rewind($handle);
        $csv = stream_get_contents($handle);
        fclose($handle);

        return response($csv)
            ->header('Content-Type', 'text/csv; charset=UTF-8')
            ->header('Content-Disposition', 'attachment; filename="account-classifications.csv"');
    })->name('account-classifications.export');

    /* ------------------------------------------------------------------
     * WFP Setup — the administrator's lookup library and activity
     * templates for the Work and Financial Plan.
     *
     * Administrator-only: the same gate as Account Classifications — a
     * superadmin gets the same 404. Every route re-checks the gate, so
     * hiding the menu item is never the boundary.
     * ----------------------------------------------------------------- */

    Route::get('/admin/wfp-setup', function () {
        $user = Auth::user();
        abort_unless($user instanceof User && $user->canManageUsersAndSchools(), 404);

        return view('wfp.setup.index');
    })->name('wfp.setup.index');

    // SCHOOL DIVISION MAPPING: the administrator's controlled mapping of
    // existing financial records to Junior High / Senior High. The feature's
    // migration leaves every legacy row as Elementary rather than guessing, so
    // this page is the only way records move — explicitly, in one transaction,
    // and never over a record that already exists in the target division.
    Route::get('/admin/division-mapping', function () {
        $user = Auth::user();
        abort_unless($user instanceof User && $user->canManageUsersAndSchools(), 404);

        return view('division-mapping.index');
    })->name('division-mapping.index');

    Route::get('/admin/wfp-setup/lookups/{category}', function (string $category) {
        $user = Auth::user();
        abort_unless($user instanceof User && $user->canManageUsersAndSchools(), 404);
        abort_unless(is_array(config('wfp_lookups.categories.' . $category)), 404);

        $spec = config('wfp_lookups.categories.' . $category);

        return view('wfp.setup.lookups', [
            'category' => $category,
            'spec' => $spec,
        ]);
    })->name('wfp.setup.lookups');

    // Blank import template for one lookup category: the header row plus a
    // worked example the administrator deletes before filling their own.
    Route::get('/admin/wfp-setup/lookups/{category}/template', function (string $category) {
        $user = Auth::user();
        abort_unless($user instanceof User && $user->canManageUsersAndSchools(), 404);

        $csv = WfpSetupExporter::lookupTemplateCsv($category);

        return response($csv)
            ->header('Content-Type', 'text/csv; charset=UTF-8')
            ->header('Content-Disposition', 'attachment; filename="wfp-' . $category . '-template.csv"');
    })->name('wfp.setup.lookups.template');

    // Every row of one lookup category, active and retired, so an
    // administrator can keep a working copy and re-import it.
    Route::get('/admin/wfp-setup/lookups/{category}/export', function (string $category) {
        $user = Auth::user();
        abort_unless($user instanceof User && $user->canManageUsersAndSchools(), 404);

        $csv = WfpSetupExporter::lookupCsv($category);

        return response($csv)
            ->header('Content-Type', 'text/csv; charset=UTF-8')
            ->header('Content-Disposition', 'attachment; filename="wfp-' . $category . '.csv"');
    })->name('wfp.setup.lookups.export');

    Route::get('/admin/wfp-setup/templates', function () {
        $user = Auth::user();
        abort_unless($user instanceof User && $user->canManageUsersAndSchools(), 404);

        return view('wfp.setup.templates');
    })->name('wfp.setup.templates');

    // Blank import template for activity templates.
    Route::get('/admin/wfp-setup/templates/template', function () {
        $user = Auth::user();
        abort_unless($user instanceof User && $user->canManageUsersAndSchools(), 404);

        $csv = WfpSetupExporter::templateTemplateCsv();

        return response($csv)
            ->header('Content-Type', 'text/csv; charset=UTF-8')
            ->header('Content-Disposition', 'attachment; filename="wfp-activity-templates-template.csv"');
    })->name('wfp.setup.templates.template');

    // Every activity template, exported so it can be re-imported.
    Route::get('/admin/wfp-setup/templates/export', function () {
        $user = Auth::user();
        abort_unless($user instanceof User && $user->canManageUsersAndSchools(), 404);

        $csv = WfpSetupExporter::templateCsv();

        return response($csv)
            ->header('Content-Type', 'text/csv; charset=UTF-8')
            ->header('Content-Disposition', 'attachment; filename="wfp-activity-templates.csv"');
    })->name('wfp.setup.templates.export');

    // Row-level error report for a committed import.
    Route::get('/admin/wfp-setup/imports/{log}/errors', function (int $log) {
        $user = Auth::user();
        abort_unless($user instanceof User && $user->canManageUsersAndSchools(), 404);

        $record = WfpImportLog::query()->findOrFail($log);
        $csv = WfpSetupExporter::errorReportCsv((array) ($record->errors ?? []));

        return response($csv)
            ->header('Content-Type', 'text/csv; charset=UTF-8')
            ->header('Content-Disposition', 'attachment; filename="wfp-import-' . $record->category . '-errors.csv"');
    })->name('wfp.setup.imports.errors');

    // Opcrf: a staff-facing page, reachable by regular users only —
    // superadmins have their own tooling, and the Bookkeeper's module is the
    // WFP alone, so the item is hidden from both. This is the parts grid:
    // every Part is listed with the state the superadmin's schedule puts it
    // in, open or locked.
    Route::get('/opcrf', function () {
        $user = Auth::user();
        abort_unless($user instanceof User && $user->canViewOpcrfParts(), 404);
        abort_if($user instanceof User && !$user->canAccessStaffPages(), 404);

        return view('opcrf.parts');
    })->name('opcrf.index');

    // One OPCRF Part. Guarded server-side by the schedule: a Part outside its
    // access window (not yet open, closed, or disabled) redirects back to the
    // grid with the reason, and a Part already submitted stays reachable after
    // the deadline passes. Part 1 access opens the dashboard, where the user
    // can download their personalized template; Parts 2-4 open on their own
    // schedules.
    Route::get('/opcrf/part/{part}', function (int $part) {
        $user = Auth::user();
        abort_unless($user instanceof User, 404);

        if ($part === OpcrfSchedule::PART_ONE) {
            return redirect()->route('home');
        }

        $blurbs = [
            2 => 'Leadership and core behavioural competencies.',
            3 => 'The summary of ratings and the agreement block.',
            4 => 'The office improvement plan and your individual development plan.',
        ];

        return view('opcrf.part', [
            'part' => $part,
            'partLabel' => 'Part ' . $part,
            'partBlurb' => $blurbs[$part] ?? 'This Part of the OPCRF.',
            'schedule' => OpcrfAccess::scheduleFor(
                OpcrfAccess::currentYear(),
                $part
            ),
            'fullDownloadAvailable' => OpcrfPartOne::fullTemplateAvailable()
                && OpcrfSubmission::latestApprovedPartOneFor($user, OpcrfAccess::currentYear()) !== null,
            'notice' => session('opcrfPartNotice'),
        ]);
    })->name('opcrf.part')->where('part', '[1-4]')->middleware('opcrf.part');

    // OPCRF SCHEDULE: the superadmin's calendar. Part access is decided from
    // these rows on every request, so this page is the control for it.
    Route::get('/opcrf-schedule', function () {
        $user = Auth::user();
        abort_unless($user instanceof User && $user->hasAdminAccess(), 404);

        return view('opcrf.schedule');
    })->name('opcrf.schedule');

    // Review OPCRF: superadmins review routed submissions; SDS Viewers may
    // validate full Parts I–IV workbooks before they reach the first reviewer.
    Route::get('/opcrf-review', function () {
        $user = Auth::user();
        abort_unless(
            $user instanceof User
            && ($user->hasAdminAccess() || $user->canReviewAllOpcrfSubmissions()),
            404
        );

        return view('opcrf.review');
    })->name('opcrf.review');

    // The staff member's PERSONALIZED OPCRF template (built from
    // storage/forms/, never public/). The path must not collide with a
    // physical directory on disk (the old /forms/… did — the project root
    // has a forms/ folder, so PHP's built-in server answered 404 before
    // Laravel ever ran and browsers saved a broken opcrf-template.htm
    // instead of the file).
    //
    // The workbook is the official template with the account's own identity
    // written into its header block — the registered name, position, school
    // and division — and nothing else changed: same structure, styles,
    // merges and formulas, so the analyzer still reads it as the real form.
    // Term-gated as before (Part I only outside the school's final term).
    //
    // Staff only: a superadmin has no OPCRF of their own to fill in, and
    // their review downloads serve a submission's archived workbook instead.
    // The Bookkeeper has no OPCRF of their own either.
    Route::get('/download/opcrf-template', function () {
        $user = Auth::user();

        if (!$user instanceof User) {
            abort(404);
        }

        abort_unless($user->canAccessOpcrfTemplate(), 404);
        abort_if(!$user->canAccessStaffPages(), 404);
        abort_unless(is_file(OpcrfPartOne::templatePath()), 404);

        // The full workbook is also needed during the shared Parts 2–4 term.
        // Re-check both entry points here; the dashboard and Part pages are
        // only conveniences, not authorization boundaries.
        $approvedPartOne = OpcrfSubmission::latestApprovedPartOneFor($user, OpcrfAccess::currentYear());
        $partOneAccessible = OpcrfAccess::canAccess($user, OpcrfSchedule::PART_ONE);
        $includeAllParts = OpcrfPartOne::fullTemplateAvailable()
            && $approvedPartOne !== null;

        if (!$partOneAccessible && !$includeAllParts) {
            if ($approvedPartOne === null && OpcrfPartOne::fullTemplateAvailable()) {
                return redirect()
                    ->route('opcrf.index')
                    ->with('opcrfPartNotice', [
                        'status' => OpcrfSchedule::STATUS_SCHEDULED,
                        'message' => 'Submit your OPCRF Commitment (Part I) and wait for approval before accessing the full OPCRF.',
                        'detail' => 'Parts I–IV become available after your Part I commitment is approved.',
                    ]);
            }

            $state = OpcrfAccess::partState($user, OpcrfSchedule::PART_ONE);

            return redirect()
                ->route('opcrf.index')
                ->with('opcrfPartNotice', [
                    'status' => $state['status'],
                    'message' => $state['message'],
                    'detail' => $state['detail'],
                ]);
        }

        try {
            // The bytes are built before the response is created: a streamed
            // callback must echo its output (its return value is ignored),
            // and anything else risks an empty 0-byte download.
            $templateBytes = OpcrfPartOne::templateBytes($includeAllParts);
            $partOneSubmissions = OpcrfSubmission::query()
                ->where('user_id', $user->id)
                ->where('opcrf_part', OpcrfSubmission::PART_ONE);
            $savedPartOne = $includeAllParts
                ? (clone $partOneSubmissions)->approved()->latest('id')->first()
                : null;
            $savedPartOne ??= $partOneSubmissions->latest('id')->first();
            // Merge from the submitted original, not its signature-stamped
            // download copy: the stamp can rewrite workbook relationships
            // that the progress reader does not need and cannot parse.
            $savedWorkbookPath = $savedPartOne?->hasFile()
                ? $savedPartOne->file_path
                : ($savedPartOne?->hasSignedFile() ? $savedPartOne->signed_file_path : null);
            $hasSavedWorkbook = $savedWorkbookPath !== null
                && Storage::disk('local')->exists($savedWorkbookPath);

            if ($hasSavedWorkbook) {
                $templateBytes = OpcrfWorkbookProgress::mergePartOne(
                    $templateBytes,
                    Storage::disk('local')->path($savedWorkbookPath)
                );
            }

            $identity = OpcrfTemplatePersonalizer::identityFor($user);

            if ($hasSavedWorkbook && $savedPartOne !== null) {
                foreach ([
                    'employee_name' => 'name',
                    'position' => 'position',
                    'review_period' => 'review_period',
                    'division_office' => 'division_office',
                ] as $submissionField => $identityField) {
                    $value = trim((string) $savedPartOne->{$submissionField});

                    if ($value !== '') {
                        $identity[$identityField] = $value;
                    }
                }
            }

            $bytes = OpcrfTemplatePersonalizer::personalize(
                $templateBytes,
                $identity,
                $user->id,
                (string) config('opcrf.template.version', '2026.1')
            );

            if ($savedPartOne !== null && !$hasSavedWorkbook) {
                $bytes = OpcrfWorkbookProgress::mergeSubmissionData(
                    $bytes,
                    [
                        'employee_name' => $savedPartOne->employee_name,
                        'position' => $savedPartOne->position,
                        'review_period' => $savedPartOne->review_period,
                        'division_office' => $savedPartOne->division_office,
                        'objectives' => $savedPartOne->objectives,
                        'accomplishments' => $savedPartOne->accomplishments,
                        'self_rating' => $savedPartOne->self_rating,
                    ],
                    true
                );
            }
        } catch (RuntimeException $e) {
            // The shipped template is missing or unreadable: say so rather
            // than serving a 0-byte workbook the user cannot open.
            abort(404, $e->getMessage());
        }

        $filename = OpcrfTemplatePersonalizer::downloadNameFor($user);

        // Recorded so the upload that follows can be traced back to the
        // exact template it was answered on, and the dashboard can show
        // what was generated and when.
        OpcrfTemplate::record($user, OpcrfTemplate::currentVersion(), $filename);

        return response($bytes)
            ->header('Content-Type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet')
            ->header('Content-Length', (string) strlen($bytes))
            ->header('Content-Disposition', 'attachment; filename="' . $filename . '"');
    })->name('opcrf.template');

    // A submission's workbook. The superadmin may fetch any submission
    // (download-and-review is the whole point); the owning staff member may
    // fetch their own once it is approved — the stored file is then the
    // official approved copy.
    //
    // The response is ALWAYS the staff member's own workbook (or the copy the
    // superadmin attached while approving) — never a sheet synthesized from the
    // recorded fields: that would hand the reviewer a plain stand-in instead of
    // the actual OPCRF. When the submission has a signature-stamped copy of
    // that workbook, the stamped one is what comes back: the account's digital
    // signature is encoded into it, and that is the document the review is
    // about. Submissions that predate file archiving (or were typed by hand)
    // have no original document, so the route 404s and the review modal says so
    // — the approval panel is where the official copy is attached.
    Route::get('/opcrf-submissions/{submission}/download', function (OpcrfSubmission $submission) {
        $user = Auth::user();

        if (!$user instanceof User) {
            abort(404);
        }

        abort_unless($submission->canBeDownloadedBy($user), 404);
        abort_unless($submission->hasFile(), 404);

        if ($submission->hasSignedFile() && !$submission->signedFileHasValidXml()) {
            abort_unless(
                $submission->repairSignedFile(),
                500,
                'The signed OPCRF workbook could not be repaired.'
            );
        }

        $storedPath = Storage::disk('local')->path((string) $submission->downloadPath());
        $isOwnerPartOne = ! $user->hasAdminAccess()
            && $submission->user_id === $user->id
            && $submission->opcrf_part === OpcrfSubmission::PART_ONE;

        if ($isOwnerPartOne) {
            try {
                $partOneBytes = OpcrfWorkbookTrim::keepPart(
                    $storedPath,
                    (string) config('opcrf.part_one.sheet', 'PART I')
                );
            } catch (RuntimeException) {
                abort(500, 'The OPCRF Part I workbook could not be prepared for PDF conversion.');
            }

            $pdfBytes = OpcrfPdfExporter::fromWorkbook(
                $partOneBytes,
                (string) config('opcrf.part_one.sheet', 'PART I')
            );

            return response($pdfBytes)
                ->header('Content-Type', 'application/pdf')
                ->header('Content-Length', (string) strlen($pdfBytes))
                ->header('Content-Disposition', 'attachment; filename="' . $submission->fileDownloadPdfName() . '"');
        }

        // Other owner downloads retain the existing window-based workbook
        // behavior. Reviewer downloads always receive the archived file as stored.
        $bytes = null;

        if (!$user->hasAdminAccess() && !OpcrfPartOne::windowOpen()) {
            try {
                $bytes = OpcrfWorkbookTrim::keepPart(
                    $storedPath,
                    (string) config('opcrf.part_one.sheet', 'PART I')
                );
            } catch (RuntimeException) {
                $bytes = null; // fall through to the archived bytes
            }
        }

        // Same rule as the template route: bytes first, then the response —
        // a streamed callback's return value is discarded.
        $bytes = $bytes ?? (string) file_get_contents($storedPath);

        return response($bytes)
            ->header('Content-Type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet')
            ->header('Content-Length', (string) strlen($bytes))
            ->header('Content-Disposition', 'attachment; filename="' . $submission->fileDownloadName() . '"');
    })->name('opcrf.submission.download')->where('submission', '[0-9]+');

    // The ratee's digital signature, for the signer block the review modal
    // renders: the same account signature the stamped workbook carries, shown
    // where the document signs. The boundary is the workbook's own — whoever
    // may download the stamped copy may see the signature it encodes, and
    // nobody else — and it is served only while that stamped copy exists, so
    // a signature is never readable on its own.
    Route::get('/opcrf-submissions/{submission}/signature', function (OpcrfSubmission $submission) {
        $user = Auth::user();

        if (!($user instanceof User)) {
            abort(404);
        }

        abort_unless(
            $submission->canBeDownloadedBy($user) || $submission->canBeViewedBySdsViewer($user),
            404
        );
        abort_unless($submission->hasSignedFile(), 404);

        $ratee = $submission->user;
        if (!($ratee instanceof User)) {
            abort(404);
        }

        abort_unless($ratee->hasSignature(), 404);

        return $ratee->signatureImageResponse();
    })->name('opcrf.submission.signature')->where('submission', '[0-9]+');

    // A reviewer signature can only be fetched for a compliance action on
    // this submission by its owner, an assigned administrator, or an SDS
    // Viewer reading a School Head submission in the in-app review.
    Route::get('/opcrf-submissions/{submission}/review-signature/{review}', function (OpcrfSubmission $submission, OpcrfReview $review) {
        $viewer = Auth::user();

        if (!($viewer instanceof User)) {
            abort(404);
        }

        abort_unless(
            $submission->canBeDownloadedBy($viewer) || $submission->canBeViewedBySdsViewer($viewer),
            404
        );
        abort_unless((int) $review->opcrf_submission_id === (int) $submission->id, 404);
        abort_unless(in_array($review->action, [
            OpcrfReview::ACTION_COMPLIANCE,
            OpcrfReview::ACTION_COMPLIANCE_FINAL,
        ], true), 404);
        abort_unless($submission->hasSignedFile(), 404);

        $reviewer = $review->reviewer;
        if (!($reviewer instanceof User)) {
            abort(404);
        }

        abort_unless($reviewer->hasSignature(), 404);

        return $reviewer->signatureImageResponse();
    })->name('opcrf.review.signature')->where(['submission' => '[0-9]+', 'review' => '[0-9]+']);

    // MOV evidence files. The owner always downloads their own; a superadmin
    // only for submissions routed to them (or unassigned ones) — routing is
    // the same boundary the review list uses.
    Route::get('/opcrf-movs/{mov}/download', function (OpcrfMov $mov) {
        $user = Auth::user();

        abort_if(!$mov->submission->canBeReviewedBy($user), 403);

        /** @var FilesystemAdapter $disk */
        $disk = Storage::disk('local');

        abort_unless($disk->exists($mov->stored_path), 404);

        return $disk->download($mov->stored_path, $mov->original_name);
    })->name('opcrf.movs.download')->where('mov', '[0-9]+');

    /* ------------------------------------------------------------------
     * WFP (Work and Financial Plan) — the School Head (SH) writes it, the
     * school's Bookkeeper reads it.
     *
     * The /wfp page's action is "Generate and Download WFP": the workbook is
     * produced server-side from the account-code master list (no upload), so
     * there is no template/download route. Every School Head workspace route
     * re-checks Auth::user()->canAccessWfp(): the authoring module is
     * unreachable for the SDS Viewer and the Super Admin even by typing the
     * URL directly (they get a 404). The Superadmin's final-approval queue and
     * the read-only plan preview/export are separate, Superadmin-gated routes
     * below. The Bookkeeper reaches the module's pages read-only; every write
     * re-checks canManageWfp() (or the model's own managedBy()), so a
     * Bookkeeper can never edit a school's plan. The Livewire components
     * re-check the same gates on every action.
     * ----------------------------------------------------------------- */

    Route::get('/wfp', function () {
        $user = Auth::user();
        abort_unless($user instanceof User && $user->canViewWfpSignoffs(), 404);

        return view('wfp.index');
    })->name('wfp.index');

    /* ------------------------------------------------------------------
     * WFP Preview — the generated plans this account may read, and the
     * plan itself.
     *
     * The School Head authors the plan from the Monthly Expenditure
     * Matrices; the school's Bookkeeper reads it here to check the
     * account titles and codes behind its lines. The list is scoped to
     * the plans in scope (WfpPlan::scopeVisibleTo()), so a Bookkeeper sees the
     * schools on its assignment list and nobody else's, and the plan
     * itself re-checks that gate when it is opened.
     *
     * The scope is the same audience as the /wfp workspace (the School
     * Head, the Budget office, the Bookkeeper and the approving
     * official); the Livewire component re-checks the gate too.
     * ----------------------------------------------------------------- */

    Route::get('/wfp/preview', function () {
        $user = Auth::user();
        abort_unless($user instanceof User && $user->canViewWfpSignoffs(), 404);

        return view('wfp.preview');
    })->name('wfp.preview.index');

    /* ------------------------------------------------------------------
     * WFP Uploads — the ADMIN page: every school's uploaded Work and
     * Financial Plan, as its own destination for the sidebar.
     *
     * The same list the dashboard card shows, reachable on its own URL.
     * The School Head's /wfp workspace stays their own side of the workflow;
     * administrators, Budget reviewers, and SDS Viewers can read submissions.
     * The Livewire component re-checks the gate too.
     * ----------------------------------------------------------------- */

    Route::get('/wfp/submissions', function () {
        $user = Auth::user();
        abort_unless($user instanceof User && $user->canReviewWfp(), 404);

        return view('wfp.submissions');
    })->name('wfp.submissions.index');

    /* ------------------------------------------------------------------
     * WFP Final Approvals — the Superadmin's queue of Budget-certified WFPs
     * submitted by the School Heads.
     *
     * This is a separate gate from the School Head's workspace: only the
     * Superadmin (not an administrator or a Budget reviewer) may decide a
     * plan. The Livewire component re-checks canApproveWfp() on mount and on
     * every action, and the model re-checks it again when a decision is
     * recorded.
     * ----------------------------------------------------------------- */

    Route::get('/wfp/approvals', function () {
        $user = Auth::user();
        abort_unless($user instanceof User && $user->canApproveWfp(), 404);

        return view('wfp.approvals');
    })->name('wfp.approvals.index');

    /* ------------------------------------------------------------------
     * School Allotments — the Budget office sets the annual allotment
     * budget each School Head may consume through the school's Monthly
     * Expenditure Matrices. The ceiling is stored per school and year; the
     * consumption is derived from the matrices, never posted here.
     *
     * Budget-role and administrative accounts only. A School Head reads
     * their ceiling on the Per Line Item Expenditure report instead; they
     * never set it. The component re-checks the same gate on every action.
     * ----------------------------------------------------------------- */
    Route::get('/budget/allotments', function () {
        $user = Auth::user();
        abort_unless($user instanceof User && $user->canManageAllotments(), 404);

        return view('budget.allotments');
    })->name('budget.allotments.index');

    /* ------------------------------------------------------------------
     * Monthly Expenditure — the Budget office reads every school's Monthly
     * Expenditure Matrix line by line: the objective, the activity, what it
     * consumes and the account title/code it is charged to.
     *
     * The page is READ-ONLY. The School Head owns the lines in the matrix
     * editor; the Budget office and the school Bookkeeper check them against
     * the plan and the allotment, and never edit a school's plan. Scope is
     * the Budget role and the Bookkeeper (canCheckLineItems()) — an SH,
     * administrator gets the same 404; the superadmin may read it but
     * cannot check or certify lines from here. The component re-checks
     * the gate on mount, and narrows the roster, the years and every query to
     * the Bookkeeper's own assigned schools (User::canAccessSchool()).
     * ----------------------------------------------------------------- */
    Route::get('/budget/line-items', function () {
        $user = Auth::user();
        // Read-only: the Budget office, the school Bookkeeper, and the
        // superadmin (who may read any submitted plan's report) all pass.
        // Check/certify writes stay Bookkeeper/Budget-only on the actions.
        abort_unless($user instanceof User && ($user->canCheckLineItems() || $user->canApproveWfp()), 404);

        return view('budget.line-items');
    })->name('budget.lineitems.index');

    /* ------------------------------------------------------------------
     * Per Line Item Expenditure — the Budget office's copy of one school's
     * annual MOOE allotment report.
     *
     * It is the same printed form the School Head reads on /wfp/line-items,
     * with a school picker because the Budget office reads every school and
     * the school Bookkeeper reads the schools assigned to it. The page is
     * READ-ONLY and derived on every load from the school's Monthly
     * Expenditure Matrices (WfpAllotment); nothing here edits a school's
     * plan. The Bookkeeper's copy also carries the "Checked as to the
     * Correctness of Account Titles and Codes" sign-off (a component action).
     * Scope is the Budget role and the school Bookkeeper, plus the superadmin
     * who may read any submitted plan's report but cannot check or certify it.
     * The route guard and the component enforce canCheckLineItems() or
     * canApproveWfp(), and the component narrows the picker, the figures and
     * the sign-off to the Bookkeeper's own assigned schools (User::canAccessSchool()).
     * ----------------------------------------------------------------- */

    Route::get('/budget/per-line-item', function () {
        $user = Auth::user();
        // Read-only: the Budget office, the school Bookkeeper, and the
        // superadmin (who may read any submitted plan's report) all pass.
        // Check/certify writes stay Bookkeeper/Budget-only on the actions.
        abort_unless($user instanceof User && ($user->canCheckLineItems() || $user->canApproveWfp()), 404);

        return view('budget.per-line-item');
    })->name('budget.per-line-item.index');

    // The same report as an .xlsx for the school in ?school=. The year is
    // resolved against that school's own matrices, so a crafted ?year= can
    // never report on a year the school has nothing in. No school, or one
    // that no longer exists, has no report to export: it is a 404. A school
    // that exists but is outside the account's roster — the Bookkeeper's
    // assignment list — is refused the same way, because the export is the
    // report's figures leaving the server. `signatures=with` (the default)
    // stamps the registered profile signatures of the workflow signers;
    // `signatures=without` leaves the signature bands empty for wet signing.
    Route::get('/budget/per-line-item/export', function (Request $request) {
        $user = Auth::user();
        // Read-only: the Budget office, the school Bookkeeper, and the
        // superadmin (who may read any submitted plan's report) all pass.
        abort_unless($user instanceof User && ($user->canCheckLineItems() || $user->canApproveWfp()), 404);

        /** @var User $user */
        $schoolId = (int) $request->query('school');
        $school = $schoolId > 0 ? School::query()->find($schoolId) : null;
        abort_if($school === null, 404);

        abort_unless($user->canAccessSchool($school->id), 404);

        $division = $user->activeDivision();
        $year = WfpAllotment::resolveYear($school->id, (int) $request->query('year'), $division);

        $includeSignatures = WfpAllotmentXlsxExporter::includesSignatures($request->query('signatures', 'with'));

        if ($includeSignatures === null) {
            $message = 'Choose "with" or "without" for the e-signature export option.';

            return $request->expectsJson()
                ? response()->json(['message' => $message], 422)
                : response($message, 422)->header('Content-Type', 'text/plain; charset=UTF-8');
        }

        // The form's "Prepared by" is the school's School Head, not the
        // Budget officer reading this copy — and the School Head of this
        // financial division, not the other high-school division's.
        $preparedBy = User::query()
            ->where('school_id', $school->id)
            ->withRole('user')
            ->orderBy('name')
            ->orderBy('username')
            ->get()
            ->first(fn(User $candidate): bool => $candidate->canAccessDivision($division));

        try {
            $bytes = WfpAllotmentXlsxExporter::bytes($school->id, $year, $preparedBy, $division, $includeSignatures);
        } catch (Throwable $exception) {
            report($exception);
            $message = 'The Excel workbook could not be generated. Please try again.';

            return $request->expectsJson()
                ? response()->json(['message' => $message], 500)
                : response($message, 500)->header('Content-Type', 'text/plain; charset=UTF-8');
        }

        // Bytes are built BEFORE the response (a streamed callback's return
        // value is discarded and would risk a 0-byte download).
        return response($bytes)
            ->header('Content-Type', WfpAllotmentXlsxExporter::CONTENT_TYPE)
            ->header('Content-Length', (string) strlen($bytes))
            ->header('Content-Disposition', 'attachment; filename="' . WfpAllotmentXlsxExporter::downloadName($year, $school->name, $includeSignatures) . '"');
    })->name('budget.per-line-item.export');

    /* ------------------------------------------------------------------
     * An uploaded WFP workbook — the archived file behind the superadmin's
     * "WFP Uploads" dashboard list.
     *
     * The owner downloads their own copy; an administrator downloads any
     * school's (that is what the list is for). The row must point at a file
     * that actually exists — a path to nothing 404s rather than handing
     * over an empty body.
     * ----------------------------------------------------------------- */

    Route::get('/wfp-submissions/{submission}/download', function (WfpSubmission $submission) {
        $user = Auth::user();
        abort_unless($user instanceof User, 404);
        abort_unless($submission->canBeDownloadedBy($user), 404);
        abort_unless($submission->hasFile(), 404);

        /** @var FilesystemAdapter $disk */
        $disk = Storage::disk('local');

        return $disk->download(
            $submission->file_path,
            $submission->fileDownloadName()
        );
    })->name('wfp.submission.download')->where('submission', '[0-9]+');

    /* ------------------------------------------------------------------
     * MEM → WFP generation — the School Head (SH) works here, scoped to
     * their school; the school's Bookkeeper reads the same pages.
     *
     * The Monthly Expenditure Matrix is the source of truth; the WFP is
     * generated from it. Every route re-checks the WFP gate AND that the
     * model belongs to the caller's own school — an account of another
     * school gets a 404 even with a crafted id. Reading a matrix uses
     * canBeViewedBy(); writing (the component's own actions) uses
     * managedBy(). `/template` is declared before `{matrix}` so "template"
     * is never read as an id (it would not match `[0-9]+` anyway, but the
     * order makes the intent explicit).
     * ----------------------------------------------------------------- */

    Route::get('/wfp/matrices', function () {
        $user = Auth::user();
        abort_unless($user instanceof User && ($user->canAccessWfp() || $user->canCheckLineItems()), 404);

        /** @var User $user */
        if ($user->canCheckLineItems()) {
            return view('budget.line-items');
        }

        return view('wfp.matrices.index');
    })->name('wfp.matrices.index');

    // The template is an authoring aid — it exists to bring new lines
    // into a matrix — so it follows the write gate, not the read one.
    // Delivered as .xlsx (not CSV) so columns open auto-fitted in Excel and
    // the account code stays as text instead of scientific notation.
    Route::get('/wfp/matrices/template', function () {
        $user = Auth::user();
        abort_unless($user instanceof User && $user->canManageWfp(), 404);

        return response(MemTemplateExporter::bytes())
            ->header('Content-Type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet')
            ->header('Content-Disposition', 'attachment; filename="'.MemTemplateExporter::downloadName().'"');
    })->name('wfp.matrices.template');

    // The whole SELECTED YEAR as one workbook: twelve worksheets (JAN…DEC),
    // each the month's printed form as it stands now. The school is taken from
    // the signed-in account — never from the query string — so this export
    // cannot be pointed at another school's plan, and the year is validated
    // against the same bounds the Add-year control uses. `signatures=with`
    // (the default) stamps the registered profile signatures of the workflow
    // signers; `signatures=without` leaves the signature bands empty. Declared
    // before `{matrix}` for the same reason /template is.
    //
    // Errors are returned as JSON (for an XHR caller) or plain text, never as
    // the HTML error page the browser could mistake for a workbook. The page
    // itself generates the download through the Livewire action; this route
    // is the same workbook by URL.
    Route::get('/wfp/matrices/export', function (Request $request) {
        $user = Auth::user();
        abort_unless($user instanceof User && $user->canAccessWfp(), 404);
        abort_if($user->school_id === null, 404);

        /** @var User $user */
        $raw = $request->query('year');
        $year = is_string($raw) && ctype_digit($raw) ? (int) $raw : 0;

        if ($year < MemYearInitializer::MIN_YEAR || $year > MemYearInitializer::MAX_YEAR) {
            $message = 'Choose a year between ' . MemYearInitializer::MIN_YEAR . ' and ' . MemYearInitializer::MAX_YEAR . ' to export.';

            return $request->expectsJson()
                ? response()->json(['message' => $message], 422)
                : response($message, 422)->header('Content-Type', 'text/plain; charset=UTF-8');
        }

        $signatureMode = $request->query('signatures', 'with');

        if (!is_string($signatureMode) || !in_array($signatureMode, ['with', 'without'], true)) {
            $message = 'Choose “with” or “without” for the e-signature export option.';

            return $request->expectsJson()
                ? response()->json(['message' => $message], 422)
                : response($message, 422)->header('Content-Type', 'text/plain; charset=UTF-8');
        }

        $includeSignatures = $signatureMode === 'with';

        try {
            $bytes = MemYearXlsxExporter::bytes(
                (int) $user->school_id,
                $year,
                $user->activeDivision(),
                $user,
                $includeSignatures,
            );
        } catch (Throwable $exception) {
            report($exception);
            $message = 'The Excel workbook could not be generated. Please try again.';

            return $request->expectsJson()
                ? response()->json(['message' => $message], 500)
                : response($message, 500)->header('Content-Type', 'text/plain; charset=UTF-8');
        }

        return response($bytes)
            ->header('Content-Type', MemYearXlsxExporter::CONTENT_TYPE)
            ->header('Content-Length', (string) strlen($bytes))
            ->header('Content-Disposition', 'attachment; filename="' . MemYearXlsxExporter::downloadName($year, $includeSignatures) . '"');
    })->name('wfp.matrices.year-export');

    // The matrix as the printed DepEd form — a .xlsx BUILT from the lines as
    // they stand (a MEM has no archived file to serve). Declared before
    // {matrix} for the same reason /template is. Reading the form is reading
    // the plan, so the view gate (canBeViewedBy) applies, not the write one.
    Route::get('/wfp/matrices/{matrix}/export', function (MonthlyExpenditureMatrix $matrix) {
        $user = Auth::user();
        abort_unless($user instanceof User && $matrix->canBeViewedBy($user), 404);

        /** @var User $user */
        $preparedBy = $user->canManageWfp()
            ? $user
            : User::query()
                ->where('school_id', $matrix->school_id)
                ->withRole('user')
                ->orderBy('name')
                ->orderBy('username')
                ->get()
                ->first(fn(User $candidate): bool => $candidate->canAccessDivision($matrix->schoolDivision()));

        $bytes = MemXlsxExporter::bytes($matrix, $preparedBy);

        return response($bytes)
            ->header('Content-Type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet')
            ->header('Content-Length', (string) strlen($bytes))
            ->header('Content-Disposition', 'attachment; filename="' . MemXlsxExporter::downloadName($matrix) . '"');
    })->name('wfp.matrices.export')->where('matrix', '[0-9]+');

    // The Add-a-line duplicate checker's search, called by the modal's
    // suggestion panel as the description is typed. The matrix is the WHOLE
    // boundary — a line in another month or another school is never a match.
    // Read-shaped (canBeViewedBy), like /export: the panel is advisory, and
    // saveLineFromModal() re-checks server-side before anything is written.
    // The query is capped at the field's own limit; short input answers with
    // an empty list rather than an error.
    Route::get('/wfp/matrices/{matrix}/duplicate-check', function (MonthlyExpenditureMatrix $matrix, Request $request) {
        $user = Auth::user();
        abort_unless($user instanceof User && $matrix->canBeViewedBy($user), 404);

        $query = $request->query('q');
        $query = is_string($query) ? mb_substr($query, 0, MemDuplicateChecker::MAX_QUERY_LENGTH) : '';

        $exclude = $request->query('exclude');
        $exclude = is_string($exclude) && ctype_digit($exclude) ? (int) $exclude : null;

        return response()->json([
            'matches' => MemDuplicateChecker::find($matrix, $query, $exclude),
        ]);
    })->name('wfp.matrices.duplicate-check')->where('matrix', '[0-9]+');

    // The editor page: the School Head's write surface, opened read-only by
    // the school's Bookkeeper. The write gate lives inside the component —
    // mount() only opens it (canBeViewedBy), and every mutating action
    // re-checks managedBy().
    Route::get('/wfp/matrices/{matrix}', function (MonthlyExpenditureMatrix $matrix) {
        $user = Auth::user();
        abort_unless($user instanceof User && $matrix->canBeViewedBy($user), 404);

        return view('wfp.matrices.edit', ['matrix' => $matrix]);
    })->name('wfp.matrices.edit')->where('matrix', '[0-9]+');

    /* ------------------------------------------------------------------
     * Per Line Item Expenditure — the School Head reads their own school's
     * copy; the school's Bookkeeper reads the same copy (and signs the
     * check on it — a component action, not a route).
     *
     * The annual MOOE allotment the school's Monthly Expenditure Matrices
     * add up to, read as the printed form: a month-by-month budget column
     * beside the year's lines rolled up per account code, with each line's
     * share of the grand total. It is DERIVED on every load — there is no
     * report to generate and nothing to go stale. Scope is the signed-in
     * account's own school, and the guard is the same canAccessWfp() gate
     * every other WFP route uses.
     * ----------------------------------------------------------------- */

    Route::get('/wfp/line-items', function () {
        $user = Auth::user();
        abort_unless($user instanceof User && ($user->canAccessWfp() || $user->canCheckLineItems()), 404);

        /** @var User $user */
        if ($user->canCheckLineItems()) {
            return view('budget.per-line-item');
        }

        return view('wfp.line-items');
    })->name('wfp.lineitems.index');

    // The same report as an .xlsx — the printed form with auto-fit columns.
    // The year comes from the query string, and is resolved against the
    // caller's OWN school's matrices: a crafted ?year= reports on the newest
    // year the school actually has rather than on another school's figures.
    // An SH with no school has no report to export, so it is a 404.
    // `signatures=with` (the default) stamps the registered profile
    // signatures of the workflow signers; `signatures=without` leaves the
    // signature bands empty for wet signing.
    Route::get('/wfp/line-items/export', function (Request $request) {
        $user = Auth::user();
        abort_unless($user instanceof User && $user->canAccessWfp(), 404);
        abort_if($user->school_id === null, 404);

        /** @var User $user */
        $schoolId = (int) $user->school_id;
        $division = $user->activeDivision();
        $year = WfpAllotment::resolveYear($schoolId, (int) $request->query('year'), $division);

        $includeSignatures = WfpAllotmentXlsxExporter::includesSignatures($request->query('signatures', 'with'));

        if ($includeSignatures === null) {
            $message = 'Choose "with" or "without" for the e-signature export option.';

            return $request->expectsJson()
                ? response()->json(['message' => $message], 422)
                : response($message, 422)->header('Content-Type', 'text/plain; charset=UTF-8');
        }

        try {
            $bytes = WfpAllotmentXlsxExporter::bytes($schoolId, $year, $user, $division, $includeSignatures);
        } catch (Throwable $exception) {
            report($exception);
            $message = 'The Excel workbook could not be generated. Please try again.';

            return $request->expectsJson()
                ? response()->json(['message' => $message], 500)
                : response($message, 500)->header('Content-Type', 'text/plain; charset=UTF-8');
        }

        // Bytes are built BEFORE the response (a streamed callback's return
        // value is discarded and would risk a 0-byte download).
        return response($bytes)
            ->header('Content-Type', WfpAllotmentXlsxExporter::CONTENT_TYPE)
            ->header('Content-Length', (string) strlen($bytes))
            ->header('Content-Disposition', 'attachment; filename="' . WfpAllotmentXlsxExporter::downloadName($year, null, $includeSignatures) . '"');
    })->name('wfp.lineitems.export');

    // The generated-plan page: the School Head's editor, opened read-only by
    // the school's Bookkeeper. Like the matrix page, mount() uses the view
    // gate and every mutating action re-checks managedBy().
    Route::get('/wfp/plans/{plan}', function (WfpPlan $plan) {
        $user = Auth::user();
        abort_unless($user instanceof User && $plan->canBeViewedBy($user), 404);

        return view('wfp.plan', ['plan' => $plan]);
    })->name('wfp.plans.edit')->where('plan', '[0-9]+');

    // The generated WFP as a patched copy of the official template. The
    // patching itself lives in WfpPlanExporter, which the "Generate and
    // Download WFP" button shares — both must hand back the same workbook.
    // The two export modes use the same plan and template. Signature images
    // are sourced only from the existing workflow records and profile
    // signatures; the unsigned copy leaves those blocks blank.
    // Bytes are built BEFORE the response (a streamed callback's return value
    // is discarded and would risk a 0-byte download).
    Route::get('/wfp/plans/{plan}/export', function (WfpPlan $plan) {
        $user = Auth::user();
        abort_unless(
            $user instanceof User
            && (($user->canManageWfp() && $plan->managedBy($user))
                || (($user->canCheckLineItems() || $user->canApproveWfp()) && $plan->canBeViewedBy($user))),
            404,
        );
        abort_unless(WfpTemplate::exists(), 404);

        /** @var User $user */
        $signatureMode = request()->query('signatures', 'with');
        abort_unless(is_string($signatureMode) && in_array($signatureMode, ['with', 'without'], true), 404);
        $includeSignatures = $signatureMode === 'with';

        $preparedBy = $user->canManageWfp()
            ? $user
            : User::query()
                ->where('school_id', $plan->school_id)
                ->withRole('user')
                ->orderBy('name')
                ->orderBy('username')
                ->get()
                ->first(fn(User $candidate): bool => $candidate->canAccessDivision($plan->schoolDivision()));

        try {
            $bytes = WfpPlanExporter::bytes($plan, $includeSignatures, $preparedBy);
        } catch (RuntimeException $e) {
            // The template could not be read: say so rather than emit a
            // guessed workbook the SH cannot open.
            abort(404, $e->getMessage());
        }

        WfpExportAudit::record($user, $plan, (int) $plan->year, $includeSignatures);
        $filename = sprintf('WFP_CY%d_%s.xlsx', $plan->year, $includeSignatures ? 'Signed' : 'Unsigned');

        return response($bytes)
            ->header('Content-Type', WfpPlanExporter::CONTENT_TYPE)
            ->header('Content-Length', (string) strlen($bytes))
            ->header('Content-Disposition', 'attachment; filename="' . $filename . '"');
    })->name('wfp.plans.export')->where('plan', '[0-9]+');

    // MOV uploads: the staff member's Means of Verification checklist —
    // Part → Category → MOV → the document they attached to it. A separate
    // page from the OPCR upload on purpose: this is the standing evidence
    // set, not the cycle's form.
    Route::get('/movs', function () {
        $user = Auth::user();
        abort_if($user instanceof User && !$user->canAccessStaffPages(), 404);

        return view('mov.index');
    })->name('mov.index');

    // A MOV document, opened in the browser. Images and PDFs render
    // inline; anything else (a .docx) is handed over as a download, because
    // no browser can display it.
    Route::get('/movs/{mov}/view', function (UserMov $mov) {
        /** @var FilesystemAdapter $disk */
        $disk = Storage::disk(config('mov.disk', 'local'));

        abort_unless($mov->canBeAccessedBy(Auth::user()), 403);
        abort_unless($mov->fileExists(), 404);

        $inline = str_starts_with((string) $mov->mime_type, 'image/')
            || $mov->mime_type === 'application/pdf'
            // Some upload paths report a generic type for a PDF, so the
            // name is consulted too: this only decides whether the browser
            // previews the file or downloads it.
            || in_array(
                strtolower(pathinfo((string) $mov->original_name, PATHINFO_EXTENSION)),
                ['pdf', 'jpg', 'jpeg', 'png', 'gif', 'webp'],
                true,
            );

        $response = $disk->response($mov->stored_path, $mov->downloadName());

        // The streamed/binary response defaults to "attachment" and ignores
        // a plain header, so the disposition is rebuilt here.
        $response->headers->set(
            'Content-Disposition',
            $response->headers->makeDisposition(
                $inline ? ResponseHeaderBag::DISPOSITION_INLINE : ResponseHeaderBag::DISPOSITION_ATTACHMENT,
                $mov->downloadName(),
            ),
        );

        return $response;
    })->name('mov.view')->where('mov', '[0-9]+');

    Route::get('/movs/{mov}/preview', function (UserMov $mov) {
        /** @var FilesystemAdapter $disk */
        $disk = Storage::disk(config('mov.disk', 'local'));

        abort_unless($mov->canBeAccessedBy(Auth::user()), 403);
        abort_unless($mov->fileExists(), 404);

        $extension = strtolower(pathinfo($mov->downloadName(), PATHINFO_EXTENSION));
        $inlineTypes = [
            'pdf' => 'application/pdf',
            'jpg' => 'image/jpeg',
            'jpeg' => 'image/jpeg',
            'png' => 'image/png',
            'webp' => 'image/webp',
        ];

        if (isset($inlineTypes[$extension])) {
            $response = $disk->response($mov->stored_path, $mov->downloadName());
            $response->headers->set('Content-Type', $inlineTypes[$extension]);
            $response->headers->set(
                'Content-Disposition',
                $response->headers->makeDisposition(
                    ResponseHeaderBag::DISPOSITION_INLINE,
                    $mov->downloadName()
                )
            );
            $response->headers->set('X-Content-Type-Options', 'nosniff');

            return $response;
        }

        return response()
            ->view('mov.preview', ['preview' => MovEvidencePreview::for($mov)])
            ->header('Content-Type', 'text/html; charset=UTF-8')
            ->header('X-Content-Type-Options', 'nosniff')
            ->header('Content-Security-Policy', "default-src 'none'; style-src 'unsafe-inline'; base-uri 'none'; form-action 'none'; frame-ancestors 'self'");
    })->name('mov.preview')->where('mov', '[0-9]+');

    // The same file as a download. Owner, superadmin, or the currently
    // assigned full-OPCRF validator may access it; the storage path is never
    // exposed and never lives under a public URL.
    Route::get('/movs/{mov}/download', function (UserMov $mov) {
        /** @var FilesystemAdapter $disk */
        $disk = Storage::disk(config('mov.disk', 'local'));

        abort_unless($mov->canBeAccessedBy(Auth::user()), 403);
        abort_unless($mov->fileExists(), 404);

        return $disk->download($mov->stored_path, $mov->downloadName());
    })->name('mov.download')->where('mov', '[0-9]+');
});
