<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class ReportController extends Controller
{
    public function overview(Request $request): JsonResponse
    {
        $payload = $request->validate([
            'period' => ['nullable', 'in:monthly,quarterly,yearly'],
        ]);

        $period = $payload['period'] ?? 'monthly';
        [$start, $end, $prevStart, $prevEnd] = $this->resolvePeriodRange($period);

        $user = $request->user();

        $income = (float) $user->transactions()
            ->where('type', 'income')
            ->whereDate('transaction_date', '>=', $start->toDateString())
            ->whereDate('transaction_date', '<=', $end->toDateString())
            ->sum('amount');

        $expense = (float) $user->transactions()
            ->where('type', 'expense')
            ->whereDate('transaction_date', '>=', $start->toDateString())
            ->whereDate('transaction_date', '<=', $end->toDateString())
            ->sum('amount');

        $previousExpense = (float) $user->transactions()
            ->where('type', 'expense')
            ->whereDate('transaction_date', '>=', $prevStart->toDateString())
            ->whereDate('transaction_date', '<=', $prevEnd->toDateString())
            ->sum('amount');

        // Baseline nol: persentase tidak bermakna -> null, tandai sebagai periode baru.
        $isNew = $previousExpense <= 0;
        $expenseChange = $isNew
            ? null
            : round((($expense - $previousExpense) / $previousExpense) * 100, 1);

        $topCategories = $user->transactions()
            ->where('type', 'expense')
            ->whereDate('transaction_date', '>=', $start->toDateString())
            ->whereDate('transaction_date', '<=', $end->toDateString())
            ->selectRaw('category, SUM(amount) as total')
            ->groupBy('category')
            ->orderByDesc('total')
            ->limit(8)
            ->get()
            ->map(function ($item) use ($expense) {
                $percent = $expense > 0 ? round(((float) $item->total / $expense) * 100, 1) : 0;

                return [
                    'category' => $item->category,
                    'amount' => (float) $item->total,
                    'percent' => $percent,
                ];
            })
            ->values();

        $timeline = $this->buildTimeline($user, $period, $start, $end);

        return response()->json([
            'report' => [
                'period' => $period,
                'start_date' => $start->toDateString(),
                'end_date' => $end->toDateString(),
                'period_expenses' => $expense,
                'monthly_expenses' => $expense, // alias lama, dipertahankan untuk kompatibilitas FE
                'expense_change_percent' => $expenseChange,
                'expense_change_is_new' => $isNew,
                'income' => $income,
                'expenses' => $expense,
                'savings' => $income - $expense,
                'net_cash_flow' => $income - $expense,
                'top_categories' => $topCategories,
                'timeline' => $timeline,
            ],
        ]);
    }

    /**
     * Bangun timeline yang IKUT periode (dulu selalu 6 bulan terakhir).
     *
     * - monthly   -> 6 bulan terakhir (termasuk bulan ini)
     * - quarterly -> 4 kuartal terakhir
     * - yearly    -> 12 bulan dalam tahun berjalan
     *
     * Nilai per bucket = total expense pada rentang bucket tersebut.
     */
    private function buildTimeline($user, string $period, Carbon $start, Carbon $end): array
    {
        $buckets = $this->timelineBuckets($period, $start, $end);
        $firstKey = $buckets[0]['keys'][0] ?? $start->format('Y-m');
        $timelineStart = Carbon::createFromFormat('Y-m', $firstKey)->startOfMonth();

        $totals = $user->transactions()
            ->where('type', 'expense')
            ->whereDate('transaction_date', '>=', $timelineStart->toDateString())
            ->whereDate('transaction_date', '<=', $end->toDateString())
            ->selectRaw($this->monthKeyExpression().', SUM(amount) as total')
            ->groupBy('month_key')
            ->pluck('total', 'month_key');

        return array_map(function (array $bucket) use ($totals) {
            $sum = 0.0;
            foreach ($bucket['keys'] as $key) {
                $sum += (float) ($totals[$key] ?? 0);
            }

            return [
                'month_key' => $bucket['key'],
                'label' => $bucket['label'],
                'amount' => $sum,
            ];
        }, $buckets);
    }

    /**
     * Ekspresi SQL untuk mengekstrak 'YYYY-MM' dari kolom `transaction_date`,
     * dipilih sesuai driver DB aktif. Default (MySQL) memakai DATE_FORMAT.
     */
    private function monthKeyExpression(): string
    {
        return match (DB::connection()->getDriverName()) {
            'sqlite' => "strftime('%Y-%m', transaction_date) as month_key",
            'pgsql' => "to_char(transaction_date, 'YYYY-MM') as month_key",
            default => "DATE_FORMAT(transaction_date, '%Y-%m') as month_key",
        };
    }

    /** Label bulan singkat Bahasa Indonesia (tidak bergantung locale server). */
    private static function monthLabel(Carbon $month): string
    {
        $labels = ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];

        return $labels[(int) $month->format('n') - 1] ?? $month->format('M');
    }

    /** @return array<int, array{key:string,label:string,keys:string[]}> */
    private function timelineBuckets(string $period, Carbon $start, Carbon $end): array
    {
        $buckets = [];

        if ($period === 'yearly') {
            // 12 bulan pada tahun berjalan.
            for ($m = 1; $m <= 12; $m++) {
                $month = $start->copy()->month($m);
                $key = $month->format('Y-m');
                $buckets[] = [
                    'key' => $key,
                    'label' => self::monthLabel($month),
                    'keys' => [$key],
                ];
            }

            return $buckets;
        }

        if ($period === 'quarterly') {
            // 4 kuartal terakhir (termasuk kuartal berjalan).
            for ($i = 3; $i >= 0; $i--) {
                $q = $start->copy()->subQuartersNoOverflow($i)->firstOfQuarter();
                $keys = [];
                for ($n = 0; $n < 3; $n++) {
                    $keys[] = $q->copy()->addMonthsNoOverflow($n)->format('Y-m');
                }
                $buckets[] = [
                    'key' => 'Q'.$q->quarter.' '.$q->year,
                    'label' => 'Q'.$q->quarter.' '.$q->format('y'),
                    'keys' => $keys,
                ];
            }

            return $buckets;
        }

        // monthly (default): 6 bulan terakhir.
        for ($i = 5; $i >= 0; $i--) {
            $month = $start->copy()->subMonthsNoOverflow($i);
            $key = $month->format('Y-m');
            $buckets[] = [
                'key' => $key,
                'label' => self::monthLabel($month),
                'keys' => [$key],
            ];
        }

        return $buckets;
    }

    private function resolvePeriodRange(string $period): array
    {
        $now = Carbon::now();

        return match ($period) {
            'yearly' => [
                $now->copy()->startOfYear(),
                $now->copy()->endOfYear(),
                $now->copy()->subYear()->startOfYear(),
                $now->copy()->subYear()->endOfYear(),
            ],
            'quarterly' => [
                $now->copy()->firstOfQuarter(),
                $now->copy()->lastOfQuarter(),
                $now->copy()->subQuartersNoOverflow(1)->firstOfQuarter(),
                $now->copy()->subQuartersNoOverflow(1)->lastOfQuarter(),
            ],
            default => [
                $now->copy()->startOfMonth(),
                $now->copy()->endOfMonth(),
                $now->copy()->subMonthNoOverflow()->startOfMonth(),
                $now->copy()->subMonthNoOverflow()->endOfMonth(),
            ],
        };
    }
}
