<?php
/**
 * api_currency.php
 * Currency Exchange API Integration
 * Free API - no key needed
 * Source: https://www.exchangerate-api.com/
 */

function getExchangeRate($from = 'USD', $to = 'PHP') {
    $from = strtoupper($from);
    $to   = strtoupper($to);
    $url  = "https://api.exchangerate-api.com/v4/latest/" . $from;

    // Use cURL kung available
    if (function_exists('curl_init')) {
        $ch = curl_init($url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_TIMEOUT, 10);
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
        $response = curl_exec($ch);
        curl_close($ch);
    } else {
        $response = @file_get_contents($url);
    }

    if ($response === false) return null;

    $data = json_decode($response, true);
    return $data['rates'][$to] ?? null;
}

function convertCurrency($amount, $from = 'USD', $to = 'PHP') {
    $rate = getExchangeRate($from, $to);
    if ($rate === null) return null;
    return $amount * $rate;
}
?>