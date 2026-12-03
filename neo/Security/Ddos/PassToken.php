<?php

declare(strict_types=1);

namespace Neo\Security\Ddos;

/**
 * Подписанный пропуск после капчи: две cookie, `neo_ps` (подпись) и `neo_pe` (unix-время окончания).
 * Проверяется без БД и без сессий Neo, а в nginx то же самое делает штатный модуль secure_link:
 *
 *   подпись = base64url( md5( "<expires><ip> <secret>" ) )
 *
 * Пропуск привязан к IP: решённую капчу нельзя раздать ботнету. Платим тем, что у мобильного
 * пользователя при смене адреса капча покажется снова.
 */
final class PassToken
{
    public const string SIGNATURE = 'neo_ps';
    public const string EXPIRES = 'neo_pe';

    public static function sign(string $ip, int $expires, string $secret): string
    {
        return rtrim(strtr(base64_encode(md5($expires . $ip . ' ' . $secret, true)), '+/', '-_'), '=');
    }

    /** @param array<string, string> $cookies */
    public static function valid(array $cookies, string $ip, string $secret, int $now): bool
    {
        $signature = $cookies[self::SIGNATURE] ?? '';
        $expires = $cookies[self::EXPIRES] ?? '';

        if ($signature === '' || $expires === '' || !ctype_digit($expires) || (int) $expires <= $now) {
            return false;
        }

        return hash_equals(self::sign($ip, (int) $expires, $secret), $signature);
    }
}
