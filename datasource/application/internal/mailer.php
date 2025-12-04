<?php
declare(strict_types=1);

namespace app\internal;

use app\api\model\Config;
use think\db\exception\DataNotFoundException;
use think\db\exception\ModelNotFoundException;
use think\exception\DbException;

define('TEMPLATE_PATH', APP_PATH . 'email' . DS . 'template' . DS);

/**
 * @throws DataNotFoundException
 * @throws DbException
 * @throws ModelNotFoundException
 */
function mailer(): mailer\Mailer
{
    static $mailer = null;
    if ($mailer === null) {
        $mailer = new \app\internal\mailer\Mailer(
            (string)Config::getValueByEName(Config::E_NAME_KEY_EMAIL_HOST),
            (string)Config::getValueByEName(Config::E_NAME_KEY_EMAIL_PORT),
            (string)Config::getValueByEName(Config::E_NAME_KEY_EMAIL_NAME),
            (string)Config::getValueByEName(Config::E_NAME_KEY_EMAIL_SMTP),
            (string)Config::getValueByEName(Config::E_NAME_KEY_EMAIL_NAME),
            (string)Config::getValueByEName(Config::E_NAME_KEY_WEB_TITLE),
            (string)Config::getValueByEName(Config::E_NAME_KEY_WEB_EMAIL)
        );
    }

    return $mailer;
}

/**
 * 邮件模板渲染
 * @param string $template
 * @param array $variables
 * @return string
 */
function mailRenderHTML(string $template, array $variables): string
{
    $view     = \think\View::instance();
    $template = TEMPLATE_PATH . $template . '.html';
    return $view->fetch($template, $variables);
}