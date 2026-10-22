<?php

namespace App\Http\Controllers;

use App\Enums\RequestStatus;
use App\Models\PettyCashRequest;
use App\Models\Setting;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ExportController extends Controller
{
    public function csv(Request $request): StreamedResponse
    {
        abort_unless($request->user()->can('export-reports'), 403);

        $this->validateFilters($request);

        $rows = $this->query($request)->get();

        $headers = [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="rekap-petty-cash-'.now()->format('Ymd-His').'.csv"',
        ];

        $callback = function () use ($rows): void {
            $out = fopen('php://output', 'wb');
            fwrite($out, "\xEF\xBB\xBF");

            fputcsv($out, [
                'Nomor', 'Tanggal', 'Pengaju', 'Keperluan', 'Kode Anggaran', 'Uraian Anggaran',
                'Nominal', 'Status', 'Folder Drive',
            ]);

            foreach ($rows as $item) {
                fputcsv($out, [
                    $item->request_number,
                    $item->submitted_at?->format('d-m-Y'),
                    $item->requester?->name,
                    $item->description,
                    $item->budget_code,
                    $item->budget_description,
                    (float) $item->nominal,
                    RequestStatus::from($item->status)->label(),
                    $item->drive_folder_url,
                ]);
            }

            fclose($out);
        };

        return response()->stream($callback, 200, $headers);
    }

    public function pdf(Request $request): Response
    {
        abort_unless($request->user()->can('export-reports'), 403);

        $this->validateFilters($request);

        $rows = $this->query($request)->get();

        $total = (float) $rows->sum('nominal');

        $byBudget = $rows
            ->filter(fn ($row) => filled($row->budget_code))
            ->groupBy('budget_code')
            ->map(fn ($group, $code) => [
                'code' => $code,
                'description' => $group->first()->budget_description,
                'count' => $group->count(),
                'nominal' => (float) $group->sum('nominal'),
            ])
            ->sortByDesc('nominal')
            ->values();

        $pdf = Pdf::loadView('exports.rekap', [
            'rows' => $rows,
            'total' => $total,
            'byBudget' => $byBudget,
            'from' => $request->input('from'),
            'to' => $request->input('to'),
            'statusLabel' => $request->filled('status') ? RequestStatus::from($request->input('status'))->label() : 'Semua status',
            'budgetFilter' => $request->input('budget_code') ?: 'Semua kode',
            'signerName' => Setting::get('signer_name', ''),
            'signerTitle' => Setting::get('signer_title', ''),
            'companyName' => Setting::get('company_name', ''),
            'printedBy' => $request->user()->name,
        ])->setPaper('a4', 'landscape');

        return $pdf->download('rekap-petty-cash-'.now()->format('Ymd-His').'.pdf');
    }

    /**
     * Shared filter validation for CSV and PDF so both exports reject
     * malformed input identically instead of producing misleading output.
     * Date range is inclusive on both ends (00:00:00–23:59:59).
     */
    private function validateFilters(Request $request): void
    {
        $request->validate([
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
            'status' => ['nullable', Rule::in(array_column(RequestStatus::cases(), 'value'))],
            'budget_code' => ['nullable', 'string', 'max:50'],
            'q' => ['nullable', 'string', 'max:100'],
        ]);
    }

    private function query(Request $request)
    {
        $from = $request->input('from');
        $to = $request->input('to');

        return PettyCashRequest::query()
            ->with('requester')
            ->when($from, fn ($q) => $q->where('submitted_at', '>=', $from.' 00:00:00'))
            ->when($to, fn ($q) => $q->where('submitted_at', '<=', $to.' 23:59:59'))
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->input('status')))
            ->when($request->filled('budget_code'), fn ($q) => $q->where('budget_code', $request->input('budget_code')))
            ->when($request->filled('q'), function ($q) use ($request) {
                $term = '%'.$request->input('q').'%';
                $q->where(fn ($q) => $q
                    ->where('request_number', 'like', $term)
                    ->orWhere('description', 'like', $term)
                    ->orWhereHas('requester', fn ($q) => $q->where('name', 'like', $term)));
            })
            ->latest('submitted_at');
    }
}
