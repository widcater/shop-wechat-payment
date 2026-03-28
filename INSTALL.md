# Shopware 微信支付插件 安装说明

## 环境要求

- Shopware 6.4+ / 6.5+ / 6.6+
- PHP >= 7.4，且开启 openssl, guzzlehttp
- 已申请微信支付商户账户，并已下载商户证书

## 安装步骤

### 1. 安装插件到 Shopware

将此仓库放入 `custom/plugins/KevinWeChatPayment` 目录，或者通过 composer 加载：

```bash
composer config repositories.kevin-wechat-payment vcs /path/to/this/repo
composer require kevin/wechat-payment
```

然后在 Shopware 后台刷新缓存，安装插件：

```bash
bin/console plugin:refresh
bin/console plugin:install --activate KevinWeChatPayment
bin/console cache:clear
```

### 2. 配置环境变量

在你的 `.env` 文件中添加配置：

```env
###> kevin/wechat-payment
WECHAT_PAYMENT_APP_ID=你的公众号/小程序AppID
WECHAT_PAYMENT_MCH_ID=你的商户号
WECHAT_PAYMENT_API_V3_KEY=你的APIv3密钥
WECHAT_PAYMENT_CERT_PATH=/path/to/apiclient_cert.pem
WECHAT_PAYMENT_KEY_PATH=/path/to/apiclient_key.pem
WECHAT_PAYMENT_WECHAT_CERT_PATH=/path/to/wechatpay-cert.pem
WECHAT_PAYMENT_SANDBOX=false
```

> 说明：
- `WECHAT_PAYMENT_CERT_PATH` 是你商户证书 `apiclient_cert.pem 的绝对路径
- `WECHAT_PAYMENT_KEY_PATH` 是你商户私钥 `apiclient_key.pem 的绝对路径
- `WECHAT_PAYMENT_WECHAT_CERT_PATH` 是微信支付平台证书路径，可以从微信商户平台下载

### 3. 后台配置

进入 Shopware 后台 → 设置 → 商家设置 → 微信支付设置

填写参数即可。然后进入 设置 → 支付 激活微信支付方式。

### 4. 配置Webhook

微信支付异步通知地址为：

```
https://你的域名/api/wechat-payment/webhook
```

在微信商户平台填写到你的App中配置即可。

## 支持的支付方式

- **Native扫码支付**：PC端场景，用户扫码支付（默认）
- **JSAPI支付**：公众号/小程序内H5场景
- **H5支付**：外部浏览器唤起微信支付
- **App支付**：原生App调用微信支付

## 功能

- ✅ 自动处理支付结果异步通知
- ✅ 自动验签解密
- ✅ 订单状态自动更新
- ✅ 退款同步（Shopware后台退款自动同步到微信
- ✅ 支持微信退款结果异步通知

## 开发说明

项目地址：`/home/kevin/.openclaw/workspace/vm/shopware-wechat-payment

## License

MIT
