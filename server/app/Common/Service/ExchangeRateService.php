<?php

declare(strict_types=1);

namespace App\Common\Service;

use App\Common\Tools;

/** USDT 汇率与目标币种：列表展示与购物车结算共用。 */
final class ExchangeRateService
{
    public const CACHE_KEY = 'exchange_rate';

    /** 访问者国内 cny、国外 usdt，与发布端 price-type 一致。 */
    public function targetPriceType(string $ip): string
    {
        return ChinaIpService::isDomestic($ip) ? 'cny' : 'usdt';
    }

    /**
     * 把标价换算成目标币种；无汇率时保留标价与币种。
     * @return array{0: float|int, 1: string}
     */
    public function convert(float $price, string $priceType, string $targetType): array
    {
        if (empty($priceType) || $priceType == $targetType) {
            return [$price, $targetType];
        }
        $rate = Tools::getCache()->get(self::CACHE_KEY);
        if (empty($rate['cny'])) {
            return [$price, $priceType];
        }
        $value = $priceType == 'cny' ? $price / $rate['cny'] : $price * $rate['cny'];

        return [round($value, 2), $targetType];
    }
}
