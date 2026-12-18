<?php
/**
 * FastApp.
 * 12/18/26
 * @Author deepsea
 * @Contact (telegram:deepsea159)
 */

declare(strict_types=1);

namespace App\Common\Event;

class WalletTransactionEvent
{
    public function __construct(
        public readonly array $transaction,
        public readonly string $chain,
        public readonly string $direction,
        public readonly string $symbol,
    ) {}
}
