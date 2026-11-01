<?php
/**
 * SMCstylus_Dashboard – ECB exchange rates.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-dashboard
 */
declare(strict_types=1);

namespace SMCstylus\Dashboard\Model\Rate;

use Magento\Framework\HTTP\Client\Curl;

class EcbSource implements SourceInterface
{
    private const BASE_URL = 'https://www.ecb.europa.eu/stats/eurofxref/';
    private const HISTORY_DAYS = 90;

    /** @var Curl */
    private Curl $curl;

    /**
     * @param Curl $curl
     */
    public function __construct(Curl $curl)
    {
        $this->curl = $curl;
    }

    /**
     * @throws \RuntimeException on HTTP or parse failure
     */
    public function fetch(?\DateTimeImmutable $since): array
    {
        if ($since === null) {
            return $this->parseXml($this->download('eurofxref-daily.xml'));
        }
        $limit = new \DateTimeImmutable('-' . (self::HISTORY_DAYS - 2) . ' days');
        $days = $since < $limit
            ? $this->parseZip($this->download('eurofxref-hist.zip'))
            : $this->parseXml($this->download('eurofxref-hist-90d.xml'));
        $from = $since->format('Y-m-d');
        return array_filter($days, static fn(string $day): bool => $day >= $from, ARRAY_FILTER_USE_KEY);
    }

    private function download(string $file): string
    {
        $this->curl->setTimeout(30);
        $this->curl->get(self::BASE_URL . $file);
        if ($this->curl->getStatus() !== 200 || $this->curl->getBody() === '') {
            throw new \RuntimeException('ECB download failed: ' . $file . ' (HTTP ' . $this->curl->getStatus() . ')');
        }
        return $this->curl->getBody();
    }

    /**
     * @return array<string, array<string, float>>
     */
    private function parseXml(string $xml): array
    {
        $doc = simplexml_load_string($xml);
        if ($doc === false) {
            throw new \RuntimeException('ECB XML is not valid');
        }
        $days = [];
        foreach ($doc->xpath("//*[local-name()='Cube'][@time]") ?: [] as $dayNode) {
            foreach ($dayNode->xpath("*[local-name()='Cube'][@currency]") ?: [] as $cube) {
                $rate = (float)$cube['rate'];
                if ($rate > 0) {
                    $days[(string)$dayNode['time']][(string)$cube['currency']] = $rate;
                }
            }
        }
        return $days;
    }

    /**
     * The history zip holds one CSV: header "Date,USD,...", rows "2026-10-30,1.16,N/A,...".
     *
     * @return array<string, array<string, float>>
     */
    private function parseZip(string $zipBytes): array
    {
        $tmp = tempnam(sys_get_temp_dir(), 'ecb');
        $zip = new \ZipArchive();
        $opened = false;
        try {
            file_put_contents($tmp, $zipBytes);
            $opened = $zip->open($tmp) === true;
            if (!$opened || ($csv = $zip->getFromIndex(0)) === false) {
                throw new \RuntimeException('ECB history zip is not valid');
            }
        } finally {
            if ($opened) {
                $zip->close();
            }
            @unlink($tmp);
        }
        $lines = preg_split('/\R/', trim($csv)) ?: [];
        $codes = array_map('trim', explode(',', (string)array_shift($lines)));
        $days = [];
        foreach ($lines as $line) {
            $cells = array_map('trim', explode(',', $line));
            foreach ($cells as $i => $cell) {
                if ($i > 0 && ($codes[$i] ?? '') !== '' && is_numeric($cell) && (float)$cell > 0) {
                    $days[$cells[0]][$codes[$i]] = (float)$cell;
                }
            }
        }
        return $days;
    }
}
