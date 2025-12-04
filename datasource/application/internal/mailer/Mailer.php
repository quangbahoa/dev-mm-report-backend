<?php
declare(strict_types=1);

namespace app\internal\mailer;

use PHPMailer\PHPMailer\Exception;
use PHPMailer\PHPMailer\PHPMailer;

final class Mailer
{
    const CHAR_SET    = 'utf8';
    const SMTP_SECURE = 'ssl';
    const TIMEOUT     = 10; // 设置超时时间为30秒

    private string $host;
    private string $port;
    private string $username;
    private string $password;
    private string $from;
    private string $fromName;
    private string $replyTo;

    public function __construct(string $host, string $port, string $username, string $password, string $from, string $fromName = '', $replyTo = '')
    {
        $this->host     = $host;
        $this->port     = $port;
        $this->username = $username;
        $this->password = $password;
        $this->from     = $from;
        $this->fromName = $fromName;
        $this->replyTo  = $replyTo;
    }

    /**
     * @throws Exception
     */
    public function send(string $toEmail, string $subject, string $content, $isHTML = true): bool
    {
        $mail = $this->mailer();
        $mail->addAddress($toEmail);
        $mail->Subject = $subject;
        $mail->isHTML($isHTML);
        $mail->Body = $content;
        return $mail->send();
    }

    /**
     * @return PHPMailer
     * @throws Exception
     */
    private function mailer(): PHPMailer
    {
        $mailer = new PHPMailer();
        $mailer->isSMTP();
        $mailer->CharSet    = self::CHAR_SET;
        $mailer->Host       = $this->host;
        $mailer->Port       = $this->port;
        $mailer->SMTPAuth   = true;
        $mailer->SMTPSecure = self::SMTP_SECURE;
        $mailer->Timeout    = self::TIMEOUT; // 设置超时时间
        $mailer->Username   = $this->username;
        $mailer->Password   = $this->password;
        $mailer->From       = $this->from;
        $mailer->FromName   = $this->fromName;
        $mailer->addReplyTo($this->replyTo);

        return $mailer;
    }
}