<?php
declare(strict_types=1);

namespace app\Service;

use app\api\model\Config;
use app\api\model\EmailCode;
use app\api\model\Member;
use app\internal\errormsg\ErrorMSG;
use app\internal\errormsg\StringErrorMSG;
use app\internal\lock\Exceptions\LockException;
use app\internal\lock\Locker;
use app\internal\mailer\Mailer;
use app\internal\model\Config as ConfigAlias;
use think\db\exception\DataNotFoundException;
use think\db\exception\ModelNotFoundException;
use think\Exception;
use think\exception\DbException;
use think\Log;
use function app\internal\mailRenderHTML;

/**
 * 邮件验证服务
 */
final class MailVerifyService
{
    const MAIL_SUBJECT = 'You have a new verification code';

    const LOCK_SECONDS    = 10;
    const LOCK_KEY_FORMAT = 'mail:verify:%s';

    private Mailer $mailer;
    private Locker $locker;

    public function __construct(Mailer $mailer, Locker $locker)
    {
        $this->mailer = $mailer;
        $this->locker = $locker;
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
                \app\internal\mailer(),
                \app\internal\locker()
            );
        }
        return $instance;
    }

    /**
     * 发送验证码
     * @param string $email
     * @param int $type
     * @return void
     * @throws LockException
     */
    public static function sendVerifyCode(string $email, int $type): void
    {
        self::instance()->send($email, $type);
    }


    /**
     * 获取每日发送最大次数
     *
     * @return int
     * @throws DataNotFoundException
     * @throws ModelNotFoundException
     * @throws DbException
     */
    private static function dailyMaxCount(): int
    {
        return (int)Config::getValueByEName(Config::E_NAME_KEY_MAX_CODE_NUM, 10);
    }

    /**
     * 获取发送间隔时间(秒)
     *
     * @return int
     * @throws DataNotFoundException
     * @throws ModelNotFoundException
     * @throws DbException
     */
    private static function intervalSeconds(): int
    {
        return (int)Config::getValueByEName(Config::E_NAME_KEY_MESS_TIME, 60);
    }

    /**
     * 获取验证码有效时间(秒)
     *
     * @return int
     * @throws DataNotFoundException
     * @throws DbException
     * @throws ModelNotFoundException
     */
    private static function validSeconds(): int
    {
        $validMinutes = (int)Config::getValueByEName(ConfigAlias::E_NAME_KEY_MESS_VALID_TIME, 15);
        return $validMinutes * 60;
    }

    /**
     * 验证类型
     *
     * @param string $type
     * @param string $email
     * @return ErrorMSG|null
     */
    public static function checkType(int $type, string $email): ?ErrorMSG
    {
        switch ($type) {
            case EmailCode::TYPE_FORGET_PASSWORD: // 找回密码,修改密码
                if (!Member::fetchExistsByEmail($email)) {
                    return new StringErrorMSG('该邮箱未注册');
                }
                break;
            case EmailCode::TYPE_SET_AND_CHANGE_PAY_PASSWORD:
                if (!Member::fetchExistsByEmail($email)) {
                    return new StringErrorMSG('该邮箱未注册');
                }
                break;

            default:
                return new StringErrorMSG('验证码类型错误');
        }

        return null;
    }

    /**
     * 发送验证码
     * @param string $email
     * @param int $type
     * @return ErrorMSG|null
     * @throws LockException
     */
    public function send(string $email, int $type): ?ErrorMSG
    {
        if (!$this->lock($email)) {
            return new StringErrorMSG('Operation is too frequent, please try again later');
        }

        try {
            if ($errMSG = self::validateSendFrequency($email, $type)) {
                return $errMSG;
            }
        } catch (\Exception $e) {
            Log::notice($e);
            return new StringErrorMSG('发送失败，请稍后再试');
        }

        if ($errMSG = self::checkType($type, $email)) {
            return $errMSG;
        }

        $emailCode = new EmailCode();
        $emailCode->setEmail($email);
        $emailCode->setType($type);
        $emailCode->setIp(request()->ip());
        $emailCode->save();

        try {
            $this->sendMail($email, $emailCode->getVerifyCode());
        } catch (\Exception $e) {
            Log::notice($e);
            return new StringErrorMSG('发送失败，请稍后再试');
        }

        return null;
    }

    /**
     * 验证验证码
     *
     * @param string $email
     * @param int $type
     * @param string $code
     * @return ErrorMSG|null
     */
    public function checkVerifyCode(string $email, int $type, string $code): ?ErrorMSG
    {
        try {
            $emailCode = EmailCode::fetchTypeLastByMail($email, $type);
        } catch (\Exception $e) {
            Log::notice($e);
            return new StringErrorMSG('验证码已过期');
        }

        if (!$emailCode || !$emailCode->checkVerifyCode($code)) {
            return new StringErrorMSG('验证码错误');
        }

        try {
            if (self::validateValidTime($emailCode->getCreateTime())) {
                return new StringErrorMSG('验证码已过期');
            }
        } catch (\Exception $e) {
            Log::notice($e);
            return new StringErrorMSG('验证码已过期');
        }

        return null;
    }

    /**
     * 发送邮件
     * @param string $email
     * @param string $verifyCode
     * @return void
     * @throws \PHPMailer\PHPMailer\Exception
     */
    private function sendMail(string $email, string $verifyCode): void
    {
        $this->mailer->send(
            $email,
            self::MAIL_SUBJECT,
            mailRenderHTML('email-code', ['code' => $verifyCode])
        );
    }

    /**
     * 锁定
     * @param string $email
     * @return void
     * @throws LockException
     */
    private function lock(string $email)
    {
        $this->locker->lock(sprintf(self::LOCK_KEY_FORMAT, $email), self::LOCK_SECONDS);
    }

    /**
     * 发送频率验证
     * @param string $email
     * @param int $type
     * @return ErrorMSG|null
     * @throws Exception
     * @throws DataNotFoundException
     * @throws ModelNotFoundException
     * @throws DbException
     */
    private static function validateSendFrequency(string $email, int $type): ?ErrorMSG
    {

        // step1 验证今日发送最大次数
        $todayCount = EmailCode::fetchTodayCountByEmail($email);
        if ($todayCount >= self::dailyMaxCount()) {
            return new StringErrorMSG('发送失败，今日发送次数已达到最大限制');
        }

        // step2 验证发送间隔时间
        $lastEmailCode = EmailCode::fetchTypeLastByMail($email, $type);
        $interval      = self::intervalSeconds();
        if (isset($lastEmailCode) && (time() - $lastEmailCode['create_time']) <= $interval) {
            return new StringErrorMSG(lang('发送失败，') . $interval . lang('s内只能发送一次'));
        }

        return null;
    }

    /**
     * 验证验证码是否有效
     *
     * @param int $sendTime
     * @return bool
     * @throws DataNotFoundException
     * @throws DbException
     * @throws ModelNotFoundException
     */
    private static function validateValidTime(int $sendTime): bool
    {
        return (time() - $sendTime) > self::validSeconds();
    }
}
