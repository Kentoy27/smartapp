<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Support\OsdsRmeaReport;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\ResponseHeaderBag;

class OsdsResourceController extends Controller
{
    private const ACCESS_ROLES = ['osds', 'cid', 'sgod'];

    private const RESOURCES = [
        'qbedp-aligned-dedp' => [
            'title' => 'QBEDP-Aligned DEDP 2026–2035',
            'description' => 'View the combined QBEDP-aligned Division Education Development Plan for 2026–2035.',
            'route' => 'osds.resources.qbedp-aligned-dedp',
        ],
        'pmis-wfp-osds' => [
            'title' => 'PMIS/WFP OSDS',
            'description' => 'Prepare the FY 2027 PMIS/WFP OSDS expenditure form online or work with the Excel template.',
            'route' => 'osds.resources.pmis-wfp-osds',
        ],
        'rmea-quarterly-reporting-template' => [
            'title' => 'RMEA Quarterly Reporting Template',
            'description' => 'Prepare the FY 2027 quarterly RMEA report online or work with the official Word template.',
            'route' => 'osds.resources.rmea-quarterly-reporting-template',
        ],
    ];

    public function show(Request $request, string $resource)
    {
        $user = $request->user();
        abort_unless($user instanceof User && self::canAccessResources($user), 404);
        if ($resource === 'dedp-abridged') {
            $resource = 'qbedp-aligned-dedp';
        }
        abort_unless(isset(self::RESOURCES[$resource]), 404);

        if ($resource === 'qbedp-aligned-dedp') {
            return view('osds.qbedp-aligned-dedp', self::RESOURCES[$resource]);
        }

        if ($resource === 'pmis-wfp-osds') {
            return view('osds.pmis');
        }

        if ($resource === 'rmea-quarterly-reporting-template') {
            return view('osds.rmea', ['fiscalYear' => OsdsRmeaReport::FISCAL_YEAR]);
        }

        return view('osds.resource-placeholder', self::RESOURCES[$resource]);
    }

    public function previewQbedp(Request $request): BinaryFileResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User && self::canAccessResources($user), 404);

        $path = storage_path('forms/QBEDP-Aligned-DEDP-2026-2035.pdf');
        abort_unless(is_file($path), 404, 'The QBEDP-aligned DEDP PDF is not available.');

        $response = response()->file($path, [
            'Content-Type' => 'application/pdf',
            'X-Content-Type-Options' => 'nosniff',
        ]);
        $response->setContentDisposition(
            ResponseHeaderBag::DISPOSITION_INLINE,
            'QBEDP-Aligned-DEDP-2026-2035.pdf',
        );

        return $response;
    }

    public static function canAccessResources(User $user): bool
    {
        foreach (self::ACCESS_ROLES as $role) {
            if ($user->hasRole($role)) {
                return true;
            }
        }

        return false;
    }

    /**
     * The sidebar's resource destinations and their named routes.
     *
     * @return array<string, array{title: string, route: string}>
     */
    public static function sidebarResources(): array
    {
        return array_map(
            static fn (array $resource): array => [
                'title' => $resource['title'],
                'route' => $resource['route'],
            ],
            self::RESOURCES,
        );
    }
}
