<?php

declare(strict_types=1);

namespace Kevin\WeChatPayment\Service;

use Exception;

class WeChatSigner
{
    /**
     * SHA256-RSA2048 签名
     *
     * @throws Exception
     */
    public static function sign(string $body, string $privateKeyPath, string $mchId): string
    {
        $timestamp = time();
        $nonce = self::getNonce();
        $signatureType = 'SHA256-RSA2048';

        $message = $timestamp . "\n" . $nonce . "\n" . $body . "\n";

        $privateKey = openssl_pkey_get_private(file_get_contents($privateKeyPath));
        if (!$privateKey) {
            throw new Exception("Cannot load private key from {$privateKeyPath}");
        }

        openssl_sign($message, $signature, $privateKey, OPENSSL_ALGO_SHA256);
        openssl_free_key($privateKey);

        $signatureBase64 = base64_encode($signature);

        return sprintf(
            'WECHATPAY2-%s mchid=%s,nonce=%s,timestamp=%s,serial_no=%s,signature=%s',
            $signatureType,
            $mchId,
            $nonce,
            $timestamp,
            $signatureBase64
        );
        // 注意: serial_no 需要是证书序列号，实际使用需补充
    }

    /**
     * 验证微信回调签名
     *
     * @throws Exception
     */
    public static function verify(
        string $wechatPayCert,
        string $signature,
        string $timestamp,
        string $nonce,
        string $body
    ): bool {
        $message = $timestamp . "\n" . $nonce . "\n" . $body . "\n";
        $publicKey = openssl_pkey_get_public($wechatPayCert);

        if (!$publicKey) {
            throw new Exception("Cannot load WeChat Pay public certificate");
        }

        $result = openssl_verify($message, base64_decode($signature), $publicKey, OPENSSL_ALGO_SHA256);
        openssl_free_key($publicKey);

        return $result === 1;
    }

    /**
     * 生成随机字符串
     */
    private static function getNonce(int $length = 32): string
    {
        $chars = 'abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789';
        $nonce = '';
        for ($i = 0; $i < $length; $i++) {
            $nonce .= $chars[mt_rand(0, strlen($chars) - 1)];
        }
        return $nonce;
    }
}
