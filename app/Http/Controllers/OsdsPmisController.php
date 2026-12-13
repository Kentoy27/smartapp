<?php

namespace App\Http\Controllers;

use App\Models\OsdsPmisDocument;
use App\Models\User;
use App\Support\OsdsPmisWorkbook;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class OsdsPmisController extends Controller
{
    public function downloadTemplate(Request $request, OsdsPmisWorkbook $workbook)
    {
        $this->authorizedUser($request);

        return response()->download(
            $workbook->templatePath(),
            '2027-PMIS-OSDS.xlsx',
            ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'],
        );
    }

    public function downloadDraft(Request $request, OsdsPmisWorkbook $workbook)
    {
        $user = $this->authorizedUser($request);
        $document = $this->documentFor($user);
        $bytes = $workbook->exportBytes($document?->cell_data ?? $workbook->templateHeader());
        $division = strtolower(str_replace('_', '-', $user->activeDivision()));

        return response()->streamDownload(
            static fn () => print $bytes,
            '2027-PMIS-OSDS-'.$division.'.xlsx',
            [
                'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                'Content-Length' => (string) strlen($bytes),
            ],
        );
    }

    public function downloadUploadedWorkbook(Request $request)
    {
        $user = $this->authorizedUser($request);
        $document = $this->documentFor($user);

        abort_unless(
            $document !== null
                && is_string($document->uploaded_file_path)
                && Storage::disk('local')->exists($document->uploaded_file_path),
            404,
        );

        return Storage::disk('local')->download(
            $document->uploaded_file_path,
            $document->uploaded_file_name ?? '2027-PMIS-OSDS-upload.xlsx',
        );
    }

    private function authorizedUser(Request $request): User
    {
        $user = $request->user();
        abort_unless(
            $user instanceof User
                && OsdsResourceController::canAccessResources($user)
                && $user->canAccessDivision($user->activeDivision()),
            404,
        );

        return $user;
    }

    private function documentFor(User $user): ?OsdsPmisDocument
    {
        return OsdsPmisDocument::query()
            ->where('school_division', $user->activeDivision())
            ->where('fiscal_year', OsdsPmisWorkbook::FISCAL_YEAR)
            ->first();
    }
}
