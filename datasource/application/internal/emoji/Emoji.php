<?php
declare(strict_types=1);

namespace app\internal\emoji;

class Emoji
{
    /**
     * 正则表达式用于匹配 emoji
     */
    private const EMOJI_REGEX = '/[\x{1F600}-\x{1F64F}\x{1F300}-\x{1F5FF}\x{1F680}-\x{1F6FF}\x{2600}-\x{26FF}\x{2700}-\x{27BF}\x{1F900}-\x{1F9FF}\x{1F1E6}-\x{1F1FF}\x{1F200}-\x{1F2FF}\x{1F700}-\x{1F77F}\x{1F780}-\x{1F7FF}\x{1F800}-\x{1F8FF}\x{1FA00}-\x{1FA6F}\x{1FA70}-\x{1FAFF}]/u';

    /**
     * 清理字符串中的 emoji
     *
     * @param string $text
     * @return string
     */
    public static function cleanEmoji(string $text): string
    {
        if(empty($text)) {
            return $text;
        }

        // 使用正则表达式匹配并移除 emoji
        return preg_replace(self::EMOJI_REGEX, '', $text);
    }
}