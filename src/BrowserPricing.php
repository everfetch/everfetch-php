<?php
declare(strict_types=1);

namespace Everfetch;

use InvalidArgumentException;
use OverflowException;

/** A single Everfetch browser-time price, expressed in micro-USD. */
final class BrowserPricing
{
    public const CATALOG = 'https://everfetch.com/price-list.json';

    public function __construct(
        public readonly string $version,
        public readonly int $ratePerHourMicroUsd
    ) {
        if (trim($version) === '' || $ratePerHourMicroUsd <= 0 ||
            $ratePerHourMicroUsd > 9007199254740991) {
            throw new InvalidArgumentException('Unsupported Everfetch browser pricing');
        }
    }

    /** Parse a saved public price list. No network request is made. */
    public static function fromJson(string $json): self
    {
        if (str_starts_with($json, "\xEF\xBB\xBF")) {
            $json = substr($json, 3);
        }
        $doc = json_decode($json, true, 512, JSON_THROW_ON_ERROR);
        $item = $doc['items']['browser_session_second'] ?? null;
        if (!is_array($doc) || !is_array($item)
            || ($doc['schemaVersion'] ?? null) !== 1
            || ($doc['currency'] ?? null) !== 'USD'
            || ($doc['moneyUnit'] ?? null) !== 'microUsd'
            || ($doc['microUsdPerUsd'] ?? null) !== 1000000
            || ($doc['rounding']['browserTime'] ?? null) !== 'per_second_no_minimum'
            || ($doc['rounding']['formula'] ?? null) !== 'floor(seconds * ratePerHourMicroUsd / 3600)'
            || ($item['status'] ?? null) !== 'active'
            || ($item['meterUnit'] ?? null) !== 'session_second'
            || ($item['billingGranularity'] ?? null) !== 'second'
            || ($item['minimumSeconds'] ?? null) !== 0
            || !is_string($doc['version'] ?? null)
            || !is_int($item['ratePerHourMicroUsd'] ?? null)
        ) {
            throw new InvalidArgumentException('Unsupported Everfetch browser pricing');
        }
        return new self($doc['version'], $item['ratePerHourMicroUsd']);
    }

    private static function nonNegative(int $value): int
    {
        if ($value < 0) {
            throw new InvalidArgumentException('Quantity must be non-negative');
        }
        return $value;
    }

    private static function combined(int $a, int $b, int $rest): int
    {
        if ($b !== 0 && $a > intdiv(PHP_INT_MAX - $rest, $b)) {
            throw new OverflowException('Estimate exceeds the integer range');
        }
        return $a * $b + $rest;
    }

    /** Cost of one aggregated billing line, rounded down to whole micro-USD. */
    public function costMicroUsd(int $tabSeconds): int
    {
        self::nonNegative($tabSeconds);
        $rate = $this->ratePerHourMicroUsd;
        $tail = ($tabSeconds % 3600) * intdiv($rate, 3600)
              + intdiv(($tabSeconds % 3600) * ($rate % 3600), 3600);
        return self::combined(intdiv($tabSeconds, 3600), $rate, $tail);
    }

    /** Greatest number of tab-seconds covered by the budget after rounding. */
    public function maxTabSeconds(int $budgetMicroUsd): int
    {
        self::nonNegative($budgetMicroUsd);
        $rate = $this->ratePerHourMicroUsd;
        $remaining = $budgetMicroUsd % $rate;
        $lo = 0;
        $hi = 3600;
        while ($hi - $lo > 1) {
            $mid = intdiv($lo + $hi, 2);
            if ($this->costMicroUsd($mid) <= $remaining) {
                $lo = $mid;
            } else {
                $hi = $mid;
            }
        }
        return self::combined(intdiv($budgetMicroUsd, $rate), 3600, $lo);
    }

    /** Exact decimal dollars with six fractional digits. */
    public static function formatUsd(int $microUsd): string
    {
        self::nonNegative($microUsd);
        return sprintf('%d.%06d', intdiv($microUsd, 1000000), $microUsd % 1000000);
    }
}
