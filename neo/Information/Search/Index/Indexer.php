<?php

declare(strict_types=1);

namespace Neo\Information\Search\Index;

use Neo\Information\Persistence\Database\Connection;
use Neo\Information\Persistence\Database\DatabaseManager;
use Neo\Information\Persistence\Database\Exceptions\QueryException;
use Neo\Information\Search\Analysis\Analyzer;

/**
 * Запись в индекс: документы, словоформы (postings) и статистика для ранжирования.
 *
 * Всё, что относится к одному пакету документов, пишется в одной транзакции. В конце пакета растёт
 * версия индекса: по ней Searcher понимает, что закэшированные результаты устарели.
 *
 * Соединение берётся заново при каждой операции (в Swoole это соединение из пула текущего запроса).
 */
final class Indexer
{
    /** Строк postings в одном INSERT (6 колонок: 150 строк это 900 параметров, укладывается в любой лимит). */
    private const int INSERT_CHUNK = 150;

    public function __construct(
        private readonly DatabaseManager $db,
        private readonly Analyzer $analyzer,
        private readonly ?string $connection = null,
    ) {}

    private function connection(): Connection
    {
        return $this->db->connection($this->connection);
    }

    /**
     * Добавляет или обновляет документы (по ключу и языку). Возвращает число записанных документов.
     *
     * @param iterable<Document> $documents
     */
    public function index(IndexSettings $settings, iterable $documents, int $batch = 200): int
    {
        $db = $this->connection();
        $indexId = $this->indexId($db, $settings->name, true);
        $count = 0;
        $buffer = [];

        foreach ($documents as $document) {
            $buffer[] = $document;

            if (count($buffer) >= $batch) {
                $count += $this->writeBatch($db, $indexId, $settings, $buffer);
                $buffer = [];
            }
        }

        if ($buffer !== []) {
            $count += $this->writeBatch($db, $indexId, $settings, $buffer);
        }

        return $count;
    }

    /**
     * Заменяет все документы записи: старые (во всех языках) удаляются, новые добавляются.
     * Так при удалении перевода из записи он пропадает и из индекса.
     *
     * @param list<Document> $documents
     */
    public function replace(IndexSettings $settings, string $key, array $documents): void
    {
        $db = $this->connection();
        $indexId = $this->indexId($db, $settings->name, true);

        $db->transaction(function () use ($db, $indexId, $settings, $key, $documents): void {
            $deltas = [];

            $this->removeByKey($db, $indexId, $key, null, $deltas);

            foreach ($documents as $document) {
                $this->insertDocument($db, $indexId, $settings, $document, $deltas);
            }

            $this->applyDeltas($db, $indexId, $deltas);
            $this->bumpVersion($db, $indexId);
        });
    }

    /**
     * Удаляет документы записи (все языки или один). Возвращает число удалённых документов.
     */
    public function delete(IndexSettings $settings, string $key, ?string $language = null): int
    {
        $db = $this->connection();
        $indexId = $this->indexId($db, $settings->name, false);

        if ($indexId === null) {
            return 0;
        }

        return (int) $db->transaction(function () use ($db, $indexId, $key, $language): int {
            $deltas = [];
            $removed = $this->removeByKey($db, $indexId, $key, $language, $deltas);

            if ($removed > 0) {
                $this->applyDeltas($db, $indexId, $deltas);
                $this->bumpVersion($db, $indexId);
            }

            return $removed;
        });
    }

    /**
     * Полностью очищает индекс.
     */
    public function flush(IndexSettings $settings): void
    {
        $db = $this->connection();
        $indexId = $this->indexId($db, $settings->name, false);

        if ($indexId === null) {
            return;
        }

        $db->transaction(function () use ($db, $indexId): void {
            foreach (['search_postings', 'search_documents', 'search_stats'] as $table) {
                $db->delete('delete from ' . $db->withPrefix($table) . ' where index_id = ?', [$indexId]);
            }

            $this->bumpVersion($db, $indexId);
        });
    }

    /**
     * Id индекса по имени. Без $create возвращает null, если индекса ещё нет.
     */
    public function indexId(Connection $db, string $name, bool $create): ?int
    {
        $sql = 'select id from ' . $db->withPrefix('search_indexes') . ' where name = ?';
        $row = $db->selectOne($sql, [$name]);

        if ($row !== null) {
            return (int) $row['id'];
        }

        if (!$create) {
            return null;
        }

        try {
            return (int) $db->table('search_indexes')->insertGetId(['name' => $name, 'version' => 0]);
        } catch (QueryException) {
            # Параллельный запрос создал индекс раньше нас.
            return (int) ($db->selectOne($sql, [$name])['id'] ?? 0);
        }
    }

    /**
     * @param list<Document> $documents
     */
    private function writeBatch(Connection $db, int $indexId, IndexSettings $settings, array $documents): int
    {
        return (int) $db->transaction(function () use ($db, $indexId, $settings, $documents): int {
            $deltas = [];

            foreach ($documents as $document) {
                $this->removeByKey($db, $indexId, $document->key, $document->language, $deltas);
                $this->insertDocument($db, $indexId, $settings, $document, $deltas);
            }

            $this->applyDeltas($db, $indexId, $deltas);
            $this->bumpVersion($db, $indexId);

            return count($documents);
        });
    }

    /**
     * @param array<string, array<string, array{0: int, 1: int}>> $deltas язык → поле → [документов, длина]
     */
    private function insertDocument(
        Connection $db,
        int $indexId,
        IndexSettings $settings,
        Document $document,
        array &$deltas,
    ): void {
        $language = $this->analyzer->stemmers()->normalize($document->language);
        $lengths = [];
        $postings = [];

        foreach (array_keys($settings->fields) as $field) {
            [$frequencies, $length] = $this->analyzer->frequencies($document->text($field), $language);

            $lengths[$field] = $length;

            foreach ($frequencies as $stem => $tf) {
                $postings[] = [$stem, $field, $tf, $length];
            }
        }

        $docId = (int) $db->table('search_documents')->insertGetId([
            'index_id' => $indexId,
            'doc_key' => $document->key,
            'language' => $language,
            'lengths' => json_encode($lengths, JSON_THROW_ON_ERROR),
        ]);

        foreach (array_chunk($postings, self::INSERT_CHUNK) as $chunk) {
            $db->table('search_postings')->insert(array_map(
                static fn (array $p): array => [
                    'index_id' => $indexId,
                    'term' => Analyzer::termKey($language, (string) $p[0]),
                    'doc_id' => $docId,
                    'field' => $p[1],
                    'tf' => $p[2],
                    'len' => $p[3],
                ],
                $chunk,
            ));
        }

        $deltas[$language]['*'] = [($deltas[$language]['*'][0] ?? 0) + 1, 0];

        foreach ($lengths as $field => $length) {
            $deltas[$language][$field] = [0, ($deltas[$language][$field][1] ?? 0) + $length];
        }
    }

    /**
     * Удаляет документы записи вместе с их словоформами и вычитает их из статистики.
     *
     * @param array<string, array<string, array{0: int, 1: int}>> $deltas
     */
    private function removeByKey(Connection $db, int $indexId, string $key, ?string $language, array &$deltas): int
    {
        $sql = 'select id, language, lengths from ' . $db->withPrefix('search_documents')
            . ' where index_id = ? and doc_key = ?';
        $bindings = [$indexId, $key];

        if ($language !== null) {
            $sql .= ' and language = ?';
            $bindings[] = $this->analyzer->stemmers()->normalize($language);
        }

        $rows = $db->select($sql, $bindings);

        if ($rows === []) {
            return 0;
        }

        $ids = [];

        foreach ($rows as $row) {
            $ids[] = (int) $row['id'];
            $docLanguage = (string) $row['language'];

            $deltas[$docLanguage]['*'] = [($deltas[$docLanguage]['*'][0] ?? 0) - 1, 0];

            foreach ((array) json_decode((string) $row['lengths'], true) as $field => $length) {
                $deltas[$docLanguage][$field] = [0, ($deltas[$docLanguage][$field][1] ?? 0) - (int) $length];
            }
        }

        $marks = implode(',', array_fill(0, count($ids), '?'));

        $db->delete('delete from ' . $db->withPrefix('search_postings') . " where doc_id in ({$marks})", $ids);
        $db->delete('delete from ' . $db->withPrefix('search_documents') . " where id in ({$marks})", $ids);

        return count($ids);
    }

    /**
     * @param array<string, array<string, array{0: int, 1: int}>> $deltas
     */
    private function applyDeltas(Connection $db, int $indexId, array $deltas): void
    {
        foreach ($deltas as $language => $fields) {
            foreach ($fields as $field => [$docs, $length]) {
                $this->adjustStat($db, $indexId, (string) $language, (string) $field, $docs, $length);
            }
        }
    }

    private function adjustStat(Connection $db, int $indexId, string $language, string $field, int $docs, int $length): void
    {
        if ($docs === 0 && $length === 0) {
            return;
        }

        $update = 'update ' . $db->withPrefix('search_stats')
            . ' set docs = docs + ?, total_len = total_len + ? where index_id = ? and language = ? and field = ?';
        $bindings = [$docs, $length, $indexId, $language, $field];

        if ($db->update($update, $bindings) > 0) {
            return;
        }

        try {
            $db->table('search_stats')->insert([
                'index_id' => $indexId,
                'language' => $language,
                'field' => $field,
                'docs' => $docs,
                'total_len' => $length,
            ]);
        } catch (QueryException) {
            # Строку параллельно создал другой запрос: просто добавляем к ней.
            $db->update($update, $bindings);
        }
    }

    private function bumpVersion(Connection $db, int $indexId): void
    {
        $db->update('update ' . $db->withPrefix('search_indexes') . ' set version = version + 1 where id = ?', [$indexId]);
    }
}
