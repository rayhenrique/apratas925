<?php

namespace App\Services\Admin;

use App\Models\Order;
use App\Services\AudienceCardinality;
use App\Services\StorefrontAudience;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class AdminAudienceService
{
    public function stats(int $period): array
    {
        $collecting = StorefrontAudience::enabled();
        $today = Carbon::today(config('app.timezone'));
        $end = $today->toDateString();
        $start = $today->copy()->subDays($period - 1)->toDateString();
        $lastThirty = $today->copy()->subDays(29)->toDateString();
        $days = $collecting
            ? $this->range('page', min($lastThirty, $start), $end)
                ->selectRaw('day, SUM(total) AS views')->groupBy('day')->pluck('views', 'day')
            : collect();
        $visits = $collecting
            ? $this->range('visit', $start, $end)
                ->selectRaw('day, SUM(total) AS visits')->groupBy('day')->pluck('visits', 'day')
            : collect();
        $unique = StorefrontAudience::estimatesUniques() ? $this->uniques($start, $end) : ['daily' => [], 'period' => null];
        $orders = $this->orders($start, $today->copy()->addDay()->toDateTimeString());

        $series = [];
        $date = $today->copy()->subDays($period - 1);
        while ($date <= $today) {
            $key = $date->toDateString();
            $series[] = [
                'label' => $date->format('d/m'),
                'views' => (int) ($days[$key] ?? 0),
                'unique' => $unique['daily'][$key] ?? null,
            ];
            $date->addDay();
        }

        $devices = $collecting
            ? $this->range('device', $start, $end)
                ->selectRaw('dimension, SUM(total) AS views')->groupBy('dimension')->pluck('views', 'dimension')
            : collect();
        $pages = $collecting
            ? $this->range('page', $start, $end)
                ->selectRaw('dimension, SUM(total) AS views')->groupBy('dimension')
                ->orderByDesc('views')->orderBy('dimension')->limit(5)->pluck('views', 'dimension')
            : collect();
        $origins = $collecting
            ? $this->range('visit', $start, $end)
                ->selectRaw('dimension, SUM(total) AS visits')->groupBy('dimension')
                ->orderByDesc('visits')->orderBy('dimension')->limit(5)->pluck('visits', 'dimension')
            : collect();
        $visitsInPeriod = (int) $visits->sum();
        $yesterday = $today->copy()->subDay()->toDateString();

        return [
            'period' => $period,
            'collecting' => $collecting,
            'today' => (int) ($days[$end] ?? 0),
            'yesterday' => (int) ($days[$yesterday] ?? 0),
            'lastThirty' => (int) $days->filter(fn ($total, $day) => $day >= $lastThirty)->sum(),
            'viewsInPeriod' => array_sum(array_column($series, 'views')),
            'visitsToday' => (int) ($visits[$end] ?? 0),
            'visitsYesterday' => (int) ($visits[$yesterday] ?? 0),
            'visitsInPeriod' => $visitsInPeriod,
            'uniqueToday' => $unique['daily'][$end] ?? null,
            'uniqueYesterday' => $unique['daily'][$yesterday] ?? null,
            'uniqueInPeriod' => $unique['period'],
            'orders' => $orders,
            'ordersPerVisit' => $visitsInPeriod > 0 ? $orders['placed'] / $visitsInPeriod * 100 : null,
            'paidOrderRate' => $orders['placed'] > 0 ? $orders['cohortPaid'] / $orders['placed'] * 100 : null,
            'origins' => $origins->mapWithKeys(fn ($total, $origin) => [
                match ($origin) {
                    'direto' => 'Direto ou origem omitida',
                    'outras' => 'Outras origens',
                    default => $origin,
                } => (int) $total,
            ]),
            'clicks' => $collecting ? (int) $this->range('whatsapp', $start, $end)->sum('total') : 0,
            'series' => $series,
            'devices' => [
                'Mobile' => (int) ($devices['mobile'] ?? 0),
                'Desktop' => (int) ($devices['desktop'] ?? 0),
                'Tablet' => (int) ($devices['tablet'] ?? 0),
            ],
            'pages' => $pages->mapWithKeys(fn ($views, $page) => [StorefrontAudience::PAGES[$page] ?? $page => (int) $views]),
            'products' => $collecting ? $this->catalogRanking('product', 'products', $start, $end) : [],
            'categories' => $collecting ? $this->catalogRanking('category', 'categories', $start, $end) : [],
        ];
    }

    private function uniques(string $start, string $end): array
    {
        $daily = [];
        $registers = [];
        $merged = [];
        $current = null;
        foreach ($this->range('unique', $start, $end)->orderBy('day')->cursor() as $row) {
            if ($current !== null && $current !== $row->day) {
                $daily[$current] = AudienceCardinality::estimate($registers);
                $registers = [];
            }

            $current = $row->day;
            $rank = (int) $row->total;
            $registers[$row->dimension] = $rank;
            $merged[$row->dimension] = max($merged[$row->dimension] ?? 0, $rank);
        }

        if ($current !== null) {
            $daily[$current] = AudienceCardinality::estimate($registers);
        }

        return ['daily' => $daily, 'period' => $merged === [] ? null : AudienceCardinality::estimate($merged)];
    }

    private function orders(string $start, string $end): array
    {
        $cohort = Order::query()->where('created_at', '>=', $start)->where('created_at', '<', $end)
            ->selectRaw('COUNT(*) AS placed, SUM(CASE WHEN paid_at < ? THEN 1 ELSE 0 END) AS cohort_paid', [$end])
            ->first();

        return [
            'placed' => (int) $cohort->placed,
            'paid' => Order::query()->where('paid_at', '>=', $start)->where('paid_at', '<', $end)->count(),
            'cohortPaid' => (int) $cohort->cohort_paid,
        ];
    }

    private function range(string $metric, string $start, string $end): Builder
    {
        return DB::table('audience_daily_totals')->where('metric', $metric)->whereBetween('day', [$start, $end]);
    }

    private function catalogRanking(string $metric, string $table, string $start, string $end): array
    {
        return $this->range($metric, $start, $end)
            ->join($table, $table.'.id', '=', 'audience_daily_totals.dimension')
            ->whereNull($table.'.deleted_at')
            ->selectRaw($table.'.id, '.$table.'.name, SUM(audience_daily_totals.total) AS views')
            ->groupBy($table.'.id', $table.'.name')
            ->orderByDesc('views')->orderBy($table.'.id')->limit(5)->get()
            ->map(fn ($item) => ['name' => $item->name, 'views' => (int) $item->views])->all();
    }
}
