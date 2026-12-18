<?php
/**
 * FastApp.
 * 1/3/25
 * @Author deepsea
 * @Contact (telegram:deepsea159)
 */

declare(strict_types=1);

namespace App\Process\CryptoTransfer;

use App\Common\Event\WalletTransactionEvent;
use App\Common\Tools;
use Hyperf\Process\AbstractProcess;
use Swoole\Coroutine\Http\Client;
use Swoole\WebSocket\Frame;

abstract class AbstractCryptoListenerProcess extends AbstractProcess
{
    protected const NATIVE_TOKEN_DECIMALS = 18;
    protected const USDT_DECIMALS = 6;
    protected const ERC20_TRANSFER_METHOD = 'a9059cbb';

    protected ?Client $client = null;
    protected bool $shouldStop = false;

    abstract protected function getChainName(): string;

    abstract protected function getWebSocketUrl(): string;

    abstract protected function getUsdtContractAddress(): string;

    abstract protected function getReceiveAddress(): string;

    public function stop(): bool
    {
        $this->shouldStop = true;
        if ($this->client != null) {
            return $this->client->close();
        }
        return true;
    }

    public function handle(): void
    {
        Tools::console(sprintf('[%s] Process started', $this->getChainName()), 'info');
        while (!$this->shouldStop) {
            try {
                $this->initClient();
                $this->formatData();
            } catch (\Throwable $e) {
                \Hyperf\Support\make(\Hyperf\Contract\StdoutLoggerInterface::class)->error(
                    sprintf('[%s] Process error: %s', $this->getChainName(), $e->getMessage())
                );
                sleep(5);
            }
        }
    }

    protected function initClient(): void
    {
        $parts = parse_url('wss://' . $this->getWebSocketUrl());
        $this->client = new Client($parts['host'], $parts['port'] ?? 443, true);
        $settings = $this->swooleProxySettings();
        if (!empty($settings)) {
            $this->client->set($settings);
        }
        if (!$this->client->upgrade($parts['path'] ?? '/')) {
            throw new \RuntimeException(sprintf('[%s] 建立 WSS 连接失败', $this->getChainName()));
        }

        // 订阅新区块，本币与 USDT 均从区块交易中解析
        $this->client->push(json_encode([
            'jsonrpc' => '2.0',
            'id' => time(),
            'method' => 'eth_subscribe',
            'params' => ['newHeads'],
        ], JSON_UNESCAPED_UNICODE));
    }

    /** 代理地址，来自 APP_HTTP_PROXY；未配置时为空。 */
    protected function proxy(): string
    {
        $proxy = env('APP_HTTP_PROXY', '');
        if (empty($proxy)) {
            return '';
        }
        return $proxy;
    }

    /** Swoole 协程客户端的代理设置，供 WSS 连接使用。 */
    protected function swooleProxySettings(): array
    {
        $proxy = $this->proxy();
        if (empty($proxy)) {
            return [];
        }
        $parts = parse_url($proxy);
        if (empty($parts['host']) || empty($parts['port'])) {
            return [];
        }
        $settings = [
            'http_proxy_host' => $parts['host'],
            'http_proxy_port' => $parts['port'],
        ];
        if (!empty($parts['user'])) {
            $settings['http_proxy_user'] = $parts['user'];
            $settings['http_proxy_password'] = $parts['pass'] ?? '';
        }
        return $settings;
    }

    protected function formatData(): void
    {
        while (!$this->shouldStop) {
            /** @var Frame $frame */
            $frame = $this->client->recv();
            if ($frame == null) {
                continue;
            }

            $response = json_decode($frame->data, true);
            if (!is_array($response)) {
                continue;
            }

            // 处理新区块通知
            if (isset($response['method'])
                && $response['method'] == 'eth_subscription'
                && isset($response['params']['result']['hash'])) {
                $this->client->push(json_encode([
                    'jsonrpc' => '2.0',
                    'id' => time(),
                    'method' => 'eth_getBlockByHash',
                    'params' => [$response['params']['result']['hash'], true],
                ]));
                continue;
            }

            if (!isset($response['result']['transactions'])) {
                continue;
            }

            $tranNative = [];
            $tranUsdt = [];
            foreach ($response['result']['transactions'] as $tx) {
                if (empty($tx['from']) || empty($tx['to'])) {
                    continue;
                }

                // USDT 转账：收款合约为配置的 USDT 地址，input 为标准 transfer 调用
                if ($tx['to'] == $this->getUsdtContractAddress()
                    && substr($tx['input'], 2, 8) == self::ERC20_TRANSFER_METHOD) {
                    $record = $this->decodeUsdtInput($tx['input']);
                    if ($this->isReceiveRelated($tx['from'], $record['to'])) {
                        $record['txid'] = $tx['hash'];
                        $record['from'] = $tx['from'];
                        $tranUsdt[] = $record;
                    }
                    continue;
                }

                // 原生币转账（value > 0 且 input 为空），只保留与收款地址相关的记录
                if (hexdec($tx['value']) > 0
                    && ($tx['input'] == '0x' || $tx['input'] == '0x0')
                    && $this->isReceiveRelated($tx['from'], $tx['to'])) {
                    $tranNative[] = [
                        'txid' => $tx['hash'],
                        'from' => $tx['from'],
                        'to' => $tx['to'],
                        'value' => hexdec($tx['value']) / (10 ** self::NATIVE_TOKEN_DECIMALS),
                        'raw' => $tx['input'] ?? '',
                    ];
                }
            }

            $this->dispatchTransactions($tranNative, $this->getChainName());
            $this->dispatchTransactions($tranUsdt, 'usdt');
        }
    }

    /** input: 0x + 方法ID(8) + 地址(64) + 金额(64) + 附加数据；原文透传，订单号由监听业务提取 */
    protected function decodeUsdtInput(string $input): array
    {
        $toHex = substr($input, 10, 64);
        $valueHex = substr($input, 74, 64);

        return [
            'to' => '0x' . substr($toHex, 24),
            'value' => hexdec($valueHex) / (10 ** self::USDT_DECIMALS),
            'raw' => $input,
        ];
    }

    protected function dispatchTransactions(array $records, string $symbol): void
    {
        $address = $this->getReceiveAddress();
        foreach ($records as $record) {
            if ($record['to'] == $address) {
                Tools::eventDispatcher(new WalletTransactionEvent($record, $this->getChainName(), 'to', $symbol));
            }
            if ($record['from'] == $address) {
                Tools::eventDispatcher(new WalletTransactionEvent($record, $this->getChainName(), 'from', $symbol));
            }
        }
    }

    protected function isReceiveRelated(string $from, string $to): bool
    {
        $address = $this->getReceiveAddress();
        if (empty($address)) {
            return false;
        }
        return $from == $address || $to == $address;
    }
}
