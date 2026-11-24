<?php
/**
 * SMCstylus_Dashboard – Traffic card: Google Analytics 4 from the hourly store (sources, pages, funnel, devices, geo).
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-dashboard
 */
declare(strict_types=1);

namespace SMCstylus\Dashboard\Model\Card;

use SMCstylus\Dashboard\Model\Query\Filter;

class Traffic extends AbstractIntegrationCard
{
    private const FUNNEL = ['view_item_list', 'view_item', 'add_to_cart', 'view_cart', 'begin_checkout', 'add_payment_info', 'purchase'];

    public function code(): string
    {
        return 'traffic';
    }

    protected function source(): string
    {
        return 'ga4';
    }

    protected function enabled(): bool
    {
        return $this->config->isGa4Enabled();
    }

    protected function tabs(): array
    {
        return ['sources', 'pages', 'funnel', 'devices', 'geo', 'products', 'unassigned'];
    }

    protected function build(string $tab, string $range, Filter $filter): array|string
    {
        // the first report of a tab decides the empty state; the others (and the overview) just stay empty when missing
        $main = $this->load(['products' => 'items'][$tab] ?? $tab, $range);
        if (is_string($main)) {
            return $main;
        }
        [$p, $used, $at] = $main;
        $ov = $this->load('overview', $used);
        return [
            'range' => $used,
            'fetched_at' => $at,
            'overview' => is_array($ov) ? $this->overview($ov[0]) : null,
            'revenue_currency' => $p['metadata']['currencyCode'] ?? null,
        ] + $this->{$tab}($p, $used);
    }

    /** @return array<int, array{0: string[], 1: float[]}> rows as [dimension values, metric values] */
    private function rows(array $payload): array
    {
        $out = [];
        foreach ($payload['rows'] ?? [] as $r) {
            $out[] = [
                array_map(static fn(array $v): string => (string)($v['value'] ?? ''), $r['dimensionValues'] ?? []),
                array_map(static fn(array $v): float => (float)($v['value'] ?? 0), $r['metricValues'] ?? []),
            ];
        }
        return $out;
    }

    private function overview(array $payload): array
    {
        $m = $this->rows($payload)[0][1] ?? [];
        return [
            'sessions' => (int)($m[0] ?? 0), 'users' => (int)($m[1] ?? 0), 'new_users' => (int)($m[2] ?? 0),
            'engagement_pct' => round(($m[3] ?? 0.0) * 100, 1), 'avg_session_sec' => (int)round($m[4] ?? 0.0), 'page_views' => (int)($m[5] ?? 0),
        ];
    }

    private function sources(array $p, string $range): array
    {
        $rows = [];
        foreach ($this->rows($p) as [$d, $m]) {
            $rows[] = ['channel' => $d[0], 'sessions' => (int)$m[0], 'users' => (int)$m[1], 'purchases' => (int)$m[2], 'revenue' => round($m[3], 2)];
        }
        $camps = [];
        $c = $this->load('campaigns', $range);
        foreach (is_array($c) ? array_slice($this->rows($c[0]), 0, 10) : [] as [$d, $m]) {
            $camps[] = ['name' => $d[0], 'sessions' => (int)$m[0], 'purchases' => (int)$m[2], 'revenue' => round($m[3], 2)];
        }
        return ['rows' => $rows, 'campaigns' => $camps];
    }

    private function pages(array $p, string $range): array
    {
        $pages = [];
        foreach (array_slice($this->rows($p), 0, 15) as [$d, $m]) {
            $pages[] = [
                'path' => $d[0], 'views' => (int)$m[0],
                'engagement_sec_per_view' => $m[0] > 0 ? round($m[1] / $m[0], 1) : 0.0, 'bounce_pct' => round($m[2] * 100, 1),
            ];
        }
        $landing = [];
        $l = $this->load('landing', $range);
        foreach (is_array($l) ? array_slice($this->rows($l[0]), 0, 10) : [] as [$d, $m]) {
            $landing[] = ['path' => $d[0], 'sessions' => (int)$m[0], 'purchases' => (int)$m[1]];
        }
        return ['pages' => $pages, 'landing' => $landing];
    }

    private function funnel(array $p): array
    {
        $users = [];
        foreach ($this->rows($p['events'] ?? []) as [$d, $m]) {
            $users[$d[0]] = (int)$m[1];
        }
        $first = (int)($this->rows($p['sessions'] ?? [])[0][1][0] ?? 0);
        $steps = [['key' => 'sessions', 'users' => $first, 'pct_of_first' => $first > 0 ? 100.0 : 0.0]];
        foreach (self::FUNNEL as $key) {
            $n = $users[$key] ?? 0;
            $steps[] = ['key' => $key, 'users' => $n, 'pct_of_first' => $first > 0 ? round($n / $first * 100, 1) : 0.0];
        }
        return ['steps' => $steps];
    }

    private function devices(array $p): array
    {
        $dev = [];
        $br = [];
        foreach ($this->rows($p) as [$d, $m]) {
            $dev[$d[0]] = ['device' => $d[0], 'sessions' => ($dev[$d[0]]['sessions'] ?? 0) + (int)$m[0], 'revenue' => round(($dev[$d[0]]['revenue'] ?? 0) + $m[1], 2)];
            $br[$d[1] ?? ''] = ['browser' => $d[1] ?? '', 'sessions' => ($br[$d[1] ?? '']['sessions'] ?? 0) + (int)$m[0]];
        }
        return ['rows' => $this->top($dev, 99), 'browsers' => $this->top($br, 6)];
    }

    private function geo(array $p): array
    {
        $co = [];
        $ci = [];
        foreach ($this->rows($p) as [$d, $m]) {
            // users summed over cities can count a person twice; the country figure is an upper bound
            // ISO code for the flag; reports fetched before 1.3.0 have none
            $iso = preg_match('/^[A-Z]{2}$/', (string)($d[2] ?? '')) ? (string)$d[2] : '';
            $co[$d[0]] = ['country' => $d[0], 'iso2' => $iso, 'sessions' => ($co[$d[0]]['sessions'] ?? 0) + (int)$m[0],
                'users' => ($co[$d[0]]['users'] ?? 0) + (int)$m[1]];
            if (($d[1] ?? '') !== '' && $d[1] !== '(not set)') {
                $ci[] = ['city' => $d[1], 'country' => $d[0], 'iso2' => $iso, 'sessions' => (int)$m[0]];
            }
        }
        return ['countries' => $this->top($co, 10), 'cities' => $this->top($ci, 10)];
    }

    /** Products from the GA4 e-commerce events: viewed, added to cart, bought, revenue (1.5.0). */
    private function products(array $p): array
    {
        $rows = [];
        foreach ($this->rows($p) as [$d, $m]) {
            if (($d[0] ?? '') === '' || $d[0] === '(not set)') {
                continue;
            }
            $rows[] = ['name' => $d[0], 'viewed' => (int)$m[0], 'added' => (int)$m[1], 'bought' => (int)$m[2], 'revenue' => round($m[3], 2),
                'view_to_buy_pct' => $m[0] > 0 ? round($m[2] / $m[0] * 100, 1) : null];
        }
        return ['rows' => $rows];
    }

    /**
     * Share of Unassigned sessions per day, Monday week and month, newest first (1.14.0). The last date of the report is
     * the open (still running) period. Insights carry keys and numbers only; the browser writes the sentences.
     * Right after midnight GA4 may have no row for today yet, so the previous day shows as in progress until today's
     * sessions appear; that errs on the safe side (a finished day is left out of the insights, never a running one put in).
     */
    private function unassigned(array $p, string $range): array
    {
        $days = [];
        foreach ($this->rows($p) as [$d, $m]) {
            if (!preg_match('/^(\d{4})(\d\d)(\d\d)$/', $d[0] ?? '', $x)) {
                continue;
            }
            $k = "$x[1]-$x[2]-$x[3]";
            $days[$k]['u'] = ($days[$k]['u'] ?? 0) + (($d[1] ?? '') === 'Unassigned' ? (int)$m[0] : 0);
            $days[$k]['t'] = ($days[$k]['t'] ?? 0) + (int)$m[0];
        }
        if ($days === []) {
            return ['by' => ['day' => [], 'week' => [], 'month' => []], 'marker' => null, 'insights' => [], 'diag' => null];
        }
        ksort($days);
        $open = array_key_last($days);
        $diag = $this->diagByDay(array_keys($days));
        $utc = new \DateTimeZone('UTC');
        $weeks = $months = [];
        foreach ($days as $k => $v) {
            $dt = new \DateTimeImmutable($k, $utc);
            $w = $dt->modify('-' . ((int)$dt->format('N') - 1) . ' days')->format('Y-m-d');
            $mo = substr($k, 0, 7);
            $weeks[$w] = ['u' => ($weeks[$w]['u'] ?? 0) + $v['u'], 't' => ($weeks[$w]['t'] ?? 0) + $v['t']];
            $months[$mo] = ['u' => ($months[$mo]['u'] ?? 0) + $v['u'], 't' => ($months[$mo]['t'] ?? 0) + $v['t']];
        }
        // the newest week/month is the one holding the open day
        // 1.16.2: GA4 still attributes sessions for a day or two, so the last two days are provisional (shown, not in the insights)
        $prov = array_flip(array_slice(array_keys($days), -2));
        $list = static function (array $g, array $diag = [], array $prov = []): array {
            $out = [];
            $last = array_key_last($g);
            foreach (array_reverse($g, true) as $k => $v) {
                $out[] = ['k' => (string)$k, 'unassigned' => $v['u'], 'total' => $v['t'], 'pct' => $v['t'] > 0 ? round($v['u'] / $v['t'] * 100, 1) : 0.0,
                    'open' => $k === $last, 'prov' => isset($prov[$k]), 'diag_pct' => $diag[$k] ?? null];
            }
            return $out;
        };
        $marker = $this->config->getGa4UnassignedMarker();
        $marker = $marker !== null && $marker >= array_key_first($days) && $marker <= $open ? $marker : null;
        return ['by' => ['day' => $list($days, $diag ?? [], $prov), 'week' => $list($weeks), 'month' => $list($months)],
            'marker' => $marker, 'insights' => $this->unassignedInsights(array_slice($days, 0, -2, true), $marker), 'diag' => $diag];
    }

    /**
     * @param array<string, array{u: int, t: int}> $closed days without the two provisional ones, oldest first
     * @return array<int, array{key: string, a: ?float, b: ?float, d: ?string}>
     */
    private function unassignedInsights(array $closed, ?string $marker): array
    {
        $share = static function (array $days): ?float {
            $t = array_sum(array_column($days, 't'));
            return $t > 0 ? array_sum(array_column($days, 'u')) / $t * 100 : null;
        };
        $before = $marker === null ? [] : array_filter($closed, static fn(string $k): bool => $k < $marker, ARRAY_FILTER_USE_KEY);
        $after = $marker === null ? [] : array_diff_key($closed, $before);
        $out = [];
        if (($recent = $share(array_slice($closed, -7))) !== null) {
            $out[] = ['key' => 'recent_avg', 'a' => round($recent, 1), 'b' => ($b = $share($before)) === null ? null : round($b, 1), 'd' => null];
        }
        $peak = null;
        foreach ($closed as $k => $v) {
            if ($v['t'] > 0 && ($peak === null || $v['u'] / $v['t'] > $peak[1])) {
                $peak = [$k, $v['u'] / $v['t']];
            }
        }
        if ($peak !== null) {
            $out[] = ['key' => 'peak_day', 'a' => round($peak[1] * 100, 1), 'b' => null, 'd' => (string)$peak[0]];
        }
        if (count($before) >= 3 && count($after) >= 3 && ($b = $share($before)) !== null && ($a = $share($after)) !== null) {
            // decided on the rounded shares the sentence shows (50.0 -> 52.0 is "up", not "flat")
            [$a, $b] = [round($a, 1), round($b, 1)];
            $out[] = ['key' => 'trend', 'a' => $a, 'b' => $b, 'd' => round(abs($a - $b), 1) < 2 ? 'flat' : ($a < $b ? 'down' : 'up')];
        }
        return $out;
    }

    /**
     * Share of pages without a session-opening hit (ss = 0, weighted by n) per day, from smc_gtm_diag when that table
     * exists. Days are UTC dates of hour_utc, while GA4 dates are in the property's time zone: a day can be a few hours off.
     *
     * @param string[] $dates report days, YYYY-MM-DD, oldest first
     * @return array<string, float>|null null without the table or without rows for those days
     */
    private function diagByDay(array $dates): ?array
    {
        $db = $this->resource->getConnection();
        $table = $this->table('smc_gtm_diag');
        if (!$db->isTableExists($table)) {
            return null;
        }
        $rows = $db->fetchAll(
            "SELECT DATE(hour_utc) d, SUM(n) n, SUM(IF(ss = 1, n, 0)) s FROM $table WHERE hour_utc BETWEEN ? AND ? GROUP BY DATE(hour_utc) HAVING SUM(n) > 0",
            [reset($dates) . ' 00:00:00', end($dates) . ' 23:59:59']
        );
        $want = array_flip($dates);
        $out = [];
        foreach ($rows as $r) {
            if (isset($want[$r['d']])) {
                $out[(string)$r['d']] = round((1 - $r['s'] / $r['n']) * 100, 1);
            }
        }
        return $out === [] ? null : $out;
    }

    /** @return array[] biggest sessions first, max $n */
    private function top(array $rows, int $n): array
    {
        $rows = array_values($rows);
        usort($rows, static fn(array $a, array $b): int => $b['sessions'] <=> $a['sessions']);
        return array_slice($rows, 0, $n);
    }
}
