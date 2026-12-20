<?php

function GetMetalPrice($symbol)
{
    $allowed = ['XAU', 'XAG', 'XPT', 'XPD'];

    if (!in_array($symbol, $allowed, true)) {
        return 'N/A';
    }

    $cache_file = __DIR__ . "/cache_metal_{$symbol}.json";
    $cache_ttl = 300;

    $cached = is_readable($cache_file)
        ? json_decode(file_get_contents($cache_file), true)
        : null;

    if (isset($cached['price'], $cached['fetched_at']) &&
        is_numeric($cached['price']) &&
        time() - $cached['fetched_at'] < $cache_ttl) {

        return number_format($cached['price'], 2, '.', '');
    }

    $url = "https://api.gold-api.com/price/{$symbol}/AUD";

    $ch = curl_init($url);

    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT => 3,
        CURLOPT_TIMEOUT => 8,
        CURLOPT_SSL_VERIFYHOST => 2,
        CURLOPT_SSL_VERIFYPEER => true,
        CURLOPT_HTTPHEADER => ['Accept: application/json']
    ]);

    $raw = curl_exec($ch);
    $status = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $error = curl_error($ch);

    curl_close($ch);

    $data = json_decode($raw ?: '', true);

    if ($status === 200 &&
        ($data['symbol'] ?? null) === $symbol &&
        ($data['currency'] ?? null) === 'AUD' &&
        is_numeric($data['price'] ?? null) &&
        $data['price'] > 0) {

        $data['fetched_at'] = time();

        if (@file_put_contents(
            $cache_file, json_encode($data), LOCK_EX
        ) === false) {
            error_log("Cannot write commodity cache: $symbol");
        }

        return number_format($data['price'], 2, '.', '');
    }

    error_log("Commodity API failure: $symbol HTTP=$status $error");

    if (isset($cached['price']) && is_numeric($cached['price'])) {
        return number_format($cached['price'], 2, '.', '') . '*';
    }

    return 'N/A';
}
//
// Brent crude oil - EIA daily spot price via DataHub
//

function GetBrentPrice()
{
    $cache_file = __DIR__ . '/cache_brent.json';
    $cache_ttl = 3600; // One hour

    $cached = is_readable($cache_file)
        ? json_decode(file_get_contents($cache_file), true)
        : null;

    if (isset($cached['price'], $cached['date'], $cached['fetched_at']) &&
        is_numeric($cached['price']) &&
        time() - $cached['fetched_at'] < $cache_ttl) {

        return $cached;
    }

    $url = 'https://raw.githubusercontent.com/datasets/'
         . 'oil-prices/main/data/brent-daily.csv';

    $ch = curl_init($url);

    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT => 3,
        CURLOPT_TIMEOUT => 15,
        CURLOPT_SSL_VERIFYHOST => 2,
        CURLOPT_SSL_VERIFYPEER => true
    ]);

    $raw = curl_exec($ch);
    $status = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $error = curl_error($ch);

    curl_close($ch);

    if ($status === 200 && is_string($raw)) {

        $latest = null;

        foreach (explode("\n", trim($raw)) as $line) {

            $row = str_getcsv(trim($line), ',', '"', '');

            if (count($row) < 2) {
                continue;
            }

            [$date, $price] = $row;

            if (preg_match('/^\d{4}-\d{2}-\d{2}$/D', $date) &&
                is_numeric($price) &&
                $price > 0 &&
                ($latest === null || $date > $latest['date'])) {

                $latest = [
                    'date' => $date,
                    'price' => (float)$price,
                    'currency' => 'USD',
                    'fetched_at' => time()
                ];
            }
        }

        if ($latest !== null) {

            if (@file_put_contents(
                $cache_file,
                json_encode($latest),
                LOCK_EX
            ) === false) {
                error_log('Inform: cannot write Brent cache');
            }

            return $latest;
        }
    }

    error_log("Brent API failure: HTTP=$status $error");

    if (isset($cached['price'], $cached['date']) &&
        is_numeric($cached['price'])) {
        $cached['stale'] = true;
        return $cached;
    }

    return null;
}
