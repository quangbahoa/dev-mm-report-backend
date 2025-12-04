<?php

namespace app\Service;

use think\Db;

class MailService
{
    private $smtpService;

    public function __construct()
    {
        $this->smtpService = new SmtpMailService(
            get_config_value('email_host'),
            get_config_value('email_name'),
            get_config_value('email_smtp'),
            get_config_value('email_port'),
        );
    }

    /**
     * 发送邮件
     *
     * @param array $params 包含邮件发送的参数数组
     *   - 'fromEmail' (string) 发件人邮箱（可选）
     *   - 'fromName' (string) 发件人名称（可选）
     *   - 'toEmail' (string) 收件人邮箱
     *   - 'toName' (string) 收件人名称
     *   - 'subject' (string) 邮件主题
     *   - 'body' (array) 邮件正文内容
     *   - 'isHTML' (bool) 是否为 HTML 格式（默认是 true）
     *   - 'attachments' (array) 附件文件路径数组（可选）
     *
     * @return bool 发送成功返回 true，否则返回 false
     */
    public function sendHTMLMail(array $params)
    {
        $fromEmail = $params['fromEmail'] ?? get_config_value('email_name');
        $fromName  = $params['fromName'] ?? get_config_value('webtitle');
        $result    = $this->smtpService->sendMail($fromEmail, $fromName, $params['toEmail'], $params['toName'], $params['subject'], $params['body']);
        return $result;
    }

    /**
     * 读取 HTML 模板文件并替换占位符为指定变量值
     *
     * @param string $templateName 模板文件名称（不含路径）
     * @param array $variables 变量数组（键为模板中的占位符）
     * @return string 返回替换后的内容
     * @throws Exception 如果文件不存在则抛出异常
     */
    public static function emailView($templateName, array $variables = [])
    {
        // 设置模板文件路径
        $templatePath = '/../../email/template/' . $templateName;
        return view($templatePath, $variables)->getContent();
    }

    //卖家审核通过
    public static function sellerApproved($user_id)
    {
        $user = Db::name('member')->where('id', $user_id)->find();
        if ($user == null) {
            return;
        }
        $mailService = new MailService();
        $res         = $mailService->sendHTMLMail([
            'fromEmail' => 'no-replay@muamau.vn',
            'toEmail'   => $user['email'],
            'toName'    => 'Muamau',
            'subject'   => 'Chúc mừng! Đơn đăng ký người bán của bạn đã được phê duyệt',
            'body'      => self::emailView('seller-approved', [
                'name' => $user['user_name'],
            ]),
        ]);
        return $res;
    }

    //卖家审核拒绝
    public static function sellerRejected($user_id, $reason)
    {
        $user = Db::name('member')->where('id', $user_id)->find();
        if ($user == null) {
            return;
        }
        $mailService = new MailService();
        $mailService->sendHTMLMail([
            'fromEmail' => 'no-replay@muamau.vn',
            'toEmail'   => $user['email'],
            'toName'    => 'Muamau',
            'subject'   => 'Chúc mừng! Đơn đăng ký người bán của bạn đã được phê duyệt',
            'body'      => self::emailView('seller-rejected', [
//                'name'   => $user['user_name'],
//                'reason' => $reason,
            ]),
        ]);
    }

    //卖家售后
    public static function sellerSaleAfter($after_sale, $order_number, $type)
    {
        if ($after_sale['shop_id'] == 0){
            return;
        }
        $seller = Db::name('member')->where('shop_id', $after_sale['shop_id'])->find();
        if ($seller == null) {
            return;
        }
        $user = Db::name('member')->where('id', $after_sale['user_id'])->find();
        if ($user == null) {
            return;
        }
        $mailService = new MailService();
        $mailService->sendHTMLMail([
            'fromEmail' => 'no-replay@muamau.vn',
            'toEmail'   => $seller['email'],
            'toName'    => 'Muamau',
            'subject'   => 'Thông báo yêu cầu sau bán hàng mới - Mã đơn hàng:' . $order_number,
            'body'      => self::emailView('seller-sale-after', [
                'th_number'        => $after_sale['as_order_no'],
                'seller_user_name' => $seller['user_name'],
                'user_name'        => $user['user_name'],
                'order_number'     => $order_number,
                'th_reason'        => $after_sale['reason'],
                'th_content'       => $after_sale['desc'],
                'type'             => $type,
            ]),
        ]);
    }

    //用户售后邮件
    public static function userSaleAfter($afterSale, $order_number, $apply_status, $reason = '')
    {
        $user = Db::name('member')->where('id', $afterSale['user_id'])->find();
        if ($user == null) {
            return;
        }
        $mailService = new MailService();
        $data        = [
            'user_name'    => $user['user_name'],
            'order_number' => $order_number,

            'apply_status' => $apply_status,
        ];
        if ($apply_status == AfterSaleService::STATUS_COMPLETED) {
            $data['refund_amount'] = $afterSale['refund_amount'];
        } else {
            $data['reason'] = $reason;
        }
        $mailService->sendHTMLMail([
            'fromEmail' => 'no-replay@muamau.vn',
            'toEmail'   => $user['email'],
            'toName'    => 'Muamau',
            'subject'   => 'Kết quả yêu cầu sau bán hàng của bạn - Mã đơn hàng:' . $order_number,
            'body'      => self::emailView('user-sale-after', $data),
        ]);
    }

    public static function withdrawApprove($user_id, $amount)
    {
        $user = Db::name('member')->where('id', $user_id)->find();
        if ($user == null) {
            return;
        }
        $mailService = new MailService();
        $data        = [
            'user_name' => $user['user_name'],
            'amount'    => $amount,
        ];
        $mailService->sendHTMLMail([
            'fromEmail' => 'no-replay@muamau.vn',
            'toEmail'   => $user['email'],
            'toName'    => 'Muamau',
            'subject'   => 'Thông báo phê duyệt rút tiền',
            'body'      => self::emailView('withdraw-approved', $data),
        ]);
    }

    public static function withdrawReject($user_id, $amount, $reason)
    {
        $user = Db::name('member')->where('id', $user_id)->find();
        if ($user == null) {
            return;
        }
        $mailService = new MailService();
        $data        = [
            'user_name' => $user['user_name'],
            'amount'    => $amount,
            'reason'    => $reason,
        ];
        $mailService->sendHTMLMail([
            'fromEmail' => 'no-replay@muamau.vn',
            'toEmail'   => $user['email'],
            'toName'    => 'Muamau',
            'subject'   => 'Thông báo thất bại trong việc phê duyệt rút tiền',
            'body'      => self::emailView('withdraw-rejected', $data),
        ]);
    }


    // 店铺经营报告
    public static function shopOperationReport($user, $new_order, $pending_order, $delivery_order, $pending_apply)
    {
        $mailService = new MailService();
        $data        = [
            'user_name'      => $user['user_name'],
            'new_order'      => $new_order,
            'pending_order'  => $pending_order,
            'delivery_order' => $delivery_order,
            'pending_apply'  => $pending_apply,
            'date'           => date('Y-m-d'),
        ];
        $mailService->sendHTMLMail([
            'fromEmail' => 'no-replay@muamau.vn',
            'toEmail'   => $user['email'],
            'toName'    => 'Muamau',
            'subject'   => 'Báo cáo hoạt động cửa hàng hàng ngày',
            'body'      => self::emailView('shop-operation-report', $data),
        ]);
    }

    public static function categoryReview($shop_id, $data)
    {
        $user_id = Db::name('member')->where('shop_id', $shop_id)->value('id');
        $user    = Db::name('member')->where('id', $user_id)->find();
        if ($user == null) {
            return;
        }
        $category_name = Db::name('category_lang')->where('lang_id', 12)->where('id', $data['cate_id'])->value('cate_name');
        $mailService   = new MailService();
        $mailService->sendHTMLMail([
            'fromEmail' => 'no-replay@muamau.vn',
            'toEmail'   => $user['email'],
            'toName'    => 'Muamau',
            'subject'   => 'Thông báo kết quả đơn xin danh mục',
            'body'      => self::emailView('category-review', [
                'user_name'     => $user['user_name'],
                'date'          => date('Y-m-d', $data['apply_time']),
                'category_name' => $category_name,
                'reason'        => $data['refuse'],
                'checked'       => $data['checked'],
            ]),
        ]);
    }

    public static function shopClose($shop_id, $data)
    {
        $user_id = Db::name('member')->where('shop_id', $shop_id)->value('id');
        $user    = Db::name('member')->where('id', $user_id)->find();
        if ($user == null) {
            return;
        }
        $category_name = Db::name('category_lang')->where('lang_id', 12)->where('id', $data['cate_id'])->value('cate_name');
        $mailService   = new MailService();
        $mailService->sendHTMLMail([
            'fromEmail' => 'no-replay@muamau.vn',
            'toEmail'   => $user['email'],
            'toName'    => 'Muamau',
            'subject'   => 'Thông báo kết quả đơn xin danh mục',
            'body'      => self::emailView('shop-close', [
                'user_name' => $user['user_name'],
                'date'      => date('Y-m-d', $data['apply_time']),
                'shop_name' => $category_name,
                'reason'    => $data['reason'],
                'checked'   => $data['checked'],
            ]),
        ]);
    }


    //bbcb充值成功
    public static function rechargeSuccess($user_id, $amount, $add_time)
    {
        $user = Db::name('user')->where('id', $user_id)->find();
        if ($user == null) {
            return;
        }
        if ($user['email'] == null && $user['shop_id'] > 0){
            $user = Db::name('member')->where('shop_id', $user['shop_id'])->find();
            if ($user == null){
                return;
            }
        }
        $mailService = new MailService();
        $mailService->sendHTMLMail([
            'fromEmail' => 'no-replay@muamau.vn',
            'toEmail'   => $user['email'],
            'toName'    => 'Muamau',
            'subject'   => 'Thông Báo Nạp Tiền Thành Công - BBCB',
            'body'      => self::emailView('recharge-success', [
                'amount' => $amount,
                'date'   => date('Y-m-d', $add_time),
            ]),
        ]);
    }


    //bbcb充值失败
    public static function rechargeFail($user_id, $amount, $add_time, $reason)
    {
        $user = Db::name('user')->where('id', $user_id)->find();
        if ($user == null) {
            return;
        }
        if ($user['email'] == null && $user['shop_id'] > 0){
            $user = Db::name('member')->where('shop_id', $user['shop_id'])->find();
            if ($user == null){
                return;
            }
        }
        $mailService = new MailService();
        $mailService->sendHTMLMail([
            'fromEmail' => 'no-replay@muamau.vn',
            'toEmail'   => $user['email'],
            'toName'    => 'Muamau',
            'subject'   => 'Thông Báo Nạp Tiền Thành Công - BBCB',
            'body'      => self::emailView('recharge-fail', [
                'amount' => $amount,
                'date'   => date('Y-m-d', $add_time),
                'reason' => $reason,
            ]),
        ]);
    }
}
