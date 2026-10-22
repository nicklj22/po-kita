<?php

namespace App\Http\Controllers\Admin;

use App\Enums\ReportStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\UpdateReportStatusRequest;
use App\Models\Report;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ReportController extends Controller
{
    public function index(Request $request): View
    {
        $status = ReportStatus::tryFrom(is_string($request->query('status')) ? $request->query('status') : '') ?? ReportStatus::Open;

        return view('admin.reports.index', [
            'status' => $status,
            'counts' => collect(ReportStatus::cases())->mapWithKeys(fn (ReportStatus $case) => [
                $case->value => Report::query()->where('status', $case)->count(),
            ]),
            'reports' => Report::query()
                ->where('status', $status)
                ->with(['store.user', 'batch'])
                ->latest('id')
                ->paginate(20)
                ->withQueryString(),
        ]);
    }

    public function update(UpdateReportStatusRequest $request, Report $report): RedirectResponse
    {
        $report->updateStatus(ReportStatus::from($request->validated('status')));

        return back()->with('status', __('The report about :store is marked :status.', [
            'store' => $report->store()->value('name'),
            'status' => strtolower($report->status->label()),
        ]));
    }
}
