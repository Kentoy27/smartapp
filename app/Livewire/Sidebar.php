<?php

namespace App\Livewire;

use App\Models\AipPlan;
use App\Models\MovCategory;
use App\Models\MovPart;
use App\Models\MovRequirement;
use App\Models\OpcrfSubmission;
use App\Models\User;
use App\Models\UserMov;
use App\Models\WfpPlan;
use App\Http\Controllers\OsdsResourceController;
use App\Support\SchoolDivision;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Computed;
use Livewire\Attributes\On;
use Livewire\Component;

/**
 * Live sidebar navigation.
 *
 * Rendered through Livewire so it reacts to app state without a full page
 * reload: the active item is highlighted with wire:current (kept in sync on
 * every navigate), and the component listens for events emitted by the
 * pages it links to — the Users table announces changes via `users-refreshed`.
 *
 * Items are derived and sorted (see items()), so a new destination is added
 * by one entry here and slots itself into reading order. An item may carry
 * `children`: a dropdown of the sections of that page, which may nest. The
 * MOV checklist is the Part → Category → KRA → MOV case, built from
 * the same catalogue rows the checklist page renders, so the navigation can
 * never offer a MOV the page does not have. An item may also carry a
 * `panel`: the control shown above its dropdown (the MOV checklist's search
 * box).
 *
 * Nothing here polls. A poll re-renders the navigation on a timer, and a
 * re-render replaces the row the pointer is on — the click lands on a node
 * that is no longer in the document and is silently dropped, which reads as
 * a dropdown that does not work. The counts this component shows are pushed
 * to it by events instead (see the #[On] handlers below).
 */
class Sidebar extends Component
{
    /**
     * The navigation, and every badge on it, is the signed-in user's.
     *
     * The login page is a bare view that does not use the dashboard
     * layout, so refusing a guest here costs nothing and stops the
     * navigation rendering around nobody's session.
     */
    public function mount(): void
    {
        abort_unless(Auth::check(), 404);

        // The active WFP division opens on arrival; dual-division School
        // Heads get one group per division, and so do the Budget office and
        // the Bookkeeper: their WFP navigation is one group per division
        // instead of a toggle bar.
        $user = Auth::user();
        $wfpPath = 'wfp';

        if ($user?->canSwitchDivision() && ($user?->canAccessWfp() || $user?->isBudgetRole() || $user?->isBookkeeperRole())) {
            $wfpPath = 'wfp-'.strtolower($user->activeDivision());
        }

        $this->openGroups[$wfpPath] = true;

        if (! request()->routeIs('mov.index')) {
            return;
        }

        // The MOV dropdown opens on the page it navigates, and points at the
        // section the URL is on — so arriving anywhere, from any link, typed
        // or pasted, shows where you are.
        $this->openGroups['movs'] = true;

        $requested = request()->query('category');

        // A section that is not on the checklist (a stale link, a category
        // retired from the config) is not a place to point at: the page shows
        // everything, so the dropdown points at "All" too.
        $this->movSection = $requested === null || $requested === ''
            || MovCategory::query()->active()->whereKey($requested)->exists()
            ? (string) ($requested ?? 'all')
            : 'all';

        // The MOV the URL is on (`/movs?mov=101`), which is how the tree
        // marks the line the page is showing. A requirement that is not on
        // the checklist marks nothing rather than marking a wrong MOV.
        $requestedMov = request()->query('mov');

        $this->movFocus = $requestedMov !== null && $requestedMov !== ''
            && MovRequirement::query()->active()->whereKey($requestedMov)->exists()
            ? (string) $requestedMov
            : null;

        if ($this->movFocus !== null) {
            $requirement = MovRequirement::query()
                ->active()
                ->with('category.part')
                ->find((int) $this->movFocus);

            if ($requirement?->category?->part !== null) {
                $partId = $requirement->category->part->id;
                $this->movOpenParts[$partId] = true;
                $this->movOpenCategories[$partId.':'.$requirement->category->id] = true;

                if ($requirement->kra_label !== null && trim($requirement->kra_label) !== '') {
                    $this->movOpenKras[$this->kraNodeKey($requirement->category->id, $requirement->kra_label)] = true;
                }
            }
        }

        if ($this->movSection !== 'all') {
            $category = MovCategory::query()
                ->active()
                ->with('part')
                ->find((int) $this->movSection);

            if ($category?->part !== null) {
                $this->movOpenParts[$category->part->id] = true;
                $this->movOpenCategories[$category->part->id.':'.$category->id] = true;
            }
        }
    }

    /**
     * Which item's dropdown is open, by its path.
     *
     * @var array<string, true>
     */
    public array $openGroups = [];

    /**
     * Which MOV section the checklist page is showing: 'all', a category id
     * as a string, or null when this page is not the MOV checklist at all.
     *
     * A string, because the sections are matched by identity rather than by
     * truthiness — section 0 must not read as "nothing selected".
     *
     * It is read from the URL on arrival and never changed afterwards: the
     * rail on the checklist page and the dropdown's category arrows are
     * links, so moving to another section is a navigation and this component
     * is built again pointing at the new one. 'all' means the whole checklist
     * is on screen, which the dropdown now marks by marking nothing: it
     * carries no entry for the state the page opens in.
     */
    public ?string $movSection = null;

    /**
     * Which Parts of the MOV tree are open in the sidebar, by id.
     *
     * @var array<int, true>
     */
    public array $movOpenParts = [];

    /**
     * Which categories are open, keyed "part:category".
     *
     * @var array<string, true>
     */
    public array $movOpenCategories = [];

    /**
     * Which KRA groups are open, keyed by their category and label.
     *
     * @var array<string, true>
     */
    public array $movOpenKras = [];

    /**
     * The MOV the page is on (`?mov=`), as a string, or null when it is not
     * on one — which also covers a requirement that has since been retired.
     */
    public ?string $movFocus = null;

    /**
     * Number of accounts, shown as a live badge on the Users item.
     */
    public ?int $usersCount = null;

    /**
     * Number of OPCRF submissions still awaiting the superadmin's approval,
     * shown as a live badge on the superadmin OPCRF item.
     */
    public ?int $opcrfCount = null;

    /**
     * Number of AIP submissions still awaiting the superadmin's approval,
     * shown as a live badge on the superadmin Review AIP item.
     */
    public ?int $aipCount = null;

    /**
     * Number of WFPs submitted and still awaiting the Superadmin's final
     * decision, shown as a live badge on the WFP Final Approvals item.
     */
    public ?int $wfpApprovalCount = null;

    /**
     * The navigation items, in the order they are listed.
     *
     * Role checks decide which items exist. Each item's section and order
     * keep the navigation grouped consistently across roles.
     */
    #[Computed]
    public function items(): array
    {
        $items = [
            [
                'label' => 'Dashboard',
                'route' => 'home',
                'path' => 'home',
                'icon' => 'layout-dashboard',
                'section' => 'Main',
                'order' => 1,
            ],
        ];

        if (Auth::user()?->hasAdminAccess()) {
            $items[] = [
                'label' => 'AIP Review',
                'route' => 'aip.review',
                'path' => 'aip-review',
                'icon' => 'file-spreadsheet',
                'section' => 'Reviews',
                'order' => 2,
            ];

            $items[] = [
                'label' => 'OPCRF',
                'route' => 'opcrf.review',
                'path' => 'opcrf-review',
                'icon' => 'eye',
                'badge' => $this->opcrfCount,
                // The badge's tooltip, per item — the wording is the item's
                // own, not inferred from its path.
                'badge_title' => '%d submissions to review',
                'section' => 'Reviews',
                'order' => 3,
            ];

            // Both superadmin OPCRF tools remain available under Operations.
            $items[] = [
                'label' => 'OPCRF Schedule',
                'route' => 'opcrf.schedule',
                'path' => 'opcrf-schedule',
                'icon' => 'calendar',
                'section' => 'Operations',
                'order' => 5,
            ];

            // School Allotments: the ceiling each School Head may consume
            // through their Monthly Expenditure Matrices. It belongs beside
            // the WFP review list because it is the same money read as a
            // budget rather than as an uploaded plan.
            $items[] = [
                'label' => 'School Allotments',
                'route' => 'budget.allotments.index',
                'path' => 'budget-allotments',
                'icon' => 'wallet',
                'section' => 'Operations',
                'order' => 7,
            ];

            if (Auth::user()?->canAccessSip()) {
                $items[] = [
                    'label' => 'SIP Records',
                    'route' => 'sip.index',
                    'path' => 'sip',
                    'icon' => 'school',
                    'section' => 'Operations',
                    'order' => 8,
                ];
            }

            // WFP Final Approvals: the Superadmin's queue of Budget-certified
            // plans submitted by the School Heads. Only the Superadmin may
            // decide one, so the item is absent for administrators.
            if (Auth::user()?->canApproveWfp()) {
                $items[] = [
                    'label' => 'WFP Final Approvals',
                    'route' => 'wfp.approvals.index',
                    'path' => 'wfp-approvals',
                    'icon' => 'check-circle',
                    'badge' => $this->wfpApprovalCount,
                    'badge_title' => '%d WFPs awaiting final approval',
                    'section' => 'Reviews',
                    'order' => 4,
                ];
            }

            if (Auth::user()?->canManageUsersAndSchools()) {
                $items[] = [
                    'label' => 'Districts & Schools',
                    'route' => 'districts.index',
                    'path' => 'districts',
                    'icon' => 'school',
                    'section' => 'Administration',
                    'order' => 9,
                ];

                $items[] = [
                    'label' => 'Users',
                    'route' => 'users.index',
                    'path' => 'users',
                    'icon' => 'users-round',
                    'badge' => $this->usersCount,
                    'badge_title' => '%d accounts',
                    'section' => 'Administration',
                    'order' => 10,
                ];
            }

            // Account Classifications: the RCA / UACS master data. It belongs
            // to the Administrator side only — superadmins do not carry it in
            // their own navigation, so it is gated on the same check as the
            // Users / Districts items above.
            if (Auth::user()?->canManageUsersAndSchools()) {
                $items[] = [
                    'label' => 'Account Classifications',
                    'route' => 'account-classifications.index',
                    'path' => 'account-classifications',
                    'icon' => 'file-text',
                    'section' => 'Administration',
                    'order' => 11,
                ];

                // WFP Setup: the administrator's lookup library and activity
                // templates behind the Work and Financial Plan.
                $items[] = [
                    'label' => 'WFP Setup',
                    'route' => 'wfp.setup.index',
                    'path' => 'wfp-setup',
                    'icon' => 'settings',
                    'section' => 'Administration',
                    'order' => 12,
                ];

                // School Division Mapping: where existing (pre-division)
                // financial records are explicitly assigned to Junior High or
                // Senior High — nothing is ever assigned automatically.
                $items[] = [
                    'label' => 'School Division Mapping',
                    'route' => 'division-mapping.index',
                    'path' => 'division-mapping',
                    'icon' => 'arrow-right-left',
                    'section' => 'Administration',
                    'order' => 13,
                ];
            }
        } elseif (Auth::user()?->isBudgetRole()) {
            // No "Review AIP" entry here: the Budget office's navigation is
            // its financial workspace alone. The queue stays open to the role
            // (User::canReviewAip()) and its dashboard card links to it, so
            // this is navigation, not a boundary.
            //
            // The budget side of the WFP workflow is one group, like the
            // School Head's: the plans the schools uploaded, the ceiling the
            // Budget office sets, the per-line detail checked against both,
            // and the printed annual report the School Head reads. All four
            // are plain links one level down, and the group opens by default
            // (see mount()).
            // One WFP group per division the Budget office oversees — like the
            // School Head's navigation, every division is visible at once, so
            // there is no toggle bar to switch division access from.
            $children = [
                [
                    'key' => 'budget-wfp-plans',
                    'label' => 'Work & Financial Plan',
                    'title' => 'Review the Work and Financial Plans the schools uploaded',
                    'url' => route('wfp.submissions.index'),
                    'route' => 'wfp.submissions.*',
                ],
                [
                    'key' => 'budget-wfp-signoffs',
                    'label' => 'WFP Sign-offs',
                    'title' => 'View and sign the WFP sections assigned to your role',
                    'url' => route('wfp.index'),
                    'route' => 'wfp.index',
                ],
                [
                    'key' => 'budget-allotments',
                    'label' => 'School Allotments',
                    'title' => 'Set and certify each school\'s annual allotment',
                    'url' => route('budget.allotments.index'),
                    'route' => 'budget.allotments.*',
                ],
                [
                    'key' => 'budget-line-items',
                    'label' => 'Monthly Expenditure',
                    'title' => 'Every school\'s expenditure lines, per line item, read-only',
                    'url' => route('budget.lineitems.index'),
                    'route' => 'budget.lineitems.*',
                ],
                // The printed annual report those lines add up to: the same
                // form the School Head reads, per school. It sits last
                // because it is what the pages above it produce.
                [
                    'key' => 'budget-line-item-allotment',
                    'label' => 'Per Line Item Expenditure',
                    'title' => 'A school\'s annual MOOE allotment, allocated per line item or object of expenditure',
                    'url' => route('budget.per-line-item.index'),
                    'route' => 'budget.per-line-item.*',
                ],
            ];

            $divisions = Auth::user()->authorizedDivisions();
            $hasMultipleDivisions = count($divisions) > 1;

            foreach ($divisions as $division) {
                $suffix = SchoolDivision::sidebarSuffix($division);
                $divisionChildren = $children;

                foreach ($divisionChildren as &$child) {
                    $child['label'] .= $suffix;
                }
                unset($child);

                $items[] = [
                    'label' => 'WFP'.$suffix,
                    'route' => 'wfp.submissions.index',
                    // The group lights up on any page it holds, including the
                    // Budget-only pages that do not start with `wfp.`.
                    'active' => ['wfp.submissions.*', 'budget.*'],
                    'path' => $hasMultipleDivisions ? 'wfp-'.strtolower($division) : 'wfp',
                    'division' => $division,
                    'icon' => 'chart-column',
                    'section' => 'Files',
                    'order' => 14,
                    'children' => $divisionChildren,
                ];
            }
        } elseif (Auth::user()?->isBookkeeperRole()) {
            // The Bookkeeper works the same checking pages the Budget office
            // does — the Monthly Expenditure lines and the annual Per Line
            // Item Expenditure report, where the check is signed — narrowed
            // to the schools on its assignment list, so the group mirrors the
            // Budget office's without the Budget-only destinations
            // (uploaded-plan review, allotment setting and certification).
            // No OPCRF, MOV or AIP destination exists for the role; the pages
            // it lacks are refused by their own guards, not by this absence.
            //
            // One WFP group per division the Bookkeeper may work in — like
            // the Budget office's navigation, every division is visible at
            // once, so there is no toggle bar to switch division access from.
            $children = [
                [
                    'key' => 'bookkeeper-wfp-signoffs',
                    'label' => 'WFP Sign-offs',
                    'title' => 'View and sign the WFP sections for your assigned schools',
                    'url' => route('wfp.index'),
                    'route' => 'wfp.index',
                ],
                [
                    'key' => 'budget-line-items',
                    'label' => 'Monthly Expenditure',
                    'title' => 'Every school\'s expenditure lines, per line item, read-only — the account titles and codes you check',
                    'url' => route('budget.lineitems.index'),
                    'route' => 'budget.lineitems.*',
                ],
                // The report that carries the check: each school's year
                // rolled up per account code, and the "Checked as to the
                // Correctness of Account Titles and Codes" signatory.
                [
                    'key' => 'budget-line-item-allotment',
                    'label' => 'Per Line Item Expenditure',
                    'title' => 'Read each school\'s annual MOOE allotment report and sign it as checked',
                    'url' => route('budget.per-line-item.index'),
                    'route' => 'budget.per-line-item.*',
                ],
                /*
                // The generated plan itself, read-only: the School Head's
                // Excel-based generation of the WFP, seen from the
                // Bookkeeper's side so the account titles and codes can be
                // checked against the plan that carries them. It sits last
                // because it is the document the pages above it produce.
                [
                    'key' => 'bookkeeper-wfp-preview',
                    'label' => 'WFP Preview',
                    'title' => 'Preview the generated Work and Financial Plan of your assigned schools',
                    'url' => route('wfp.preview.index'),
                    'route' => 'wfp.preview.index',
                ],
                */
            ];

            $divisions = Auth::user()->authorizedDivisions();
            $hasMultipleDivisions = count($divisions) > 1;

            foreach ($divisions as $division) {
                $suffix = SchoolDivision::sidebarSuffix($division);
                $divisionChildren = $children;

                foreach ($divisionChildren as &$child) {
                    $child['label'] .= $suffix;
                }
                unset($child);

                $items[] = [
                    'label' => 'WFP'.$suffix,
                    'route' => 'budget.lineitems.index',
                    // The group lights up on any page it holds, like the
                    // Budget office's copy of it.
                    'active' => ['budget.*', 'wfp.index', 'wfp.preview.index'],
                    'path' => $hasMultipleDivisions ? 'wfp-'.strtolower($division) : 'wfp',
                    'division' => $division,
                    'icon' => 'chart-column',
                    'section' => 'Files',
                    'order' => 14,
                    'children' => $divisionChildren,
                ];
            }
        } elseif (Auth::user()?->isPsdsRole()) {
            // Both PSDS monitoring views are read-only and district-scoped.
            $items[] = [
                'label' => 'School Submission Monitoring',
                'route' => 'psds.monitoring',
                'path' => 'psds-monitoring',
                'icon' => 'eye',
                'section' => 'Files',
                'order' => 10,
            ];
            $items[] = [
                'label' => 'MOV Monitoring',
                'route' => 'psds.mov-monitoring',
                'path' => 'psds-mov-monitoring',
                'icon' => 'file-text',
                'section' => 'Files',
                'order' => 11,
            ];
        } else {
            // The SDS Viewer/Validator uses the OPCRF review queue; the
            // School Head status page remains available from that page.
            if (Auth::user()?->canViewOpcrfParts()) {
                $items[] = [
                    'label' => 'OPCRF',
                    'route' => Auth::user()?->canReviewAllOpcrfSubmissions() ? 'opcrf.review' : 'opcrf.index',
                    'path' => Auth::user()?->canReviewAllOpcrfSubmissions() ? 'opcrf-review' : 'opcrf',
                    'icon' => Auth::user()?->canReviewAllOpcrfSubmissions() ? 'eye' : 'eye',
                    'section' => 'Files',
                    'order' => 10,
                ];
            }

            if (Auth::user()?->canReviewWfp()) {
                $items[] = [
                    'label' => 'WFP Review',
                    'route' => 'wfp.submissions.index',
                    'path' => 'wfp-submissions',
                    'icon' => 'chart-column',
                    'section' => 'Files',
                    'order' => 11,
                ];
            }

            // School Heads author their school's AIP; reviewers use the
            // separate division-wide AIP Review page below.
            if (Auth::user()?->canAccessAip()) {
                $items[] = [
                    'label' => 'AIP',
                    'route' => 'aip.index',
                    'path' => 'aip',
                    'icon' => 'file-spreadsheet',
                    'section' => 'Files',
                    'order' => 9,
                ];
            }

            if (Auth::user()?->canReviewAllOpcrfSubmissions()) {
                $items[] = [
                    'label' => 'AIP Review',
                    'route' => 'aip.review',
                    'path' => 'aip-review',
                    'icon' => 'file-spreadsheet',
                    'section' => 'Files',
                    'order' => 9,
                ];

            }

            if (Auth::user()?->canAccessSip()) {
                $items[] = [
                    'label' => 'SIP',
                    'route' => 'sip.index',
                    'path' => 'sip',
                    'icon' => 'school',
                    'section' => 'Files',
                    'order' => 12,
                ];
            }

            // School Heads upload their own evidence against the standing
            // MOV checklist; reviewers do not need this upload navigation.
            if (Auth::user()?->canAccessAip()) {
                $items[] = [
                    'label' => 'MOV',
                    'route' => 'mov.index',
                    'path' => 'movs',
                    'icon' => 'upload',
                    'section' => 'MOV',
                    'order' => 20,
                    'panel' => 'mov',
                    'children' => $this->movTree(),
                ];
            }

            // Account Classifications is an administrative page (see the
            // hasAdminAccess() branch above), so it is not offered to staff.

            // WFP is for the School Head (SH) role only — hidden from the
            // SDS Viewer, and unreachable by URL regardless (route guard).
            // It is one workflow on three pages, so it is one group: the
            // matrix the lines are entered in, the plan generated from them,
            // and the annual allotment report they add up to. All three are
            // plain links one level down (no tree of their own), and the
            // group opens by default (see mount()).
            if (Auth::user()?->canAccessWfp()) {
                $children = [
                    // The matrix is where the lines are entered: the
                    // source of truth, so it comes first.
                    [
                        'key' => 'wfp-matrices',
                        'label' => 'Monthly Expenditure Matrix',
                        'title' => 'The source of truth the WFP is generated from',
                        'url' => route('wfp.matrices.index'),
                        'route' => 'wfp.matrices.*',
                    ],
                    // The report the matrices add up to: the year's lines
                    // rolled up per account code, as the printed form.
                    [
                        'key' => 'wfp-line-items',
                        'label' => 'Per Line Item Expenditure',
                        'title' => 'Your school\'s annual MOOE allotment, allocated per line item or object of expenditure',
                        'url' => route('wfp.lineitems.index'),
                        'route' => 'wfp.lineitems.*',
                    ],
                    // The plan generated from the matrix sits last: it is
                    // the document the pages above it produce.
                    [
                        'key' => 'wfp-plans',
                        'label' => 'Work & Financial Plan',
                        'title' => 'Download, upload and review your school\'s Work and Financial Plan',
                        'url' => route('wfp.index'),
                        'route' => 'wfp.index',
                    ],
                ];

                $divisions = Auth::user()->authorizedDivisions();
                $hasMultipleDivisions = count($divisions) > 1;

                foreach ($divisions as $division) {
                    $suffix = SchoolDivision::sidebarSuffix($division);
                    $divisionChildren = $children;

                    foreach ($divisionChildren as &$child) {
                        $child['label'] .= $suffix;
                    }
                    unset($child);

                    $items[] = [
                        'label' => 'WFP'.$suffix,
                        'route' => 'wfp.index',
                        'active' => 'wfp.*',
                        'path' => $hasMultipleDivisions ? 'wfp-'.strtolower($division) : 'wfp',
                        'division' => $division,
                        'icon' => 'chart-column',
                        'section' => 'Files',
                        'order' => 11,
                        'children' => $divisionChildren,
                    ];
                }
            }
        }

        $user = Auth::user();
        if ($user instanceof User && OsdsResourceController::canAccessResources($user)) {
            $resourceOrder = 30;

            foreach (OsdsResourceController::sidebarResources() as $path => $resource) {
                $items[] = [
                    'label' => $resource['title'],
                    'route' => $resource['route'],
                    'path' => 'resources-'.$path,
                    'icon' => 'file-text',
                    'section' => 'Resources',
                    'order' => $resourceOrder++,
                ];
            }
        }

        // Budget users share a single navigation group, so its financial
        // destinations follow the division selected in the sidebar switcher.
        $suffix = SchoolDivision::sidebarSuffix(
            Auth::user()?->activeDivision() ?? SchoolDivision::ELEMENTARY,
        );

        if ($suffix !== '') {
            foreach ($items as $index => $item) {
                if (($item['path'] ?? null) === 'wfp' && ! isset($item['division'])) {
                    $items[$index]['label'] = ($item['label'] ?? '').$suffix;
                }

                foreach (($item['children'] ?? []) as $childIndex => $child) {
                    // A group that already carries a division suffixed its
                    // own children when it was built (one group per
                    // division); the active-division suffix below is only
                    // for the single division-switcher group.
                    if (isset($item['division'])) {
                        continue;
                    }

                    $key = (string) ($child['key'] ?? '');

                    if (str_starts_with($key, 'wfp-') || str_starts_with($key, 'budget-')) {
                        $items[$index]['children'][$childIndex]['label'] = ($child['label'] ?? '').$suffix;
                    }
                }
            }
        }

        usort($items, function (array $a, array $b): int {
            $rankA = $a['order'] ?? PHP_INT_MAX;
            $rankB = $b['order'] ?? PHP_INT_MAX;

            if ($rankA !== $rankB) {
                return $rankA <=> $rankB;
            }

            // Natural + case-insensitive so items slot in reading order and
            // numbered labels ("Report 2" before "Report 10") sort as a
            // human reads.
            return strnatcasecmp($a['label'], $b['label']);
        });

        return $items;
    }

    /**
     * Open or close one item's dropdown.
     *
     * Only one at a time: these are page sections, and a navigation that
     * can be half-open twice is harder to read than one that collapses.
     */
    public function toggleGroup(string $path): void
    {
        if (isset($this->openGroups[$path])) {
            unset($this->openGroups[$path]);
        } else {
            $this->openGroups = [$path => true];
        }
    }

    public function selectWfpDivision(string $division): void
    {
        $user = Auth::user();
        abort_unless(
            $user?->canAccessDivision($division)
            && ($user?->canAccessWfp() || $user?->canManageAllotments() || $user?->isBookkeeperRole()),
            404,
        );

        $path = $user->canSwitchDivision() ? 'wfp-'.strtolower($division) : 'wfp';

        if ($user->activeDivision() === $division && isset($this->openGroups[$path])) {
            unset($this->openGroups[$path]);

            return;
        }

        session(['active_school_division' => $division]);
        unset($this->items);
        $this->openGroups = [$path => true];
    }

    /**
     * Open or close one node of the MOV tree.
     *
     * One method for the whole tree, addressed by the node's own id
     * ("part-1", "category-1-2", or a KRA key), so adding a level is a
     * matter of reading one more shape here rather than a new action.
     * Anything that is not a branch — a MOV leaf or a stale id — is ignored.
     */
    public function toggleMovNode(string $node): void
    {
        if (str_starts_with($node, 'part-')) {
            $this->toggleKey($this->movOpenParts, (int) substr($node, 5));

            return;
        }

        if (str_starts_with($node, 'category-')) {
            $segments = explode('-', substr($node, 9));

            $this->toggleKey($this->movOpenCategories, ($segments[0] ?? '').':'.($segments[1] ?? ''));

            return;
        }

        if (str_starts_with($node, 'kra-')) {
            $this->toggleKey($this->movOpenKras, $node);
        }
    }

    /**
     * The MOV checklist as the sidebar walks it: Part 1 section → KRA → MOV,
     * with other Parts retaining their category level and each MOV carrying
     * the signed-in user's own upload state.
     *
     * Built from the same catalogue rows the checklist page renders, with the
     * same active-only scoping, so the navigation can never offer a Part,
     * category, KRA or MOV that the page does not have. Nothing about the
     * shape is hardcoded: the Parts, categories, KRA labels and MOVs — and
     * every MOV number and title — come from the tables, so if Part 1-A
     * holds four MOVs and Part 1-B holds seven, that is exactly what is
     * listed.
     *
     * A MOV is identified by its requirement id, never by its number: MOV 1
     * under Part 1-A is a different requirement from MOV 1 under Part 1-B,
     * and the link each leaf carries is that requirement's own deep link.
     *
     * The tree is Part sections and the MOVs under them, and nothing else: the whole
     * checklist is where the page opens and how it comes back to it, so no
     * "All MOVs" leaf is offered here to point at where you already are.
     *
     * The tree is the whole of what it holds — nothing filters it. Narrowing
     * the checklist is the page's own search box's job, one click away, and a
     * second box here filtering the same rows was a way to be looking at a
     * navigation that did not match the page beside it.
     *
     * @return array<int, array<string, mixed>>
     */
    #[Computed]
    public function movTree(): array
    {
        $user = Auth::user();

        // The checklist is the staff member's page; the superadmin does not
        // have one, so there is nothing to walk for them.
        if ($user === null || $user->hasAdminAccess()) {
            return [];
        }

        $parts = MovPart::query()
            ->active()
            ->with(['categories' => fn ($query) => $query->active()->with(['requirements' => fn ($q) => $q->active()])])
            ->orderBy('part_order')
            ->orderBy('id')
            ->get();

        // Only the signed-in user's own rows: the dot beside a MOV is that
        // person's state, and no colleague's upload is ever read here.
        /** @var Collection<int, Collection<int, UserMov>> $pictures */
        $pictures = UserMov::forUser($user)
            ->whereIn('mov_requirement_id', MovRequirement::query()->active()->select('id'))
            ->get(['mov_requirement_id', 'status'])
            ->groupBy('mov_requirement_id');

        $tree = [];

        foreach ($parts as $part) {
            $categories = [];
            $partDone = 0;
            $partTotal = 0;

            foreach ($part->categories as $category) {
                $movs = [];
                $kraGroups = [];
                $categoryDone = 0;

                // The counts are over the whole category and the whole Part,
                // straight from the catalogue — a tree that renumbered
                // itself would make "2 / 4" mean something different from
                // one keystroke to the next.
                $categoryTotal = $category->requirements->count();

                foreach ($category->requirements as $requirement) {
                    $own = $pictures->get($requirement->id, collect());
                    $status = $this->movStatus($own);

                    $categoryDone += $own->isEmpty() ? 0 : 1;

                    $mov = [
                        'key' => 'mov-'.$requirement->id,
                        'sort_number' => $requirement->mov_number,
                        'section' => (string) $requirement->id,
                        'label' => $requirement->label(),
                        'hint' => $requirement->title,
                        // A MOV number means nothing on its own in a list
                        // this deep, so the tooltip carries the whole trail.
                        'title' => $requirement->trail().' — '.$requirement->title,
                        'url' => route('mov.index', ['mov' => $requirement->id]),
                        'status' => $status['key'],
                        'status_label' => $status['label'],
                        'required' => $requirement->is_required,
                        'pictures' => $own->count(),
                        'children' => [],
                    ];

                    $kraLabel = trim((string) $requirement->kra_label);

                    if ($kraLabel === '') {
                        $movs[] = $mov;

                        continue;
                    }

                    $kraKey = $this->kraNodeKey($category->id, $kraLabel);

                    if (! isset($kraGroups[$kraKey])) {
                        $kraGroups[$kraKey] = [
                            'key' => $kraKey,
                            'section' => null,
                            'label' => $kraLabel,
                            'title' => $category->trail().' → '.$kraLabel,
                            'meta' => '0/0',
                            'open' => isset($this->movOpenKras[$kraKey]),
                            'children' => [],
                            'done' => 0,
                            'order' => count($kraGroups),
                        ];
                    }

                    $kraGroups[$kraKey]['children'][] = $mov;
                    $kraGroups[$kraKey]['done'] += $own->isEmpty() ? 0 : 1;
                    $kraGroups[$kraKey]['meta'] = $kraGroups[$kraKey]['done'].'/'.count($kraGroups[$kraKey]['children']);
                }

                $orderedKras = array_values($kraGroups);
                usort($orderedKras, static function (array $left, array $right): int {
                    preg_match('/\bKRA\s+(\d+)\b/i', $left['label'], $leftMatch);
                    preg_match('/\bKRA\s+(\d+)\b/i', $right['label'], $rightMatch);

                    $leftNumber = isset($leftMatch[1]) ? (int) $leftMatch[1] : null;
                    $rightNumber = isset($rightMatch[1]) ? (int) $rightMatch[1] : null;

                    if ($leftNumber !== null && $rightNumber !== null && $leftNumber !== $rightNumber) {
                        return $leftNumber <=> $rightNumber;
                    }

                    if (($leftNumber === null) !== ($rightNumber === null)) {
                        return $leftNumber === null ? 1 : -1;
                    }

                    return $left['order'] <=> $right['order'];
                });

                foreach ($orderedKras as &$kraGroup) {
                    usort(
                        $kraGroup['children'],
                        static fn (array $left, array $right): int => [$left['sort_number'], (int) $left['section']] <=> [$right['sort_number'], (int) $right['section']]
                    );

                    foreach ($kraGroup['children'] as &$mov) {
                        unset($mov['sort_number']);
                    }
                    unset($mov);

                    unset($kraGroup['order']);
                }
                unset($kraGroup);

                foreach ($movs as &$mov) {
                    unset($mov['sort_number']);
                }
                unset($mov);

                $movs = array_merge($orderedKras, $movs);

                // Rolled in before the category is kept, so a Part's count
                // always covers everything it holds.
                $partTotal += $categoryTotal;
                $partDone += $categoryDone;

                $categories[] = [
                    'key' => 'category-'.$part->id.'-'.$category->id,
                    'section' => (string) $category->id,
                    'label' => $category->name,
                    'title' => $category->trail(),
                    // The letter alone is ambiguous this deep; the trail says
                    // where it sits, and the count says how far it is.
                    'meta' => $categoryDone.'/'.$categoryTotal,
                    'url' => route('mov.index', ['category' => $category->id]),
                    'open' => isset($this->movOpenCategories[$part->id.':'.$category->id]),
                    'children' => $movs,
                ];
            }

            // A Part with nothing configured under it is not a place to go.
            if ($categories === []) {
                continue;
            }

            if ($part->name === 'PART 1') {
                foreach ($categories as $category) {
                    $tree[] = [
                        'key' => $category['key'],
                        'section' => $category['section'],
                        'label' => 'PART 1-'.$category['label'],
                        'title' => 'PART 1-'.$category['label'],
                        'meta' => $category['meta'],
                        'open' => $category['open'],
                        'children' => $category['children'],
                    ];
                }

                continue;
            }

            $tree[] = [
                'key' => 'part-'.$part->id,
                'section' => null,
                'label' => $part->name,
                'title' => $part->name,
                'meta' => $partDone.'/'.$partTotal,
                'open' => isset($this->movOpenParts[$part->id]),
                'children' => $categories,
            ];
        }

        return $tree;
    }

    private function kraNodeKey(int $categoryId, string $kraLabel): string
    {
        return 'kra-'.$categoryId.'-'.sha1($kraLabel);
    }

    /**
     * What one MOV reads as in the tree, from that person's pictures for it.
     *
     * The states are the application's own — UserMov's four — reduced to the
     * one a single dot can carry: what needs the staff member's attention
     * first wins, so a MOV with two accepted pictures and one returned reads
     * as returned rather than as done.
     *
     * @param  Collection<int, UserMov>  $pictures
     * @return array{key: string, label: string}
     */
    private function movStatus(Collection $pictures): array
    {
        if ($pictures->isEmpty()) {
            return ['key' => 'none', 'label' => 'Not uploaded'];
        }

        $statuses = $pictures->pluck('status');

        return match (true) {
            $statuses->contains(UserMov::STATUS_RETURNED) => ['key' => 'returned', 'label' => 'Returned for revision'],
            $statuses->contains(UserMov::STATUS_UNDER_REVIEW) => ['key' => 'review', 'label' => 'Under review'],
            $statuses->contains(UserMov::STATUS_ACCEPTED) => ['key' => 'ok', 'label' => 'Accepted'],
            default => ['key' => 'pending', 'label' => 'Uploaded — awaiting review'],
        };
    }

    /**
     * @param  array<int|string, true>  $set
     */
    private function toggleKey(array &$set, int|string $key): void
    {
        if (isset($set[$key])) {
            unset($set[$key]);
        } else {
            $set[$key] = true;
        }
    }

    /**
     * Fired by the Users table component whenever its data changes.
     */
    #[On('users-refreshed')]
    public function refreshUsersBadge(): void
    {
        if (Auth::user()?->hasAdminAccess()) {
            $this->usersCount = User::count();
        }
    }

    /**
     * Fired by the staff upload window the moment a submission is
     * confirmed, and by the superadmin's review modal once a submission is
     * approved — the badge updates without a reload.
     */
    #[On('opcrf-submission-created')]
    #[On('opcrf-submission-approved')]
    #[On('opcrf-submission-deleted')]
    #[On('opcrf-submission-forwarded')]
    public function refreshOpcrfBadge(): void
    {
        if (Auth::user()?->hasAdminAccess()) {
            $this->opcrfCount = $this->pendingSubmissions();
        }
    }

    /**
     * Fired the moment an AIP is submitted, and again once a decision lands
     * — the superadmin's badge follows without a reload.
     */
    #[On('aip-plan-submitted')]
    #[On('aip-plan-reviewed')]
    public function refreshAipBadge(): void
    {
        if (Auth::user()?->canReviewAip()) {
            $this->aipCount = $this->pendingAipPlans();
        }
    }

    /**
     * WFPs submitted and still waiting for the Superadmin's decision.
     */
    private function pendingWfpApprovals(): int
    {
        return Auth::user()?->canApproveWfp()
            ? WfpPlan::query()->where('status', WfpPlan::STATUS_PENDING_APPROVAL)->count()
            : 0;
    }

    /** A submission or decision happened — refresh the live badge. */
    #[On('wfp-plan-submitted')]
    #[On('wfp-plan-reviewed')]
    public function refreshWfpApprovalCount(): void
    {
        $this->wfpApprovalCount = $this->pendingWfpApprovals();
    }

    /**
     * AIP submissions still awaiting the signed-in reviewer's own action.
     */
    private function pendingAipPlans(): int
    {
        $user = Auth::user();

        return $user instanceof User
            ? AipPlan::awaitingReviewFrom($user)->count()
            : 0;
    }

    /**
     * Submissions still awaiting the signed-in superadmin's own action —
     * the current holder of the review step counts a row, not the original
     * reviewer it auto-routed onward from (Eve sees a forwarded submission
     * in her list, but the pending work sits with SY now). The rule itself
     * lives on the model, where the dashboard analytics read it too.
     */
    private function pendingSubmissions(): int
    {
        $user = Auth::user();

        return OpcrfSubmission::awaitingReviewFrom($user)->count();
    }

    public function render()
    {
        if (Auth::user()?->hasAdminAccess()) {
            $this->usersCount = User::count();
            $this->opcrfCount = $this->pendingSubmissions();
        } else {
            $this->usersCount = null;
            $this->opcrfCount = null;
        }

        if (Auth::user()?->canReviewAip()) {
            $this->aipCount = $this->pendingAipPlans();
        } else {
            $this->aipCount = null;
        }

        if (Auth::user()?->canApproveWfp()) {
            $this->wfpApprovalCount = $this->pendingWfpApprovals();
        } else {
            $this->wfpApprovalCount = null;
        }

        return view('livewire.sidebar');
    }
}
