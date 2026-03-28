<?php

declare(strict_types=1);

namespace Kevin\WeChatPayment\Payment;

use Kevin\WeChatPayment\Service\WeChatPayService;
use Shopware\Core\Checkout\Order\Aggregate\OrderTransaction\OrderTransactionStateHandler;
use Shopware\Core\Checkout\Payment\Cart\AsyncPaymentTransactionStruct;
use Shopware\Core\Checkout\Payment\Cart\PaymentHandler\AsynchronousPaymentHandlerInterface;
use Shopware\Core\Checkout\Payment\Exception\AsyncPaymentProcessException;
use Shopware\Core\Framework\Validation\DataBag\RequestDataBag;
use Shopware\Core\System\SalesChannel\SalesChannelContext;
use Shopware\Storefront\Controller\ErrorController;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

class WeChatPaymentHandler implements AsynchronousPaymentHandlerInterface
{
    public function __construct(
        private readonly OrderTransactionStateHandler $transactionStateHandler,
        private readonly WeChatPayService $weChatPayService,
        private readonly UrlGeneratorInterface $urlGenerator,
        private readonly ErrorController $errorController
    ) {}

    public function pay(
        AsyncPaymentTransactionStruct $transaction,
        RequestDataBag $dataBag,
        SalesChannelContext $salesChannelContext
    ): RedirectResponse {
        $transactionId = $transaction->getOrderTransaction()->getId();
        $order = $transaction->getOrder();

        try {
            // 获取异步通知URL
            $notifyUrl = $this->urlGenerator->generate(
                'api.wechat.payment.webhook',
                [],
                UrlGeneratorInterface::ABSOLUTE_URL
            );

            // 默认创建Native扫码支付 (适配PC端商城场景)
            $result = $this->weChatPayService->createPrepayOrderNative($order, $notifyUrl);

            if (!$result['success']) {
                throw new \Exception($result['message']);
            }

            // 将支付code_url存储到session供前端显示二维码
            // 如果是JSAPI则保存jsapi_params到session

            $redirectUrl = $transaction->getReturnUrl();

            // 跳转到结账完成页，前端页面会轮询检测支付结果并显示二维码
            return new RedirectResponse($redirectUrl);
        } catch (\Exception $e) {
            throw new AsyncPaymentProcessException(
                $transactionId,
                'WeChat payment initialization failed: ' . $e->getMessage()
            );
        }
    }

    public function finalize(
        AsyncPaymentTransactionStruct $transaction,
        Request $request,
        SalesChannelContext $salesChannelContext
    ): void {
        $transactionId = $transaction->getOrderTransaction()->getId();
        $context = $salesChannelContext->getContext();

        // 在return页面用户已经看到支付二维码
        // 实际支付结果会通过webhook回调异步更新订单状态
        // 这里只做初始化标记，如果支付成功webhook会将状态改为paid

        // 如果是从微信浏览器返回，尝试验证支付结果
        $this->transactionStateHandler->process($transactionId, $context);
    }
}
