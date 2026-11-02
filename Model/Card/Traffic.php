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
        return ['sources', 'pages', 'funnel', 'devices', 'geo', 'products'];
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


    /** @return array[] biggest sessions first, max $n */
    private function top(array $rows, int $n): array
    {
        $rows = array_values($rows);
        usort($rows, static fn(array $a, array $b): int => $b['sessions'] <=> $a['sessions']);
        return array_slice($rows, 0, $n);
    }
}
