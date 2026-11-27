<?php
// 行情驱动（2026-11-24 升级）：
// - 每 1 秒执行一次轻量 tick（只更新价格，保证前台价格连续平滑变化）；
// - 每 30 秒用后台异步方式触发一次完整行情（K线落库/结算），不再阻塞轻量 tick。
$lightUrl = 'http://nginx/index/getdata/get?light=1';
$fullUrl  = 'http://nginx/index/getdata/get';
$i = 0;

while (true) {
    $i++;
    if ($i % 30 === 0) {
        // 异步触发完整行情，避免完整请求耗时导致轻量 tick 停顿
        @exec("php -r \"@file_get_contents('$fullUrl');\" > /dev/null 2>&1 &");
        echo date('H:i:s') . " full-spawn" . PHP_EOL;
    }
    $ch = curl_init($lightUrl);
    curl_setopt_array($ch, array(
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => 20,
        CURLOPT_CONNECTTIMEOUT => 5,
        CURLOPT_USERAGENT      => 'wpj-quote-worker/4.0',
    ));
    $res = curl_exec($ch);
    $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    echo date('H:i:s') . " light http=$code bytes=" . strlen((string)$res) . PHP_EOL;
    sleep(1);
}
