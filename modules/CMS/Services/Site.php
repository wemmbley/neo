<?php

declare(strict_types=1);

namespace Modules\CMS\Services;

/**
 * Общие данные для любого шаблона сайта: название, язык, переключатель языков, адреса. Собирается для записи, страницы,
 * архивов, главной и 404, чтобы хедер и футер темы одинаково работали везде.
 */
final class Site
{
    /**
     * @param ?string      $path       адрес без языкового префикса ('/post/a', '/' для главной); null: переключателя нет
     * @param list<string> $translated языки, на которых есть эта страница (пусто: все включённые)
     * @return array<string, mixed>
     */
    public static function data(string $locale, ?string $path, array $translated = []): array
    {
        $langs = [];

        if ($path !== null) {
            foreach (Locales::all() as $code) {
                # Язык, на который страница не переведена, ведёт на главную этого языка: выбор языка есть всегда.
                $has = $translated === [] || in_array($code, $translated, true);

                $langs[] = [
                    'code' => $code,
                    'name' => Locales::name($code),
                    'flag' => Locales::flag($code),
                    'translated' => $has,
                    'url' => Locales::url($has ? $path : '/', $code),
                    'active' => $code === $locale,
                ];
            }
        }

        return [
            'siteName' => (string) (Settings::get('site.site_name') ?: config('app.name', 'Neo')),
            'tagline' => (string) Settings::get('site.tagline', ''),
            'footerText' => (string) Settings::get('site.footer_text', ''),
            'locale' => $locale,
            'lang' => Locales::info($locale)['lang'],
            'langs' => count($langs) > 1 ? $langs : [],
            'homeUrl' => Locales::url('/', $locale),
        ];
    }
}
