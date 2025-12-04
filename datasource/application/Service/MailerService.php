<?php

namespace app\Service;

use app\internal\mailer\Mailer;
use app\internal\model\Order;
use function app\internal\mailRenderHTML;
use function app\internal\moneyCurrency;
use function app\internal\moneyFormatAmount;
use function app\internal\phoneNumberNormalize;

/**
 * EMailService
 */
class MailerService
{

    private Mailer $mailer;

    public function __construct(Mailer $mailer)
    {
        $this->mailer = $mailer;
    }

    /**
     * 获取 实例
     * @return self
     * @throws \Exception
     */
    public static function instance(): self
    {
        static $instance = null;
        if (empty($instance)) {
            $instance = new self(
                \app\internal\mailer()
            );
        }
        return $instance;
    }

    /**
     * 渲染邮件模板
     *
     * @param string $templateName
     * @param array $variables
     * @return string
     */
    public static function renderHTML(string $templateName, array $variables = []): string
    {
        // 设置模板文件路径
        return mailRenderHTML($templateName, $variables);
    }

    /**
     * 发送订单支付成功邮件
     *
     * @param string $toEmail
     * @param Order $order
     * @return bool
     * @throws \Exception
     */
    public static function sendOrderPaid(string $toEmail, Order $order): bool
    {
        $subject = 'MUAMAU Order Payment Successful';
        $body    = self::renderHTML('order-paid', [
            'order_number'      => $order->ordernumber,
            'create_date'       => date('d.m.Y', $order->addtime),
            'number_name'       => $order->contacts,
            'phone_code'        => '+84',
            'phone_number'      => phoneNumberNormalize($order->telephone),
            'address'           => "{$order->address} , {$order->area} , {$order->city} , {$order->province} , {$order->country}",
            'goods_name'        => $order->getOrderGoods()->getGoodsName(),
            'quantity'          => $order->getOrderGoods()->getQuantity(),
            'currency'          => moneyCurrency()->symbol(),
            'goods_unit_price'  => moneyFormatAmount($order->getOrderGoods()->getUnitPrice()),
            'goods_total_price' => moneyFormatAmount($order->goods_price),
            'tax_fee'           => moneyFormatAmount($order->tax_price),
            'shipping_fee'      => moneyFormatAmount($order->freight),
            'discount_amount'   => moneyFormatAmount($order->youhui_price),
            'total_price'       => moneyFormatAmount($order->total_price)
        ]);

        return self::instance()->send($toEmail, $subject, $body, true);
    }

    /**
     * @throws \Exception
     */
    public function send(string $toEmail, string $subject, string $body, bool $isHTML = true): bool
    {
        return $this->mailer->send($toEmail, $subject, $body, $isHTML);
    }
}
