<?php

declare(strict_types=1);

namespace Neo\Network\Docs;

use Neo\Information\Persistence\Database\DatabaseManager;
use Neo\Information\Search\Index\Document;
use Neo\Information\Search\Managers\SearchManager;

/**
 * Полнотекстовый поиск по документации поверх модуля Search.
 *
 * Индекс обновляется сам: в нём лежит служебная запись `~sig:<подпись файлов>`; если её нет (файлы изменились,
 * индекс пуст или таблицы пересоздали), документы переиндексируются целиком. Пока таблиц нет
 * (не выполнена миграция), поиск просто недоступен, а страницы документации работают как обычно.
 */
final class DocsSearch
{
    private const MARKER = '~sig:';

    private static ?string $synced = null;

    private static float $failedAt = 0.0;

    public function __construct(
        private readonly SearchManager $search,
        private readonly DatabaseManager $db,
        private readonly DocsRepository $docs,
        private readonly ?string $connection = null,
    ) {}

    public function enabled(): bool
    {
        return (bool) $this->docs->config('search.enabled', true);
    }

    private function index(): string
    {
        return (string) $this->docs->config('search.index', 'docs');
    }

    /**
     * Приводит индекс в соответствие с файлами. false, если поиск недоступен.
     */
    public function sync(): bool
    {
        if (!$this->enabled()) {
            return false;
        }

        $signature = $this->docs->signature();

        if (self::$synced === $signature) {
            return true;
        }

        // После сбоя (например, нет таблиц) повторяем попытку не чаще раза в 30 секунд.
        if (self::$failedAt > 0 && microtime(true) - self::$failedAt < 30) {
            return false;
        }

        try {
            if (!$this->current($signature)) {
                $this->reindex($signature);
            }

            self::$synced = $signature;
            self::$failedAt = 0.0;

            return true;
        } catch (\Throwable $e) {
            self::$failedAt = microtime(true);
            error_log('[docs] поиск недоступен: ' . $e->getMessage());

            return false;
        }
    }

    /**
     * Принудительная переиндексация (команды, тесты).
     */
    public function rebuild(): int
    {
        $signature = $this->docs->signature();
        $count = $this->reindex($signature);
        self::$synced = $signature;

        return $count;
    }

    /**
     * @return list<array{title: string, path: string, url: string, section: string, snippet: string}>
     */
    public function search(string $query, int $limit = 8): array
    {
        $query = trim($query);

        if ($query === '' || !$this->sync()) {
            return [];
        }

        $result = $this->search->query($this->index(), $query)->lang('*')->limit($limit)->get();
        $words = $this->words($query);
        $out = [];

        foreach ($result->keys() as $key) {
            $node = $this->docs->find($key);

            if ($node === null || $node->isFolder()) {
                continue;
            }

            $text = $this->docs->searchText($node);
            $trail = array_slice($this->docs->trail($node), 0, -1);

            $out[] = [
                'title' => $node->title,
                'path' => $node->path,
                'url' => $this->docs->url($node),
                'section' => implode(' / ', array_map(static fn (DocsNode $n): string => $n->title, $trail)),
                'snippet' => $this->snippet($text['body'], $words),
            ];
        }

        return $out;
    }

    private function current(string $signature): bool
    {
        $connection = $this->db->connection($this->connection);

        $row = $connection->selectOne(
            'select 1 as present from ' . $connection->withPrefix('search_documents') . ' d'
            . ' join ' . $connection->withPrefix('search_indexes') . ' i on i.id = d.index_id'
            . ' where i.name = ? and d.doc_key = ?',
            [$this->index(), self::MARKER . $signature],
        );

        return $row !== null;
    }

    private function reindex(string $signature): int
    {
        $lock = fopen(rtrim((string) $this->docs->config('cache.path', sys_get_temp_dir()), '/\\') . '/search.lock', 'c');

        if ($lock !== false && !flock($lock, LOCK_EX | LOCK_NB)) {
            // Индексацию уже делает другой процесс: ждём её конца и проверяем результат.
            flock($lock, LOCK_EX);
            flock($lock, LOCK_UN);
            fclose($lock);

            if ($this->current($signature)) {
                return 0;
            }

            return $this->reindex($signature);
        }

        try {
            $this->search->flush($this->index());

            $documents = [];

            foreach ($this->docs->pages() as $node) {
                $text = $this->docs->searchText($node);
                $documents[] = new Document($node->path, $this->language($text['body'] . ' ' . $text['title']), [
                    'title' => $text['title'],
                    'headings' => $text['headings'],
                    'body' => $text['body'],
                ]);
            }

            $count = $this->search->index($this->index(), $documents);

            // Метка ставится последней: недописанный индекс не считается актуальным.
            $this->search->index($this->index(), new Document(self::MARKER . $signature, 'en', []));

            return $count;
        } finally {
            if ($lock !== false) {
                flock($lock, LOCK_UN);
                fclose($lock);
            }
        }
    }

    /**
     * Язык страницы по доле кириллицы среди букв.
     */
    private function language(string $text): string
    {
        $cyrillic = preg_match_all('~\p{Cyrillic}~u', $text);
        $latin = preg_match_all('~[A-Za-z]~', $text);

        return $cyrillic > 0 && $cyrillic >= ($cyrillic + $latin) * 0.15 ? 'ru' : 'en';
    }

    /**
     * @return list<string>
     */
    private function words(string $query): array
    {
        preg_match_all('~[\p{L}\p{N}]{2,}~u', mb_strtolower($query, 'UTF-8'), $m);

        return array_values(array_unique($m[0]));
    }

    /**
     * Фрагмент текста вокруг первого совпадения (по началу слова, чтобы ловить формы слов), совпадения в <mark>.
     *
     * @param list<string> $words
     */
    private function snippet(string $body, array $words): string
    {
        $body = trim((string) preg_replace('~\s+~u', ' ', $body));
        $stems = array_map(static fn (string $w): string => mb_substr($w, 0, max(3, mb_strlen($w) - 2)), $words);

        $at = null;

        foreach ($stems as $stem) {
            $pos = mb_stripos($body, $stem);

            if ($pos !== false && ($at === null || $pos < $at)) {
                $at = $pos;
            }
        }

        $start = max(0, ($at ?? 0) - 60);
        $piece = mb_substr($body, $start, 180);
        $html = htmlspecialchars($piece, ENT_QUOTES, 'UTF-8');

        foreach ($stems as $stem) {
            $html = (string) preg_replace('~(' . preg_quote(htmlspecialchars($stem, ENT_QUOTES, 'UTF-8'), '~') . '[\p{L}\p{N}]*)~iu', '<mark>$1</mark>', $html);
        }

        return ($start > 0 ? '…' : '') . $html . (mb_strlen($body) > $start + 180 ? '…' : '');
    }
}
