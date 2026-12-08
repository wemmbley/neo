<?php

declare(strict_types=1);

namespace Neo\Network\Docs;

use Neo\Information\Markdown\Engine\Slugger;
use Neo\Information\Markdown\MarkdownManager;

/**
 * Дерево документации по папке с markdown и разбор отдельных страниц.
 *
 * Дерево (заголовки, иконки, адреса) собирается один раз на набор файлов: подпись набора считается по
 * путям, mtime и размерам, поэтому изменение любого файла пересобирает его само. Результат лежит в памяти
 * процесса и в tree.json (чтобы PHP-FPM не разбирал все файлы на каждый запрос).
 */
final class DocsRepository
{
    /** @var array{signature: string, nodes: list<DocsNode>, byPath: array<string, DocsNode>, byFile: array<string, DocsNode>, pages: list<DocsNode>}|null */
    private ?array $state = null;

    private float $checkedAt = 0.0;

    /**
     * @param array<string, mixed> $config config/docs.php
     */
    public function __construct(
        private readonly MarkdownManager $markdown,
        private readonly array $config,
        private readonly string $base,
    ) {}

    public function base(): string
    {
        return $this->base;
    }

    public function config(string $key, mixed $default = null): mixed
    {
        $value = $this->config;

        foreach (explode('.', $key) as $part) {
            if (!is_array($value) || !array_key_exists($part, $value)) {
                return $default;
            }

            $value = $value[$part];
        }

        return $value;
    }

    public function root(): string
    {
        $real = realpath((string) ($this->config['path'] ?? ''));

        return $real === false ? '' : rtrim(str_replace('\\', '/', $real), '/');
    }

    /**
     * @return list<DocsNode> верхний уровень меню
     */
    public function tree(): array
    {
        return $this->state()['nodes'];
    }

    /**
     * @return list<DocsNode> все страницы в порядке меню
     */
    public function pages(): array
    {
        return $this->state()['pages'];
    }

    public function signature(): string
    {
        return $this->state()['signature'];
    }

    public function find(string $path): ?DocsNode
    {
        return $this->state()['byPath'][strtolower(trim($path, '/'))] ?? null;
    }

    /**
     * Первая страница папки (или всей документации).
     */
    public function first(?DocsNode $folder = null): ?DocsNode
    {
        foreach ($folder?->children ?? $this->tree() as $node) {
            if (!$node->isFolder()) {
                return $node;
            }

            $inner = $this->first($node);

            if ($inner !== null) {
                return $inner;
            }
        }

        return null;
    }

    /**
     * @return array{0: ?DocsNode, 1: ?DocsNode} предыдущая и следующая страницы
     */
    public function neighbours(DocsNode $node): array
    {
        $pages = $this->pages();

        foreach ($pages as $i => $page) {
            if ($page->path === $node->path) {
                return [$pages[$i - 1] ?? null, $pages[$i + 1] ?? null];
            }
        }

        return [null, null];
    }

    /**
     * Цепочка узлов от верхнего уровня до узла (для хлебных крошек и раскрытия папок).
     *
     * @return list<DocsNode>
     */
    public function trail(DocsNode $node): array
    {
        $trail = [];
        $parts = explode('/', $node->path);
        $path = '';

        foreach ($parts as $part) {
            $path .= ($path === '' ? '' : '/') . $part;
            $found = $this->find($path);

            if ($found !== null) {
                $trail[] = $found;
            }
        }

        return $trail;
    }

    public function url(DocsNode $node): string
    {
        return $this->base . '/' . $node->path;
    }

    public function assetUrl(string $relative): string
    {
        return $this->base . '/_asset/' . implode('/', array_map('rawurlencode', explode('/', $relative)));
    }

    /**
     * Абсолютный путь файла внутри папки документации или null (в том числе при попытке выйти за её пределы).
     */
    public function resolveFile(string $relative): ?string
    {
        $root = $this->root();

        if ($root === '' || str_contains($relative, "\0")) {
            return null;
        }

        $real = realpath($root . '/' . ltrim($relative, '/'));

        if ($real === false || !is_file($real)) {
            return null;
        }

        $real = str_replace('\\', '/', $real);

        return str_starts_with($real, $root . '/') ? $real : null;
    }

    public function page(DocsNode $node): DocsPage
    {
        $document = $this->markdown->document($this->absolute($node));
        $elements = $document['elements'];

        $toc = [];

        foreach ($elements as $element) {
            $data = $element['data'] ?? [];
            $level = (int) ($data['level'] ?? 0);

            if (in_array($level, [2, 3], true) && isset($data['id'], $data['text'])) {
                $toc[] = ['level' => $level, 'id' => (string) $data['id'], 'text' => (string) $data['text']];
            }
        }

        $html = $this->decorate(implode("\n", array_column($elements, 'html')), $node);

        return new DocsPage(
            $node,
            $node->title,
            $node->icon,
            $html,
            $toc,
            $document['meta'],
            $this->headingLevel($elements[0] ?? null) === 1,
        );
    }

    /**
     * Текст страницы для поискового индекса.
     *
     * @return array{title: string, headings: string, body: string}
     */
    public function searchText(DocsNode $node): array
    {
        $elements = $this->markdown->document($this->absolute($node))['elements'];
        $headings = [];
        $parts = [];

        foreach ($elements as $element) {
            if ($this->headingLevel($element) > 0) {
                $headings[] = (string) ($element['data']['text'] ?? '');
            }

            $html = (string) preg_replace('~</(p|li|h[1-6]|tr|pre|div|blockquote)>|<br\s*/?>~i', " $0", (string) $element['html']);
            $parts[] = trim((string) preg_replace('~\s+~u', ' ', html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8')));
        }

        return [
            'title' => $node->title,
            'headings' => implode("\n", array_filter($headings)),
            'body' => implode("\n", array_filter($parts)),
        ];
    }

    private function absolute(DocsNode $node): string
    {
        return $this->root() . '/' . $node->file;
    }

    /**
     * @param array<string, mixed>|null $element
     */
    private function headingLevel(?array $element): int
    {
        if ($element === null || !str_contains((string) $element['type'], 'header')) {
            return 0;
        }

        return (int) ($element['data']['level'] ?? 0);
    }

    /**
     * Постобработка HTML страницы: ссылки на другие .md и файлы рядом, якоря у заголовков.
     */
    private function decorate(string $html, DocsNode $node): string
    {
        $dir = dirname($node->file);
        $dir = $dir === '.' ? '' : $dir;

        $html = (string) preg_replace_callback(
            '~\b(href|src|poster)="([^"]*)"~i',
            fn (array $m): string => $m[1] . '="' . $this->rewrite($m[2], $dir) . '"',
            $html,
        );

        $html = (string) preg_replace(
            '~<h([2-4]) id="([^"]+)">~',
            '<h$1 id="$2"><a class="anchor" href="#$2" aria-label="Ссылка на раздел">#</a>',
            $html,
        );

        return $html;
    }

    private function rewrite(string $url, string $dir): string
    {
        $raw = html_entity_decode($url, ENT_QUOTES | ENT_HTML5, 'UTF-8');

        if ($raw === '' || $raw[0] === '#' || $raw[0] === '/' || preg_match('~^[a-z][a-z0-9+.-]*:~i', $raw) === 1) {
            return $url;
        }

        $suffix = '';

        if (preg_match('~^([^?#]*)([?#].*)?$~', $raw, $m) === 1) {
            $raw = $m[1];
            $suffix = $m[2] ?? '';
        }

        $segments = [];

        foreach (explode('/', ($dir === '' ? '' : $dir . '/') . rawurldecode($raw)) as $part) {
            if ($part === '..') {
                array_pop($segments);
            } elseif ($part !== '.' && $part !== '') {
                $segments[] = $part;
            }
        }

        $relative = implode('/', $segments);
        $node = $this->state()['byFile'][strtolower($relative)] ?? null;

        if ($node !== null) {
            return htmlspecialchars($this->url($node) . $suffix, ENT_QUOTES, 'UTF-8');
        }

        if ($this->resolveFile($relative) !== null) {
            return htmlspecialchars($this->assetUrl($relative) . $suffix, ENT_QUOTES, 'UTF-8');
        }

        return $url;
    }

    /**
     * @return array{signature: string, nodes: list<DocsNode>, byPath: array<string, DocsNode>, byFile: array<string, DocsNode>, pages: list<DocsNode>}
     */
    private function state(): array
    {
        $now = microtime(true);
        $ttl = (float) $this->config('cache.revalidate', 2);

        if ($this->state !== null && $ttl > 0 && ($now - $this->checkedAt) < $ttl) {
            return $this->state;
        }

        $files = $this->scan();
        $signature = sha1(json_encode([$this->root(), $files], JSON_UNESCAPED_UNICODE) ?: '');
        $this->checkedAt = $now;

        if ($this->state !== null && $this->state['signature'] === $signature) {
            return $this->state;
        }

        $nodes = $this->readCache($signature);

        if ($nodes === null) {
            $nodes = $this->build($files);
            $this->writeCache($signature, $nodes);
        }

        return $this->state = $this->index($signature, $nodes);
    }

    /**
     * @return array<string, array{int, int}> относительный путь => [mtime, размер]
     */
    private function scan(): array
    {
        $root = $this->root();

        if ($root === '') {
            return [];
        }

        $extensions = array_map('strtolower', (array) $this->config('extensions', ['md']));
        $files = [];

        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveCallbackFilterIterator(
                new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS),
                static fn (\SplFileInfo $f): bool => $f->getFilename()[0] !== '.',
            ),
        );

        foreach ($iterator as $file) {
            if (!$file->isFile() || !in_array(strtolower($file->getExtension()), $extensions, true)) {
                continue;
            }

            $relative = ltrim(substr(str_replace('\\', '/', $file->getPathname()), strlen($root)), '/');
            $files[$relative] = [$file->getMTime(), $file->getSize()];
        }

        ksort($files, SORT_NATURAL | SORT_FLAG_CASE);

        return $files;
    }

    /**
     * @param array<string, array{int, int}> $files
     *
     * @return list<DocsNode>
     */
    private function build(array $files): array
    {
        $trie = [];

        foreach (array_keys($files) as $relative) {
            $parts = explode('/', $relative);
            $leaf = array_pop($parts);
            $level = &$trie;

            foreach ($parts as $dir) {
                $level[$dir] ??= [];
                $level = &$level[$dir];
            }

            $level[$leaf] = $relative;
            unset($level);
        }

        return $this->nodes($trie, '', 0);
    }

    /**
     * @param array<string, mixed> $level
     *
     * @return list<DocsNode>
     */
    private function nodes(array $level, string $parentPath, int $depth): array
    {
        $entries = [];

        foreach ($level as $key => $value) {
            $key = (string) $key;
            $name = is_array($value) ? $key : (string) preg_replace('~\.[^.]+$~', '', $key);
            $entries[] = [$name, $value];
        }

        usort($entries, static fn (array $a, array $b): int => strnatcasecmp($a[0], $b[0]) ?: strcmp($a[0], $b[0]));

        $nodes = [];
        $taken = [];

        foreach ($entries as [$name, $value]) {
            $clean = self::clean($name);
            $slug = Slugger::slug($clean);
            $slug = $slug === '' ? 'page' : $slug;

            for ($i = 2; isset($taken[$slug]); $i++) {
                $slug = Slugger::slug($clean) . '-' . $i;
            }

            $taken[$slug] = true;
            $path = ($parentPath === '' ? '' : $parentPath . '/') . $slug;

            if (is_array($value)) {
                $node = new DocsNode('folder', $name, $clean, null, $slug, $path, '', $depth);
                $node->children = $this->nodes($value, $path, $depth + 1);

                if ($node->children !== []) {
                    $nodes[] = $node;
                }

                continue;
            }

            $nodes[] = $this->pageNode($name, $clean, $slug, $path, $value, $depth);
        }

        return $nodes;
    }

    private function pageNode(string $name, string $clean, string $slug, string $path, string $file, int $depth): DocsNode
    {
        $title = '';
        $icon = null;

        try {
            $document = $this->markdown->document($this->root() . '/' . $file);
            $meta = $document['meta'];

            $title = trim((string) ($meta['title'] ?? ''));
            $icon = trim((string) ($meta['icon'] ?? '')) ?: null;

            if ($title === '') {
                foreach ($document['elements'] as $element) {
                    if ($this->headingLevel($element) > 0) {
                        $title = trim((string) ($element['data']['text'] ?? ''));

                        break;
                    }
                }
            }
        } catch (\Throwable) {
            // Файл не разобрался: страница останется в меню под именем файла.
        }

        # Экстренный запасной вариант: имя файла.
        return new DocsNode('page', $name, $title !== '' ? $title : $clean, $icon, $slug, $path, $file, $depth);
    }

    /**
     * «01 Введение» => «Введение», «02-modules» => «modules». Имя из одних цифр остаётся как есть.
     */
    public static function clean(string $name): string
    {
        $clean = preg_replace('~^\s*\d+(?:\s*[.\-_)]\s*|\s+)(?=\S)~u', '', $name) ?? $name;

        return trim($clean) === '' ? $name : trim($clean);
    }

    /**
     * @param list<DocsNode> $nodes
     *
     * @return array{signature: string, nodes: list<DocsNode>, byPath: array<string, DocsNode>, byFile: array<string, DocsNode>, pages: list<DocsNode>}
     */
    private function index(string $signature, array $nodes): array
    {
        $state = ['signature' => $signature, 'nodes' => $nodes, 'byPath' => [], 'byFile' => [], 'pages' => []];

        $walk = function (array $level) use (&$walk, &$state): void {
            foreach ($level as $node) {
                $state['byPath'][strtolower($node->path)] = $node;

                if ($node->isFolder()) {
                    $walk($node->children);

                    continue;
                }

                $state['byFile'][strtolower($node->file)] = $node;
                $state['pages'][] = $node;
            }
        };

        $walk($nodes);

        return $state;
    }

    private function cacheFile(): string
    {
        return rtrim((string) $this->config('cache.path', sys_get_temp_dir()), '/\\') . '/tree-' . sha1($this->root() . $this->base) . '.json';
    }

    /**
     * @return list<DocsNode>|null
     */
    private function readCache(string $signature): ?array
    {
        $raw = @file_get_contents($this->cacheFile());
        $data = $raw === false ? null : json_decode($raw, true);

        if (!is_array($data) || ($data['signature'] ?? null) !== $signature) {
            return null;
        }

        return array_map(DocsNode::fromArray(...), (array) $data['nodes']);
    }

    /**
     * @param list<DocsNode> $nodes
     */
    private function writeCache(string $signature, array $nodes): void
    {
        $file = $this->cacheFile();

        if (!is_dir(dirname($file))) {
            @mkdir(dirname($file), 0775, true);
        }

        $json = json_encode(
            ['signature' => $signature, 'nodes' => array_map(static fn (DocsNode $n): array => $n->toArray(), $nodes)],
            JSON_UNESCAPED_UNICODE,
        );

        if ($json !== false) {
            @file_put_contents($file . '.tmp', $json, LOCK_EX);
            @rename($file . '.tmp', $file);
        }
    }
}
