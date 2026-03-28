<?php

declare(strict_types=1);

namespace Kevin\WeChatPayment\Service;

use GuzzleHttp\Client;
use GuzzleHttp\Exception\GuzzleException;
use Psr\Log\LoggerInterface;
use Shopware\Core\Checkout\Order\Order;
use Exception;

class WeChatPayService
{
    private Client $client;

    public function __construct(
        private readonly LoggerInterface $logger,
        private readonly string $appId,
        private readonly string $mchId,
        private readonly string $apiKey,
        private readonly string $apiV3Key,
        private readonly string $certPath,
        private readonly string $keyPath,
        bool $sandbox = false
    ) {
        $baseUri = $sandbox
            ? 'https://api.mch.weixin.qq.com/sandbox/'
            : 'https://api.mch.weixin.qq.com/';

        $this->client = new Client([
            'base_uri' => $baseUri,
            'timeout'  => 10.0,
        ]);
    }

    /**
     * 创建JSAPI预支付订单 (公众号/小程序)
     *
     * @throws Exception
     */
    public function createPrepayOrderJsapi(Order $order, string $notifyUrl, string $openid): array
    {
        $totalAmount = (int) round($order->getAmountTotal()->getTotalPrice() * 100);
        $outTradeNo = $order->getOrderNumber();

        $data = [
            'appid'        => $this->appId,
            'mchid'        => $this->mchId,
            'description'  => 'Order ' . $outTradeNo,
            'out_trade_no' => $outTradeNo,
            'notify_url'   => $notifyUrl,
            'amount'       => [
                'total'    => $totalAmount,
                'currency' => 'CNY',
            ],
            'payer' => [
                'openid' => $openid,
            ],
        ];

        try {
            $jsonData = json_encode($data, JSON_THROW_ON_ERROR);
            $authorization = WeChatSigner::sign($jsonData, $this->keyPath, $this->mchId);

            $response = $this->client->post('v3/pay/transactions/jsapi', [
                'body' => $jsonData,
                'headers' => [
                    'Authorization' => $authorization,
                    'Accept' => 'application/json',
                    'Content-Type' => 'application/json',
                    'User-Agent' => 'Shopware-WeChatPayment/1.0',
                ],
            ]);

            $result = json_decode($response->getBody()->getContents(), true);

            $this->logger->info('WeChat JSAPI prepay order created', [
                'order_number' => $outTradeNo,
                'amount' => $totalAmount,
            ]);

            // 生成前端调起支付需要的参数
            $prepayId = $result['prepay_id'];
            $result['jsapi_params'] = $this->generateJsApiParams($prepayId);

            return [
                'success' => true,
                'data' => $result,
            ];
        } catch (GuzzleException $e) {
            $this->logger->error('WeChat prepay order failed', [
                'error' => $e->getMessage(),
                'order_number' => $outTradeNo,
            ]);

            return [
                'success' => false,
                'message' => $e->getMessage(),
            ];
        } catch (Exception $e) {
            $this->logger->error('WeChat signature generation failed', [
                'error' => $e->getMessage(),
                'order_number' => $outTradeNo,
            ]);

            return [
                'success' => false,
                'message' => $e->getMessage(),
            ];
        }
    }

    /**
     * 创建Native原生支付订单 (扫码支付)
     *
     * @throws Exception
     */
    public function createPrepayOrderNative(Order $order, string $notifyUrl): array
    {
        $totalAmount = (int) round($order->getAmountTotal()->getTotalPrice() * 100);
        $outTradeNo = $order->getOrderNumber();

        $data = [
            'appid'        => $this->appId,
            'mchid'        => $this->mchId,
            'description'  => 'Order ' . $outTradeNo,
            'out_trade_no' => $outTradeNo,
            'notify_url'   => $notifyUrl,
            'amount'       => [
                'total'    => $totalAmount,
                'currency' => 'CNY',
            ],
        ];

        try {
            $jsonData = json_encode($data, JSON_THROW_ON_ERROR);
            $authorization = WeChatSigner::sign($jsonData, $this->keyPath, $this->mchId);

            $response = $this->client->post('v3/pay/transactions/native', [
                'body' => $jsonData,
                'headers' => [
                    'Authorization' => $authorization,
                    'Accept' => 'application/json',
                    'Content-Type' => 'application/json',
                ],
            ]);

            $result = json_decode($response->getBody()->getContents(), true);

            $this->logger->info('WeChat Native prepay order created', [
                'order_number' => $outTradeNo,
                'amount' => $totalAmount,
            ]);

            return [
                'success' => true,
                'code_url' => $result['code_url'] ?? '',
                'data' => $result,
            ];
        } catch (GuzzleException $e) {
            $this->logger->error('WeChat Native prepay failed', [
                'error' => $e->getMessage(),
                'order_number' => $outTradeNo,
            ]);

            return [
                'success' => false,
                'message' => $e->getMessage(),
            ];
        }
    }

    /**
     * 生成JSAPI前端调起支付参数
     */
    private function generateJsApiParams(string $prepayId): array
    {
        $timestamp = time();
        $nonce = bin2hex(random_bytes(16));
        $package = 'prepay_id=' . $prepayId;

        $message = $this->appId . "\n" . $timestamp . "\n" . $nonce . "\n" . $package . "\n";
        openssl_sign($message, $signature, openssl_pkey_get_private(file_get_contents($this->keyPath)), OPENSSL_ALGO_SHA256);

        return [
            'appId'     => $this->appId,
            'timeStamp' => (string)$timestamp,
            'nonceStr'  => $nonce,
            'package'   => $package,
            'signType'  => 'RSA-SHA256',
            'paySign'   => base64_encode($signature),
        ];
    }

    /**
     * 验证回调签名
     *
     * @throws Exception
     */
    public function verifyCallback(
        string $wechatPayCert,
        string $signature,
        string $timestamp,
        string $nonce,
        string $body
    ): bool {
        return WeChatSigner::verify($wechatPayCert, $signature, $timestamp, $nonce, $body);
    }

    /**
     * 查询订单
     */
    public function queryOrder(string $outTradeNo): array
    {
        try {
            $url = "v3/pay/transactions/out-trade-no/{$outTradeNo}?mchid={$this->mchId}";
            $authorization = WeChatSigner::sign('', $this->keyPath, $this->mchId);

            $response = $this->client->get($url, [
                'headers' => [
                    'Authorization' => $authorization,
                    'Accept' => 'application/json',
                ],
            ]);

            return [
                'success' => true,
                'data' => json_decode($response->getBody()->getContents(), true),
            ];
        } catch (GuzzleException $e) {
            $this->logger->error('WeChat query order failed', [
                'error' => $e->getMessage(),
                'out_trade_no' => $outTradeNo,
            ]);

            return [
                'success' => false,
                'message' => $e->getMessage(),
            ];
        } catch (Exception $e) {
            return [
                'success' => false,
                'message' => $e->getMessage(),
            ];
        }
    }

    /**
     * 退款
     */
    public function refund(string $outTradeNo, string $outRefundNo, int $refundAmount, int $totalAmount): array
    {
        $data = [
            'out_trade_no'  => $outTradeNo,
            'out_refund_no' => $outRefundNo,
            'amount'        => [
                'refund'   => $refundAmount,
                'total'    => $totalAmount,
                'currency' => 'CNY',
            ],
        ];

        try {
            $jsonData = json_encode($data, JSON_THROW_ON_ERROR);
            $authorization = WeChatSigner::sign($jsonData, $this->keyPath, $this->mchId);

            $response = $this->client->post('v3/refund/domestic/refunds', [
                'body' => $jsonData,
                'headers' => [
                    'Authorization' => $authorization,
                    'Accept' => 'application/json',
                    'Content-Type' => 'application/json',
                ],
            ]);

            $result = json_decode($response->getBody()->getContents(), true);

            $this->logger->info('WeChat refund processed', [
                'out_trade_no' => $outTradeNo,
                'refund_amount' => $refundAmount,
            ]);

            return [
                'success' => true,
                'data' => $result,
            ];
        } catch (GuzzleException $e) {
            $this->logger->error('WeChat refund failed', [
                'error' => $e->getMessage(),
                'out_trade_no' => $outTradeNo,
            ]);

            return [
                'success' => false,
                'message' => $e->getMessage(),
            ];
        } catch (Exception $e) {
            return [
                'success' => false,
                'message' => $e->getMessage(),
            ];
        }
    }
}
