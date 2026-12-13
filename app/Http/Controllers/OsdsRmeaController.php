<?php

namespace App\Http\Controllers;

use App\Models\OsdsRmeaDocument;
use App\Models\User;
use App\Support\OsdsRmeaReport;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class OsdsRmeaController extends Controller
{
    public function downloadTemplate(Request $request, OsdsRmeaReport $report)
    {
        $this->authorizedUser($request);

        return response()->download(
            $report->templatePath(),
            'RMEA-Reporting-2027.docx',
            ['Content-Type' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document'],
        );
    }

    public function downloadDraft(Request $request, OsdsRmeaReport $report)
    {
        $user = $this->authorizedUser($request);
        $quarter = $this->requestedQuarter($request);
        $document = $this->documentFor($user, $quarter);
        $savedData = $document?->cell_data ?? [];
        $templateData = $report->importData($report->templatePath());
        $details = [];

        foreach (['office', 'ppa_reference', 'lead_owner', 'date_submitted'] as $key) {
            $details[$key] = (string) ($savedData['meta.'.$key] ?? $templateData['meta.'.$key] ?? '');
        }

        $bytes = $report->exportBytes($savedData, $details, $quarter);
        $division = strtolower(str_replace('_', '-', $user->activeDivision()));

        return response()->streamDownload(
            static fn () => print $bytes,
            '2027-RMEA-Q'.$quarter.'-'.$division.'.docx',
            [
                'Content-Type' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
                'Content-Length' => (string) strlen($bytes),
            ],
        );
    }

    public function downloadUploadedOriginal(Request $request): \Symfony\Component\HttpFoundation\StreamedResponse
    {
        $user = $this->authorizedUser($request);
        $document = $this->documentFor($user, $this->requestedQuarter($request));

        abort_unless(
            $document !== null
                && is_string($document->uploaded_file_path)
                && Storage::disk('local')->exists($document->uploaded_file_path),
            404,
        );

        return Storage::disk('local')->download(
            $document->uploaded_file_path,
            $document->uploaded_file_name ?? '2027-RMEA-upload.docx',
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

    private function requestedQuarter(Request $request): int
    {
        $quarter = filter_var($request->query('quarter', 1), FILTER_VALIDATE_INT);
        abort_unless(is_int($quarter) && $quarter >= 1 && $quarter <= 4, 404);

        return $quarter;
    }

    private function documentFor(User $user, int $quarter): ?OsdsRmeaDocument
    {
        return OsdsRmeaDocument::query()
            ->where('school_division', $user->activeDivision())
            ->where('fiscal_year', OsdsRmeaReport::FISCAL_YEAR)
            ->where('quarter', $quarter)
            ->first();
    }
}
