<?php

declare(strict_types=1);

namespace Kevin\WeChatPayment\Subscriber;

use Kevin\WeChatPayment\Service\WeChatPayService;
use Psr\Log\LoggerInterface;
use Shopware\Core\Checkout\Order\Aggregate\OrderTransaction\OrderTransactionEntity;
use Shopware\Core\Checkout\Order\Event\OrderStateChangeTransitionEvent;
use Shopware\Core\Checkout\Order\OrderStates;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

class RefundSubscriber implements EventSubscriberInterface
{
    public function __construct(
        private readonly WeChatPayService $weChatPayService,
        private readonly LoggerInterface $logger
    ) {}

    public static function getSubscribedEvents(): array
    {
        return [
            OrderStateChangeTransitionEvent::class => 'onOrderStateChange',
        ];
    }

    public function onOrderStateChange(OrderStateChangeTransitionEvent $event): void
    {
        $context = $event->getContext();
        $order = $event->getOrder();
        $newState = $event->getNextPlace()->getState()->getTechnicalName();

        // 当订单状态变为退款中/已退款时，发起微信退款申请
        if (
            $newState === OrderStates::STATE_REFUNDED
            || $newState === OrderStates::STATE_PARTIALLY_REFUNDED
        ) {
            $transaction = $order->getTransactions()->last();
            if (!$transaction instanceof OrderTransactionEntity) {
                return;
            }

            // 确认这个交易使用的是微信支付
            $paymentMethod = $transaction->getPaymentMethod();
            if (!$paymentMethod || $paymentMethod->getHandlerIdentifier() !== 'kevin-wechat-payment') {
                return;
            }

            $outTradeNo = $order->getOrderNumber();
            $outRefundNo = $order->getOrderNumber() . '-' . uniqid();
            $totalAmount = (int) round($order->getAmountTotal()->getTotalPrice() * 100);
            $refundAmount = (int) round($order->getAmountTotal()->getTotalPrice() * 100);

            // 如果是部分退款，可以计算实际退款金额，这里简化处理退全款
            $result = $this->weChatPayService->refund($outTradeNo, $outRefundNo, $refundAmount, $totalAmount);

            if ($result['success']) {
                $this->logger->info('WeChat refund requested successfully', [
                    'order_number' => $outTradeNo,
                    'refund_no' => $outRefundNo,
                    'amount' => $refundAmount,
                ]);
            } else {
                $this->logger->error('WeChat refund request failed', [
                    'order_number' => $outTradeNo,
                    'error' => $result['message'] ?? 'Unknown error',
                ]);
            }
        }
    }
}
