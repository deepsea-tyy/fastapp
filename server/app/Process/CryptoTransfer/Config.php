<?php
/**
 * FastApp.
 * 1/6/25
 * @Author deepsea
 * @Contact (telegram:deepsea159)
 */

declare(strict_types=1);

namespace App\Process\CryptoTransfer;

class Config
{
    const TRC20_CONTRACT_ADDRESS_USDT = "TR7NHqjeKQxGTCi8q8ZY4pL8otSzgjLj6t";
    const ERC20_CONTRACT_ADDRESS_USDT = "0xdac17f958d2ee523a2206206994597c13d831ec7";
    const BEP20_CONTRACT_ADDRESS_USDT = "0x55d398326f99059ff775485246999027b3197955";
    const ETH_URL = 'eth-mainnet.g.alchemy.com/v2/cm8pr97xeeXwcZJptuIRHit3yCmIpLkB';
    const BNB_URL = 'bnb-mainnet.g.alchemy.com/v2/cm8pr97xeeXwcZJptuIRHit3yCmIpLkB';
    const TRX_URL = 'https://api.trongrid.io';

    /** 各链收款地址：按链单独配置，便于分别调整。 */
    const ETH_RECEIVE_ADDRESS = 'ethethethethethetheth';
    const BNB_RECEIVE_ADDRESS = 'bnbbnbbnbbnbbnbbnbbnb';
    const TRX_RECEIVE_ADDRESS = 'trxtrxtrxtrxtrxtrxtrx';

}