<?php

namespace app\Service;

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;


class SmtpMailService
{
    private $host;        // SMTP 主机
    private $username;    // SMTP 用户名
    private $password;    // SMTP 密码
    private $port;        // SMTP 端口
    private $mailer;      // PHPMailer 实例

    /**
     * 构造函数
     * 初始化 SMTP 配置
     *
     * @param string $host SMTP 主机
     * @param string $username SMTP 用户名
     * @param string $password SMTP 密码
     * @param int $port SMTP 端口（默认为 587）
     */
    public function __construct($host, $username, $password, $port = 587)
    {
        $this->host      = $host;
        $this->username  = $username;
        $this->password  = $password;
        $this->port      = $port;

        // 创建 PHPMailer 实例并配置 SMTP
        $this->mailer = new PHPMailer(true);
        $this->configureSMTP();
    }

    /**
     * 配置 SMTP 设置
     */
    private function configureSMTP()
    {
        $this->mailer->isSMTP();                      // 使用 SMTP 方式发送邮件
        $this->mailer->Host       = $this->host;            // 设置 SMTP 主机
        $this->mailer->SMTPAuth   = true;               // 启用 SMTP 身份验证
        $this->mailer->Username   = $this->username;    // SMTP 用户名
        $this->mailer->Password   = $this->password;    // SMTP 密码
        $this->mailer->SMTPSecure = 'ssl'; // 加密方式
        $this->mailer->Port       = $this->port;            // 设置端口


    }

    /**
     * 发送邮件
     *
     * @param string $toEmail 收件人邮箱
     * @param string $toName 收件人名称
     * @param string $subject 邮件主题
     * @param string $body 邮件正文内容
     * @param bool $isHTML 邮件内容是否为 HTML 格式（默认是）
     * @param array $attachments 附件文件路径数组
     *
     * @return bool 发送成功返回 true，否则返回 false
     * @throws Exception 如果发送失败则抛出异常
     */
    public function sendMail($fromEmail, $fromName, $toEmail, $toName, $subject, $body, $isHTML = true, $attachments = [])
    {
        try {
            // 设置发件人信息
            $this->mailer->setFrom($fromEmail, $fromName);

            // 设置收件人
            $this->mailer->addAddress($toEmail, $toName);
            $this->mailer->CharSet = 'UTF-8';
            $this->mailer->Subject = $subject;    // 邮件主题
            $this->mailer->Body    = $body;          // 邮件内容
            $this->mailer->isHTML($isHTML);       // 是否为 HTML 格式

            // 添加附件
            foreach ($attachments as $attachment) {
                $this->mailer->addAttachment($attachment);
            }

            // 发送邮件并返回结果
            return $this->mailer->send();
        } catch (Exception $e) {

            return false;
            // 发生错误时抛出异常，包含错误信息
//            throw new Exception("邮件发送失败: {$this->mailer->ErrorInfo}");
        }
    }
}
