<?php
/**
 * FastApp.
 * 1/3/25
 * @Author deepsea
 * @Contact (telegram:deepsea159)
 */

declare(strict_types=1);

namespace App\Process\CryptoTransfer;

use Hyperf\Process\Annotation\Process;

#[Process(name: 'EthListenerProcess')]
class EthListenerProcess extends AbstractCryptoListenerProcess
{
    public function isEnable($server): bool
    {
        return false;
//        return env('APP_ENV') === 'prod';
    }

    protected function getChainName(): string
    {
        return 'ETH';
    }

    protected function getWebSocketUrl(): string
    {
        return Config::ETH_URL;
    }

    protected function getUsdtContractAddress(): string
    {
        return Config::ERC20_CONTRACT_ADDRESS_USDT;
    }

    protected function getReceiveAddress(): string
    {
        return Config::ETH_RECEIVE_ADDRESS;
    }
}