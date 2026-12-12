# Everfetch for PHP

Calculate browser-time costs and time budgets using a saved [Everfetch catalog](https://everfetch.com/price-list.json). Requires 64-bit PHP 8.1+ and JSON support. The library reads no credentials and makes no network requests.

```php
<?php
declare(strict_types=1);
require __DIR__ . '/vendor/autoload.php';

use Everfetch\BrowserPricing;

$quote = BrowserPricing::fromJson(file_get_contents('price-list.json'));
echo $quote->version, PHP_EOL;
echo BrowserPricing::formatUsd($quote->costMicroUsd(10800)), PHP_EOL;
echo $quote->maxTabSeconds(1000000), PHP_EOL;
```

Twelve tabs open for fifteen minutes each use 10,800 tab-seconds. Aggregate time for one billing line before rounding its cost down to a whole millionth of a dollar. The budget example returns the largest whole number of tab-seconds covered by a dollar. Calculations exclude add-ons, credits and taxes. An unsupported rate or an out-of-range result raises an exception.

MIT © 2026 Everfetch.
