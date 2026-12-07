<?php

declare(strict_types=1);

namespace Modules\CMS\Support;

/**
 * Флаги языков: маленькие inline SVG (24x16), без внешних файлов и шрифтов, поэтому одинаково выглядят во всех ОС
 * (эмодзи-флаги на Windows показываются буквами). Неизвестный код даёт нейтральную плашку с кодом языка.
 */
final class Flags
{
    /** @return array<string, string> код флага => содержимое svg (без обёртки) */
    private static function shapes(): array
    {
        return [
            'ru' => '<rect width="24" height="16" fill="#fff"/><rect y="5.33" width="24" height="5.34" fill="#0039a6"/><rect y="10.67" width="24" height="5.33" fill="#d52b1e"/>',
            'ua' => '<rect width="24" height="8" fill="#0057b7"/><rect y="8" width="24" height="8" fill="#ffd700"/>',
            'gb' => '<rect width="24" height="16" fill="#012169"/><path d="M0 0l24 16M24 0L0 16" stroke="#fff" stroke-width="3"/><path d="M0 0l24 16M24 0L0 16" stroke="#c8102e" stroke-width="1.2"/><path d="M12 0v16M0 8h24" stroke="#fff" stroke-width="5"/><path d="M12 0v16M0 8h24" stroke="#c8102e" stroke-width="3"/>',
            'de' => '<rect width="24" height="5.34" fill="#000"/><rect y="5.33" width="24" height="5.34" fill="#dd0000"/><rect y="10.67" width="24" height="5.33" fill="#ffce00"/>',
            'fr' => '<rect width="8" height="16" fill="#0055a4"/><rect x="8" width="8" height="16" fill="#fff"/><rect x="16" width="8" height="16" fill="#ef4135"/>',
            'it' => '<rect width="8" height="16" fill="#009246"/><rect x="8" width="8" height="16" fill="#fff"/><rect x="16" width="8" height="16" fill="#ce2b37"/>',
            'es' => '<rect width="24" height="16" fill="#aa151b"/><rect y="4" width="24" height="8" fill="#f1bf00"/>',
            'pl' => '<rect width="24" height="8" fill="#fff"/><rect y="8" width="24" height="8" fill="#dc143c"/>',
            'pt' => '<rect width="24" height="16" fill="#ff0000"/><rect width="9.6" height="16" fill="#006600"/><circle cx="9.6" cy="8" r="3" fill="#ffcc00"/>',
            'tr' => '<rect width="24" height="16" fill="#e30a17"/><circle cx="9" cy="8" r="4" fill="#fff"/><circle cx="10.2" cy="8" r="3.2" fill="#e30a17"/><circle cx="13.2" cy="8" r="1.2" fill="#fff"/>',
            'kz' => '<rect width="24" height="16" fill="#00afca"/><circle cx="12" cy="7" r="3" fill="#fec50c"/><rect x="5" y="12" width="14" height="1" fill="#fec50c"/>',
            'ro' => '<rect width="8" height="16" fill="#002b7f"/><rect x="8" width="8" height="16" fill="#fcd116"/><rect x="16" width="8" height="16" fill="#ce1126"/>',
            'nl' => '<rect width="24" height="5.34" fill="#ae1c28"/><rect y="5.33" width="24" height="5.34" fill="#fff"/><rect y="10.67" width="24" height="5.33" fill="#21468b"/>',
            'cz' => '<rect width="24" height="8" fill="#fff"/><rect y="8" width="24" height="8" fill="#d7141a"/><path d="M0 0l12 8L0 16z" fill="#11457e"/>',
            'bg' => '<rect width="24" height="5.34" fill="#fff"/><rect y="5.33" width="24" height="5.34" fill="#00966e"/><rect y="10.67" width="24" height="5.33" fill="#d62612"/>',
        ];
    }

    /** Есть ли у кода флага своё изображение (иначе рисуется нейтральная плашка с кодом). */
    public static function has(string $flag): bool
    {
        return isset(self::shapes()[$flag]);
    }

    /**
     * Готовый <svg> флага. $flag: код флага (ua, gb, ru ...), $label: подпись для скринридеров и подсказка.
     */
    public static function svg(string $flag, string $class = 'h-3.5 w-5 rounded-sm', string $label = ''): string
    {
        $shape = self::shapes()[$flag] ?? null;
        $title = htmlspecialchars($label !== '' ? $label : strtoupper($flag), ENT_QUOTES, 'UTF-8');
        $class = htmlspecialchars($class, ENT_QUOTES, 'UTF-8');

        if ($shape === null) {
            $shape = '<rect width="24" height="16" fill="#cbd5e1"/><text x="12" y="11.2" font-size="8" font-family="sans-serif" font-weight="700" text-anchor="middle" fill="#475569">' . htmlspecialchars(strtoupper(substr($flag, 0, 2)), ENT_QUOTES, 'UTF-8') . '</text>';
        }

        return '<svg viewBox="0 0 24 16" class="' . $class . ' shrink-0 ring-1 ring-black/10" role="img" aria-label="' . $title . '"><title>' . $title . '</title>' . $shape . '</svg>';
    }
}
