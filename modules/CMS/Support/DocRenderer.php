<?php

declare(strict_types=1);

namespace Modules\CMS\Support;

/**
 * JSON-документ редактора Compilers → HTML на сервере. Поисковик получает готовый текст, а не пустой div, который
 * заполнит w-doc в браузере. Правила повторяют wex-doc.js: те же узлы, те же формы текста, тот же фильтр ссылок.
 *
 * Узлы: root, paragraph, heading (h1..h6), text (+ format), linebreak, link. Неизвестные узлы пропускаются.
 */
final class DocRenderer
{
    private const FORMATS = [
        'bold' => 'strong', 'italic' => 'em', 'underline' => 'u', 'strikethrough' => 's',
        'code' => 'code', 'subscript' => 'sub', 'superscript' => 'sup',
    ];

    private const ALIGNS = ['left', 'center', 'right', 'justify'];

    /** @param array<string, mixed>|string|null $doc документ или его JSON */
    public static function render(array|string|null $doc): string
    {
        $doc = self::normalize($doc);

        return $doc === null ? '' : self::node($doc['root']);
    }

    /** Текст документа без разметки: для описания, поиска и подсчёта слов. */
    public static function plainText(array|string|null $doc): string
    {
        $doc = self::normalize($doc);

        if ($doc === null) {
            return '';
        }

        $text = trim((string) preg_replace('/\s+/u', ' ', self::text($doc['root'])));

        return $text;
    }

    public static function wordCount(array|string|null $doc): int
    {
        $text = self::plainText($doc);

        return $text === '' ? 0 : count(preg_split('/\s+/u', $text) ?: []);
    }

    /** @return array{root: array<string, mixed>}|null */
    private static function normalize(array|string|null $doc): ?array
    {
        if (is_string($doc)) {
            $doc = json_decode($doc, true);
        }

        return is_array($doc) && isset($doc['root']) && is_array($doc['root']) && is_array($doc['root']['children'] ?? null)
            ? $doc
            : null;
    }

    /** @param array<string, mixed> $node */
    private static function node(array $node): string
    {
        $type = (string) ($node['type'] ?? '');

        return match ($type) {
            'root' => self::children($node),
            'paragraph' => '<p' . self::attrs($node) . '>' . (self::children($node) ?: '<br>') . '</p>',
            'heading' => self::heading($node),
            'text' => self::textNode($node),
            'linebreak' => '<br>',
            'link' => self::link($node),
            default => '',
        };
    }

    /** @param array<string, mixed> $node */
    private static function children(array $node): string
    {
        $html = '';

        foreach ((array) ($node['children'] ?? []) as $child) {
            is_array($child) && $html .= self::node($child);
        }

        return $html;
    }

    /** @param array<string, mixed> $node */
    private static function heading(array $node): string
    {
        $tag = preg_match('/^h[1-6]$/', (string) ($node['tag'] ?? '')) === 1 ? (string) $node['tag'] : 'h2';

        return "<{$tag}" . self::attrs($node) . '>' . (self::children($node) ?: '<br>') . "</{$tag}>";
    }

    /** @param array<string, mixed> $node */
    private static function textNode(array $node): string
    {
        $html = self::esc((string) ($node['text'] ?? ''));
        $format = (array) ($node['format'] ?? []);

        foreach (self::FORMATS as $name => $tag) {
            in_array($name, $format, true) && $html = "<{$tag}>{$html}</{$tag}>";
        }

        return $html;
    }

    /** @param array<string, mixed> $node */
    private static function link(array $node): string
    {
        $inner = self::children($node);
        $url = self::safeUrl((string) ($node['url'] ?? ''));

        return $url === null ? $inner : '<a href="' . self::esc($url) . '" rel="noopener noreferrer"' . self::classAttr($node) . '>' . $inner . '</a>';
    }

    /** @param array<string, mixed> $node */
    private static function text(array $node): string
    {
        if (($node['type'] ?? '') === 'text') {
            return (string) ($node['text'] ?? '');
        }

        if (($node['type'] ?? '') === 'linebreak') {
            return ' ';
        }

        $text = '';

        foreach ((array) ($node['children'] ?? []) as $child) {
            is_array($child) && $text .= self::text($child) . (in_array($child['type'] ?? '', ['paragraph', 'heading'], true) ? ' ' : '');
        }

        return $text;
    }

    /** @param array<string, mixed> $node */
    private static function attrs(array $node): string
    {
        $align = (string) ($node['align'] ?? '');

        return self::classAttr($node) . (in_array($align, self::ALIGNS, true) ? ' style="text-align:' . $align . '"' : '');
    }

    /** @param array<string, mixed> $node */
    private static function classAttr(array $node): string
    {
        $classes = array_filter((array) ($node['meta']['classes'] ?? []), static fn ($c): bool => is_string($c) && preg_match('/^[\w\-:\/\[\].%#!(),]+$/', $c) === 1);

        return $classes === [] ? '' : ' class="' . self::esc(implode(' ', $classes)) . '"';
    }

    /** Пропускает только http(s), mailto, tel и относительные адреса: javascript: и прочее отбрасывается. */
    public static function safeUrl(string $url): ?string
    {
        $url = trim($url);
        $probe = (string) preg_replace('/[\x00-\x20\x7f-\x9f]/u', '', $url);

        if ($probe === '') {
            return null;
        }

        if (preg_match('/^[a-z][a-z0-9+.\-]*:/i', $probe) === 1) {
            return preg_match('/^(https?|mailto|tel):/i', $probe) === 1 ? $probe : null;
        }

        return (string) preg_replace('/[\x00-\x1f\x7f-\x9f]/u', '', $url);
    }

    private static function esc(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}
