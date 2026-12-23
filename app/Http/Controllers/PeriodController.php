<?php

namespace App\Http\Controllers;

use App\Models\FiscalPeriod;
use App\Models\JournalEntry;
use App\Services\PeriodService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class PeriodController extends Controller
{
    public function __construct(private PeriodService $service) {}

    public function index(): Response
    {
        $periods = FiscalPeriod::query()->with('closer:id,name')->orderByDesc('period')->get();
        $counts = JournalEntry::query()->selectRaw("DATE_FORMAT(date, '%Y-%m') as period, COUNT(*) as total")->groupBy('period')->pluck('total', 'period');
        $latestClosed = $periods->whereNotNull('closed_at')->max('period');
        $current = now()->format('Y-m');

        return Inertia::render('Periods/Index', [
            'periods' => $periods->map(fn (FiscalPeriod $p) => [
                'period' => $p->period,
                'journals' => (int) ($counts[$p->period] ?? 0),
                'closed_at' => $p->closed_at?->toIso8601String(),
                'closed_by' => $p->closer?->name,
                'is_current' => $p->period >= $current,
                // Checklist yang belum beres; kosong = siap ditutup
                'blockers' => $p->closed_at || $p->period >= $current ? [] : $this->service->blockers($p->period),
                'can_reopen' => $p->period === $latestClosed,
            ])->values(),
        ]);
    }

    public function close(Request $request): RedirectResponse
    {
        $period = $this->service->close($this->period($request), $request->user());

        return back()->with('success', "Buku {$period->period} ditutup.");
    }

    public function reopen(Request $request): RedirectResponse
    {
        $this->service->reopen($period = $this->period($request));

        return back()->with('success', "Buku {$period} dibuka kembali.");
    }

    private function period(Request $request): string
    {
        return $request->validate(['period' => ['required', 'date_format:Y-m']], [], ['period' => 'periode'])['period'];
    }
}
