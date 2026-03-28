<?php

declare(strict_types=1);

namespace Kevin\WeChatPayment\Controller;

use Kevin\WeChatPayment\Service\WeChatPayService;
use Kevin\WeChatPayment\Service\WeChatSigner;
use Psr\Log\LoggerInterface;
use Shopware\Core\Checkout\Order\Aggregate\OrderTransaction\OrderTransactionStateHandler;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\DataAbstractionLayer\EntityRepository;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Criteria;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Filter\EqualsFilter;
use Shopware\Core\Checkout\Order\OrderEntity;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Routing\Annotation\Route;

#[Route(
    defaults: ['_routeScope' => ['api']],
)]
class WeChatWebhookController
{
    public function __construct(
        private readonly WeChatPayService $weChatPayService,
        private readonly EntityRepository $orderRepository,
        private readonly EntityRepository $orderTransactionRepository,
        private readonly OrderTransactionStateHandler $transactionStateHandler,
        private readonly LoggerInterface $logger,
        private readonly string $wechatPayCertPath,
        private readonly string $apiV3Key
    ) {}

    #[Route('/wechat-payment/webhook', name: 'api.wechat.payment.webhook', methods: ['POST'])]
    public function webhook(Request $request, Context $context): JsonResponse
    {
        $body = $request->getContent();
        $signature = $request->headers->get('Wechatpay-Signature', '');
        $timestamp = $request->headers->get('Wechatpay-Timestamp', '');
        $nonce = $request->headers->get('Wechatpay-Nonce', '');

        // 验证签名
        try {
            $wechatPayCert = file_get_contents($this->wechatPayCertPath);
            if (!$wechatPayCert || !WeChatSigner::verify($wechatPayCert, $signature, $timestamp, $nonce, $body)) {
                $this->logger->warning('WeChat webhook signature verification failed');
                return new JsonResponse(['code' => 400, 'message' => 'Invalid signature'], 400);
            }
        } catch (\Exception $e) {
            $this->logger->error('WeChat signature verification error: ' . $e->getMessage());
            return new JsonResponse(['code' => 500, 'message' => 'Signature verification error'], 500);
        }

        $data = json_decode($body, true);
        $eventType = $data['event_type'] ?? '';

        if ($eventType === 'TRANSACTION.SUCCESS') {
            $resource = $data['resource'] ?? [];
            // 解密resource得到实际支付结果
            // 微信v3需要解密，这里使用apiv3key解密

            $decryptedData = $this->decryptResource($resource);
            if (!$decryptedData) {
                $this->logger->error('Failed to decrypt WeChat webhook resource');
                return new JsonResponse(['code' => 400, 'message' => 'Decryption failed'], 400);
            }

            $outTradeNo = $decryptedData['out_trade_no'] ?? null;
            $tradeState = $decryptedData['trade_state'] ?? '';

            if ($outTradeNo && $tradeState === 'SUCCESS') {
                // 通过订单号查询订单
                $criteria = new Criteria();
                $criteria->addFilter(new EqualsFilter('orderNumber', $outTradeNo));

                $orderResult = $this->orderRepository->search($criteria, $context);
                $order = $orderResult->first();

                if ($order instanceof OrderEntity) {
                    // 获取最新交易并标记为已支付
                    $transactions = $order->getTransactions();
                    if ($transactions && $latestTransaction = $transactions->last()) {
                        $transactionId = $latestTransaction->getId();
                        $this->transactionStateHandler->pay($transactionId, $context);

                        $this->logger->info('WeChat payment successful and order marked as paid', [
                            'order_number' => $outTradeNo,
                            'transaction_id' => $transactionId,
                        ]);
                    }
                } else {
                    $this->logger->warning('WeChat webhook: order not found', [
                        'order_number' => $outTradeNo,
                    ]);
                }
            }
        } elseif ($eventType === 'REFUND.SUCCESS') {
            // 退款成功回调处理
            $this->logger->info('WeChat refund success callback received');
            // TODO: 处理退款成功通知
        }

        // 微信要求必须返回200且code为SUCCESS
        return new JsonResponse([
            'code' => 'SUCCESS',
            'message' => 'OK',
        ]);
    }

    /**
     * 使用APIV3密钥解密回调资源
     */
    private function decryptResource(array $resource): ?array
    {
        // 微信回调使用AES-256-GCM加密
        // 密钥是APIv3密钥的32位hash值
        $associatedData = $resource['associated_data'] ?? '';
        $nonce = $resource['nonce'] ?? '';
        $ciphertext = base64_decode($resource['ciphertext'] ?? '');

        if (empty($this->apiV3Key)) {
            return null;
        }

        $key = hash('sha256', $this->apiV3Key, true);
        $tag = substr($ciphertext, -16);
        $ciphertext = substr($ciphertext, 0, -16);

        $success = openssl_decrypt(
            $ciphertext,
            'aes-256-gcm',
            $key,
            OPENSSL_RAW_DATA,
            $nonce,
            $tag,
            $associatedData
        );

        if ($success === false) {
            return null;
        }

        return json_decode($success, true);
    }
}
