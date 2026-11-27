<?php
// 行情驱动（2026-11-23 升级）：
// - 每 2 秒请求一次 ?light=1，只更新价格，保证前台价格/K线最后一口价秒级跳动；
// - 每 5 次轻量请求穿插 1 次完整请求，执行 K 线落库与订单结算，避免单次处理过慢。
$base = 'http://nginx';
$interval = 2;
$fullEvery = 5;
$i = 0;

while (true) {
    $i++;
    $light = ($i % $fullEvery === 0) ? 0 : 1;
    $url = $base . '/index/getdata/get' . ($light ? '?light=1' : '');
    $ch = curl_init($url);
    curl_setopt_array($ch, array(
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => 30,
        CURLOPT_CONNECTTIMEOUT => 5,
        CURLOPT_USERAGENT      => 'wpj-quote-worker/2.0',
    ));
    $res = curl_exec($ch);
    $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    echo date('H:i:s') . ($light ? ' light' : ' full ') . " http=$code bytes=" . strlen((string)$res) . PHP_EOL;
    sleep($interval);
}
