<?php
/**
 * FastApp.
 * 12/18/26
 * @Author deepsea
 * @Contact (telegram:deepsea159)
 */

declare(strict_types=1);

namespace App\Process\Crontab;

use App\Common\Service\ExchangeRateService;
use App\Common\Tools;
use GuzzleHttp\Client;
use Hyperf\Crontab\Annotation\Crontab;

/** 每天 1 点拉取 1 USDT 兑 CNY 汇率并缓存。 */
#[Crontab(
    rule: '0 1 * * *',
    name: 'ExchangeRate',
    memo: '缓存 USDT 兑 CNY 汇率',
    enable: false
)]
class ExchangeRateCrontab
{
    private const CACHE_KEY = ExchangeRateService::CACHE_KEY;
    private const CACHE_TTL = 172800;

    public function execute(): void
    {
        $options = ['verify' => false];
        $proxy = env('APP_HTTP_PROXY');
        if ($proxy) {
            $options['proxy'] = $proxy;
        }
        $client = new Client($options);

        $url = 'https://api.coingecko.com/api/v3/simple/price?ids=tether&vs_currencies=cny';
        $res = $client->get($url, [
            'headers' => ['Accept-Encoding' => 'identity'],
        ]);
        $data = json_decode($res->getBody()->getContents(), true);
        if (empty($data['tether'])) {
            return;
        }

        Tools::getCache()->set(self::CACHE_KEY, [
            'cny' => $data['tether']['cny'],
        ], self::CACHE_TTL);
    }
}
