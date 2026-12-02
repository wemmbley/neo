<?php

declare(strict_types=1);

namespace Neo\Information\Memory;

use FFI;
use Neo\Information\Memory\Exceptions\MemoryException;
use Throwable;

/**
 * Фундамент Memory:: — привязка к System V shared memory (libc) через FFI.
 *
 * Здесь объявлены только C-типы и функции libc. Всё остальное (хеш-таблица в сегменте,
 * блокировок нет: единственный писатель — демон) живёт в {@see Engine\SharedTable}.
 *
 * Что и зачем:
 *  - shmget/shmat/shmdt/shmctl: сегмент общей памяти. Он лежит ВНЕ кучи PHP, поэтому не упирается
 *    в memory_limit и переживает перезапуск демона (при старте демон подключается к тому же сегменту).
 *  - memcpy/memmove/memset: копирование без участия PHP (memmove нужен для уплотнения арены).
 *  - NeoMemHeader/NeoMemEntry: заголовок сегмента и заголовок записи (раскладка фиксирована, см. SharedTable).
 *
 * Windows: у libc нет shm, `available()` вернёт false, а демон перейдёт на {@see Engine\ArrayTable}.
 */
final class MemoryBootstrap
{
    /** shmget: создать, если нет. */
    public const int IPC_CREAT = 0o1000;

    /** shmctl: удалить сегмент (после отключения последнего процесса). */
    public const int IPC_RMID = 0;

    /** shmat: подключить только для чтения (запись из читателя даст SIGSEGV, а не порчу данных). */
    public const int SHM_RDONLY = 0o10000;

    private const string DEFINITIONS = <<<'ANSI_C'
        typedef int key_t;

        typedef struct NeoMemHeader {
            uint64_t magic;
            uint32_t version;
            uint32_t dirty;
            uint32_t buckets;
            uint32_t seq;
            uint64_t size;
            uint64_t heapStart;
            uint64_t top;
            uint64_t count;
            uint64_t garbage;
            uint64_t live;
            uint64_t heartbeat;
        } NeoMemHeader;

        typedef struct NeoMemEntry {
            uint64_t next;
            uint64_t expires;
            uint32_t hash;
            uint32_t klen;
            uint32_t vlen;
            uint32_t cap;
            uint32_t state;
            uint32_t pad;
        } NeoMemEntry;

        int shmget(key_t key, size_t size, int shmflg);
        void *shmat(int shmid, const void *shmaddr, int shmflg);
        int shmdt(const void *shmaddr);
        int shmctl(int shmid, int cmd, void *buf);

        void *memcpy(void *dest, const void *src, size_t n);
        void *memmove(void *dest, const void *src, size_t n);
        void *memset(void *s, int c, size_t n);
    ANSI_C;

    private static ?FFI $ffi = null;

    private static bool $probed = false;

    private static ?string $error = null;

    /**
     * Подключённый FFI или null, если shm недоступна (нет расширения, Windows, ffi.enable=false).
     */
    public static function ffi(): ?FFI
    {
        if (self::$probed) {
            return self::$ffi;
        }

        self::$probed = true;

        if (!extension_loaded('ffi')) {
            self::$error = 'расширение ffi не загружено';

            return null;
        }

        if (PHP_OS_FAMILY === 'Windows') {
            self::$error = 'System V shm недоступна в Windows';

            return null;
        }

        $libraries = PHP_OS_FAMILY === 'Darwin' ? ['libc.dylib', null] : [null, 'libc.so.6'];

        foreach ($libraries as $library) {
            try {
                self::$ffi = $library === null
                    ? FFI::cdef(self::DEFINITIONS)
                    : FFI::cdef(self::DEFINITIONS, $library);

                return self::$ffi;
            } catch (Throwable $e) {
                self::$error = $e->getMessage();
            }
        }

        return null;
    }

    public static function available(): bool
    {
        return self::ffi() !== null;
    }

    public static function error(): ?string
    {
        self::ffi();

        return self::$error;
    }

    /**
     * Совместимость с первым наброском: возвращает FFI или бросает исключение с причиной.
     */
    public function run(): FFI
    {
        return self::ffi() ?? throw new MemoryException('FFI/shm недоступны: ' . (self::$error ?? 'неизвестная причина'));
    }

    /**
     * Удалить сегмент по ключу (память освободится, когда отключится последний процесс).
     */
    public static function destroy(int $key): bool
    {
        $ffi = self::ffi();

        if ($ffi === null) {
            return false;
        }

        $id = $ffi->shmget($key, 0, 0);

        return $id >= 0 && $ffi->shmctl($id, self::IPC_RMID, null) === 0;
    }
}
