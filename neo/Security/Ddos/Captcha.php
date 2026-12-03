<?php

declare(strict_types=1);

namespace Neo\Security\Ddos;

/**
 * Капча без состояния и без фреймворка: N букв, вводятся руками.
 *
 * Токен `<nonce>.<expires>` ничего не хранит: ответ выводится из HMAC(secret, nonce|expires|ip),
 * поэтому токен привязан к IP и не подделывается, а картинку можно перерисовать из токена.
 * ИИ по скриншоту такую капчу решит, но каждый запрос будет стоить ему токенов и времени.
 */
final class Captcha
{
    /** Без похожих друг на друга I, L, O. */
    private const string ALPHABET = 'ABCDEFGHJKMNPQRSTUVWXYZ';

    public static function issue(string $ip, int $now, string $secret, int $ttl): string
    {
        return bin2hex(random_bytes(8)) . '.' . ($now + $ttl);
    }

    public static function wellFormed(string $token, int $now, int $ttl): bool
    {
        if (preg_match('/^[a-f0-9]{16}\.(\d{9,11})$/', $token, $m) !== 1) {
            return false;
        }

        # Срок из токена нельзя продлить: он обязан укладываться в окно жизни.
        return (int) $m[1] > $now && (int) $m[1] <= $now + $ttl + 5;
    }

    public static function answer(string $token, string $ip, string $secret, int $length): string
    {
        $bytes = hash_hmac('sha256', 'ans|' . $token . '|' . $ip, $secret, true);
        $letters = '';

        for ($i = 0; $i < $length; $i++) {
            $letters .= self::ALPHABET[ord($bytes[$i]) % strlen(self::ALPHABET)];
        }

        return $letters;
    }

    public static function verify(string $token, string $input, string $ip, string $secret, int $now, int $ttl, int $length): bool
    {
        if (!self::wellFormed($token, $now, $ttl)) {
            return false;
        }

        $input = strtoupper((string) preg_replace('/\s+/', '', $input));

        return strlen($input) === $length && hash_equals(self::answer($token, $ip, $secret, $length), $input);
    }

    /** Картинка SVG: искажение (feTurbulence), наклоны, шумовые линии. Детерминирована для токена. */
    public static function svg(string $token, string $ip, string $secret, int $length): string
    {
        $answer = self::answer($token, $ip, $secret, $length);
        $seed = hash('sha256', 'svg|' . $token, true);
        $n = 0;
        $rand = static function (int $min, int $max) use (&$n, $seed): int {
            $byte = ord($seed[$n++ % 32]) ^ (($n * 37) & 0xFF);

            return $min + $byte % ($max - $min + 1);
        };

        $width = 44 * $length + 20;
        $height = 72;
        $out = '<svg xmlns="http://www.w3.org/2000/svg" width="' . $width . '" height="' . $height . '" viewBox="0 0 ' . $width . ' ' . $height . '">'
            . '<filter id="w" x="-10%" y="-10%" width="120%" height="120%"><feTurbulence type="fractalNoise" baseFrequency="0.02 0.06" numOctaves="2" seed="' . $rand(1, 90) . '"/>'
            . '<feDisplacementMap in="SourceGraphic" scale="7"/></filter>'
            . '<rect width="100%" height="100%" fill="#f3efe6"/>';

        for ($i = 0; $i < 5; $i++) {
            $out .= '<path d="M' . $rand(0, $width) . ' ' . $rand(0, $height) . ' C' . $rand(0, $width) . ' ' . $rand(0, $height) . ' ' . $rand(0, $width) . ' ' . $rand(0, $height) . ' ' . $rand(0, $width) . ' ' . $rand(0, $height)
                . '" fill="none" stroke="#' . sprintf('%02x%02x%02x', $rand(90, 170), $rand(90, 170), $rand(90, 170)) . '" stroke-width="' . $rand(1, 2) . '"/>';
        }

        $out .= '<g filter="url(#w)">';

        for ($i = 0; $i < $length; $i++) {
            $x = 16 + $i * 44 + $rand(0, 8);
            $y = 46 + $rand(0, 10);
            $out .= '<text x="' . $x . '" y="' . $y . '" font-family="DejaVu Sans Mono,Menlo,Consolas,monospace" font-weight="700" font-size="' . $rand(34, 42)
                . '" fill="#' . sprintf('%02x%02x%02x', $rand(20, 90), $rand(20, 90), $rand(30, 110)) . '" transform="rotate(' . ($rand(0, 40) - 20) . ' ' . ($x + 12) . ' ' . ($y - 12) . ')">' . $answer[$i] . '</text>';
        }

        $out .= '</g>';

        for ($i = 0; $i < 4; $i++) {
            $out .= '<line x1="' . $rand(0, $width) . '" y1="' . $rand(0, $height) . '" x2="' . $rand(0, $width) . '" y2="' . $rand(0, $height) . '" stroke="#' . sprintf('%02x%02x%02x', $rand(40, 110), $rand(40, 110), $rand(40, 110)) . '" stroke-width="1.3" opacity="0.7"/>';
        }

        for ($i = 0; $i < 40; $i++) {
            $out .= '<circle cx="' . $rand(0, $width) . '" cy="' . $rand(0, $height) . '" r="' . ($rand(0, 10) / 10 + 0.6) . '" fill="#555" opacity="0.5"/>';
        }

        return $out . '</svg>';
    }

    /** HTML страницы капчи: без фреймворка, без внешних ресурсов, весь CSS внутри. */
    public static function page(string $imageUrl, string $token, string $return, string $action, bool $error, string $lang, int $length, string $refreshUrl): string
    {
        $t = [
            'ru' => ['Проверка', 'Сайт под повышенной нагрузкой. Введите буквы с картинки, чтобы продолжить.', 'Продолжить', 'Неверно, попробуйте ещё раз.', 'Другая картинка'],
            'uk' => ['Перевірка', 'Сайт під підвищеним навантаженням. Введіть літери з картинки, щоб продовжити.', 'Продовжити', 'Невірно, спробуйте ще раз.', 'Інша картинка'],
            'en' => ['Verification', 'The site is under heavy load. Type the letters from the image to continue.', 'Continue', 'Wrong code, please try again.', 'Another image'],
        ][$lang] ?? null;
        $t ??= ['Verification', 'The site is under heavy load. Type the letters from the image to continue.', 'Continue', 'Wrong code, please try again.', 'Another image'];
        $e = static fn (string $v): string => htmlspecialchars($v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

        return '<!doctype html><html lang="' . $e($lang) . '"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">'
            . '<meta name="robots" content="noindex"><title>' . $e($t[0]) . '</title><style>'
            . 'body{margin:0;min-height:100vh;display:grid;place-items:center;background:#14131a;color:#e8e6ef;font:16px/1.5 system-ui,sans-serif}'
            . 'main{width:min(92vw,360px);padding:28px;border-radius:16px;background:#1e1c27;box-shadow:0 8px 40px #0008;text-align:center}'
            . 'h1{margin:0 0 8px;font-size:20px}p{margin:0 0 16px;color:#a9a5ba;font-size:14px}img{max-width:100%;border-radius:8px;background:#f3efe6}'
            . 'input{box-sizing:border-box;width:100%;margin:14px 0 10px;padding:12px;border:1px solid #3a3750;border-radius:10px;background:#14131a;color:inherit;font:600 22px monospace;letter-spacing:.35em;text-align:center;text-transform:uppercase}'
            . 'button{width:100%;padding:12px;border:0;border-radius:10px;background:#7c5cff;color:#fff;font:600 16px system-ui;cursor:pointer}'
            . 'a{display:inline-block;margin-top:12px;color:#a9a5ba;font-size:13px}.err{color:#ff8a8a}'
            . '</style></head><body><main><h1>' . $e($t[0]) . '</h1><p>' . $e($t[1]) . '</p>'
            . ($error ? '<p class="err">' . $e($t[3]) . '</p>' : '')
            . '<form method="post" action="' . $e($action) . '"><img src="' . $e($imageUrl) . '" alt="">'
            . '<input type="hidden" name="c" value="' . $e($token) . '"><input type="hidden" name="r" value="' . $e($return) . '">'
            . '<input name="a" maxlength="' . $length . '" minlength="' . $length . '" required autofocus autocomplete="off" autocapitalize="characters" spellcheck="false" inputmode="text">'
            . '<button type="submit">' . $e($t[2]) . '</button></form><a href="' . $e($refreshUrl) . '">' . $e($t[4]) . '</a></main></body></html>';
    }
}
