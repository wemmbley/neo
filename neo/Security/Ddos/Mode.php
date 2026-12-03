<?php

declare(strict_types=1);

namespace Neo\Security\Ddos;

/**
 * Режим защиты от DDoS (`DDOS_EMERGENCY` в .env).
 *
 *   none      защита выключена (по умолчанию)
 *   warning   система изучает посетителей; «тяжёлых» отправляет на капчу
 *   critical  аварийный режим: без пропуска (cookie после капчи) не пускаем никого
 */
enum Mode: string
{
    case None = 'none';
    case Warning = 'warning';
    case Critical = 'critical';

    /**
     * Опечатка в аварийном режиме не должна молча выключать защиту: значение, которое мы не узнали,
     * считается `warning`, а не `none`. Выключают защиту только явные none/off/0/false/пусто.
     */
    public static function parse(?string $value): self
    {
        $value = strtolower(trim((string) $value, " \t\r\n\"'"));

        return match ($value) {
            '', 'none', 'off', 'no', 'false', '0' => self::None,
            'critical', 'crit', 'emergency', 'on', 'yes', 'true', '1' => self::Critical,
            default => self::Warning,
        };
    }

    public function active(): bool
    {
        return $this !== self::None;
    }
}
