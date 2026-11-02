<?php
/**
 * SMCstylus_Dashboard – Cloudflare card: traffic, security, web vitals and error statuses from the hourly store.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-dashboard
 */
declare(strict_types=1);

namespace SMCstylus\Dashboard\Model\Card;

use SMCstylus\Dashboard\Model\Query\Filter;

class Cloudflare extends AbstractIntegrationCard
{
    /** Google thresholds: [good up to, needs improvement up to]. */
    private const THRESHOLDS = ['lcp' => [2500, 4000], 'inp' => [200, 500], 'cls' => [0.1, 0.25]];

    public function code(): string
    {
        return 'cloudflare';
    }

    protected function source(): string
    {
        return 'cloudflare';
    }

    protected function enabled(): bool
    {
        return $this->config->isCloudflareEnabled();
    }

    protected function tabs(): array
    {
        return ['traffic', 'security', 'vitals', 'errors', 'urls'];
    }

    protected function build(string $tab, string $range, Filter $filter): array|string
    {
        $main = $this->load(['errors' => 'status', 'urls' => 'paths'][$tab] ?? $tab, $range);
        if (is_string($main)) {
            return $main;
        }
        [$p, $used, $at] = $main;
        $data = $this->{$tab}($p, $used);

        return is_string($data) ? $data : ['range' => $used, 'fetched_at' => $at] + $data;
    }

    private function traffic(array $p): array
    {
        $days = [];
        $t = ['requests' => 0, 'cached' => 0, 'bytes' => 0, 'saved_bytes' => 0, 'page_views' => 0, 'uniques' => 0, 'threats' => 0];
        foreach ($p['days'] ?? [] as $d) {
            $s = $d['sum'] ?? [];
            $days[] = [
                'date' => (string)($d['dimensions']['date'] ?? ''), 'requests' => (int)($s['requests'] ?? 0), 'cached' => (int)($s['cachedRequests'] ?? 0),
                'page_views' => (int)($s['pageViews'] ?? 0), 'uniques' => (int)($d['uniq']['uniques'] ?? 0), 'threats' => (int)($s['threats'] ?? 0),
            ];
            $t['requests'] += (int)($s['requests'] ?? 0);
            $t['cached'] += (int)($s['cachedRequests'] ?? 0);
            $t['bytes'] += (int)($s['bytes'] ?? 0);
            $t['saved_bytes'] += (int)($s['cachedBytes'] ?? 0);
            $t['page_views'] += (int)($s['pageViews'] ?? 0);
            $t['uniques'] += (int)($d['uniq']['uniques'] ?? 0); // daily uniques added up: a visitor on two days counts twice
            $t['threats'] += (int)($s['threats'] ?? 0);
        }
        $pct = $t['requests'] > 0 ? round($t['cached'] / $t['requests'] * 100, 1) : 0.0;
        unset($t['cached']);
        return ['days' => $days, 'totals' => ['requests' => $t['requests'], 'cached_pct' => $pct] + array_slice($t, 1), 'limited' => (bool)($p['limited'] ?? false)];
    }


    /** Most requested paths, and the paths answered 404 or 5xx (1.5.0). */
    private function urls(array $p): array|string
    {
        if (isset($p['unavailable'])) {
            return 'plan';
        }
        $map = static fn(array $rows): array => array_map(static fn(array $r): array => [
            'path' => (string)($r['dimensions']['clientRequestPath'] ?? ''), 'status' => (int)($r['dimensions']['edgeResponseStatus'] ?? 0), 'requests' => (int)($r['count'] ?? 0),
        ], $rows);
        // the top list is grouped by path and status: add up a path's statuses
        $top = [];
        foreach ($map($p['top'] ?? []) as $r) {
            $top[$r['path']] = ['path' => $r['path'], 'requests' => ($top[$r['path']]['requests'] ?? 0) + $r['requests']];
        }
        usort($top, static fn(array $a, array $b): int => $b['requests'] <=> $a['requests']);
        return ['top' => array_values($top), 'not_found' => $map($p['not_found'] ?? []), 'server_errors' => $map($p['server_errors'] ?? []),
            'limited' => (bool)($p['limited'] ?? false)];
    }

    private function security(array $p): array|string
    {
        $sum = ['action' => [], 'country' => [], 'source' => []];
        foreach ($p['rows'] ?? [] as $r) {
            foreach (['action' => 'action', 'country' => 'clientCountryName', 'source' => 'source'] as $k => $dim) {
                $name = (string)($r['dimensions'][$dim] ?? '');
                $sum[$k][$name] = ($sum[$k][$name] ?? 0) + (int)($r['count'] ?? 0);
            }
        }
        if ($sum['action'] === []) {
            return 'no_events';
        }
        $list = static function (array $m, string $key, int $n): array {
            arsort($m);
            $out = [];
            foreach (array_slice($m, 0, $n, true) as $name => $events) {
                $out[] = [$key => (string)$name, 'events' => $events];
            }
            return $out;
        };
        return ['by_action' => $list($sum['action'], 'action', 99), 'by_country' => $list($sum['country'], 'country', 10), 'by_source' => $list($sum['source'], 'source', 10)];
    }

    private function vitals(array $p): array|string
    {
        $rows = $p['rows'] ?? [];
        if ($rows === []) {
            return 'no_data';
        }
        usort($rows, static fn(array $a, array $b): int => (int)($b['count'] ?? 0) <=> (int)($a['count'] ?? 0));
        $pages = [];
        $acc = ['lcp' => [0.0, 0], 'inp' => [0.0, 0], 'cls' => [0.0, 0]]; // view-weighted mean of the page p75s, not a true site p75
        foreach ($rows as $r) {
            $w = max(1, (int)($r['count'] ?? 0));
            $q = $r['quantiles'] ?? [];
            $v = [
                'lcp' => isset($q['largestContentfulPaintP75']) ? (float)$q['largestContentfulPaintP75'] : null,
                'inp' => isset($q['interactionToNextPaintP75']) ? (float)$q['interactionToNextPaintP75'] : null,
                'cls' => isset($q['cumulativeLayoutShiftP75']) ? (float)$q['cumulativeLayoutShiftP75'] : null,
            ];
            foreach ($v as $k => $x) {
                if ($x !== null) {
                    $acc[$k][0] += $x * $w;
                    $acc[$k][1] += $w;
                }
            }
            $pages[] = [
                'path' => (string)($r['dimensions']['requestPath'] ?? ''), 'views' => (int)($r['count'] ?? 0),
                'lcp_ms' => $v['lcp'] === null ? null : (int)round($v['lcp']), 'inp_ms' => $v['inp'] === null ? null : (int)round($v['inp']),
                'cls' => $v['cls'] === null ? null : round($v['cls'], 3),
            ];
        }
        $verdicts = [];
        foreach ($acc as $k => [$sumv, $n]) {
            $val = $n > 0 ? $sumv / $n : null;
            $verdicts[$k] = ['value' => $val === null ? null : round($val, $k === 'cls' ? 3 : 0),
                'verdict' => $val === null ? null : ($val <= self::THRESHOLDS[$k][0] ? 'good' : ($val <= self::THRESHOLDS[$k][1] ? 'needs_improvement' : 'poor'))];
        }
        return ['pages' => array_slice($pages, 0, 10), 'verdicts' => $verdicts];
    }

    private function errors(array $p): array
    {
        $status = [];
        $t = ['c4xx' => 0, 'c5xx' => 0];
        $all = 0;
        foreach ($p['rows'] ?? [] as $r) {
            $code = (int)($r['edgeResponseStatus'] ?? 0);
            $n = (int)($r['requests'] ?? 0);
            $all += $n;
            if ($code >= 400 && $code < 600) {
                $status[] = ['code' => $code, 'requests' => $n];
                $t[$code < 500 ? 'c4xx' : 'c5xx'] += $n;
            }
        }
        usort($status, static fn(array $a, array $b): int => $a['code'] <=> $b['code']);
        return ['status' => $status, 'totals' => $t + ['pct_5xx' => $all > 0 ? round($t['c5xx'] / $all * 100, 2) : 0.0]];
    }
}
