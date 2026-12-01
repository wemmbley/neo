<?php

declare(strict_types=1);

use Neo\Foundation\Kernel\Events\Dispatcher;
use Neo\Information\Media\Collections\MediaCollection;
use Neo\Information\Media\Concerns\InteractsWithMedia;
use Neo\Information\Media\Contracts\HasMedia;
use Neo\Information\Media\Events\ConversionFailed;
use Neo\Information\Media\Events\MediaAdded;
use Neo\Information\Media\Events\MediaDeleted;
use Neo\Information\Media\Exceptions\CollectionRejectedFile;
use Neo\Information\Media\Exceptions\FileDoesNotExist;
use Neo\Information\Media\Exceptions\FileIsTooBig;
use Neo\Information\Media\Exceptions\FileTypeNotAllowed;
use Neo\Information\Media\Exceptions\MediaException;
use Neo\Information\Media\MediaManager;
use Neo\Information\Media\Models\Media;
use Neo\Information\Media\Support\CascadeDelete;
use Neo\Information\Media\Support\FileName;
use Neo\Information\Media\Support\MediaTable;
use Neo\Information\Media\Support\UuidPathGenerator;
use Neo\Information\Media\Tasks\PerformConversionsTask;
use Neo\Information\Persistence\Database\DatabaseManager;
use Neo\Information\Persistence\Database\Schema\Blueprint;
use Neo\Information\Persistence\ORM\Attributes\PrimaryKey;
use Neo\Information\Persistence\ORM\Attributes\Relations\MorphMany;
use Neo\Information\Persistence\ORM\Model;
use Neo\Information\Persistence\Storage\Domain\UploadedFile;
use Neo\Information\Persistence\Storage\Drivers\MemoryDriver;
use Neo\Information\Persistence\Storage\Managers\StorageManager;
use Neo\Information\Persistence\Storage\Transfers\StorageTransfer;

require_once __DIR__ . '/TestHelpers.php';


afterEach(function (): void {
    foreach ($GLOBALS['media_test_roots'] ?? [] as $root) {
        is_dir($root) && exec('rm -rf ' . escapeshellarg($root));
    }
    $GLOBALS['media_test_roots'] = [];
    MediaManager::use(null);
    MediaTestPost::$keepMedia = false;
});

describe('FileName', function () {
    it('выбирает расширение по содержимому, а не по имени', function () {
        expect(FileName::make('shell.php', 'image/png'))->toBe('shell.png');
        expect(FileName::make('notes.php', 'text/plain'))->toBe('notes.txt');
        expect(FileName::make('data.csv', 'text/plain'))->toBe('data.csv');
        expect(FileName::make('photo.jpeg', 'image/jpeg'))->toBe('photo.jpeg');
    });

    it('убирает двойные расширения и путь, но сохраняет кириллицу', function () {
        expect(FileName::make('evil.php.jpg', 'image/jpeg'))->toBe('evil-php.jpg');
        expect(FileName::make('../../etc/passwd', 'text/plain'))->toBe('passwd.txt');
        expect(FileName::make('Мой отпуск 2024.png', 'image/png'))->toBe('Мой-отпуск-2024.png');
        expect(FileName::make('...', 'image/png'))->toBe('file.png');
    });

    it('для неизвестного типа отклоняет опасные расширения', function () {
        expect(fn () => FileName::make('run.php', 'application/octet-stream', ['php']))->toThrow(FileTypeNotAllowed::class);
        expect(FileName::make('blob.dat', 'application/octet-stream', ['php']))->toBe('blob.dat');
        expect(FileName::make('noext', null))->toBe('noext.bin');
    });
});

describe('addMedia', function () {
    it('сохраняет файл и запись', function () {
        $env = media_env();
        $post = media_post();
        $path = media_image(200, 100, 'png', 'My Photo');

        $media = $post->addMedia($path)->withoutConversions()->withCustomProperties(['alt' => 'Закат'])->toMediaCollection('gallery');

        expect($media->exists)->toBeTrue();
        expect($media->model_type)->toBe(MediaTestPost::class);
        expect($media->model_id)->toBe($post->id);
        expect($media->mime_type)->toBe('image/png');
        expect($media->width)->toBe(200);
        expect($media->height)->toBe(100);
        expect($media->size)->toBe(filesize($path));
        expect($media->hash)->toBe(hash_file('sha256', $path));
        expect($media->uuid)->toMatch('/^[0-9a-f-]{36}$/');
        expect($media->order_column)->toBe(1);
        expect($media->getCustomProperty('alt'))->toBe('Закат');
        expect($media->file_name)->toStartWith('My-Photo-');
        expect($media->getDiskPath())->toBe($media->id . '/' . $media->file_name);
        expect($env['storage']->disk('memory')->exists($media->getDiskPath()))->toBeTrue();
        expect($media->getUrl())->toEndWith($media->id . '/' . $media->file_name);
        expect($path)->toBeFile();
        expect(count($env['log']))->toBe(1);
        expect($env['log'][0])->toBeInstanceOf(MediaAdded::class);
    });

    it('исходный файл удаляется только по deletingOriginal()', function () {
        media_env();
        $post = media_post();
        $a = media_image();
        $b = media_image();

        $post->addMedia($a)->withoutConversions()->toMediaCollection();
        $post->addMedia($b)->deletingOriginal()->withoutConversions()->toMediaCollection();

        expect(is_file($a))->toBeTrue();
        expect(is_file($b))->toBeFalse();
    });

    it('загруженный файл: имя и тип клиента не доверяются', function () {
        media_env();
        $post = media_post();
        $path = media_image(10, 10, 'png');

        $upload = new UploadedFile($path, 'evil.php', 'application/x-php', UPLOAD_ERR_OK, true);
        $media = $post->addMedia($upload)->withoutConversions()->toMediaCollection();

        expect($media->file_name)->toBe('evil.png');
        expect($media->mime_type)->toBe('image/png');
    });

    it('принимает строку, поток и base64, временные файлы убирает', function () {
        media_env();
        $post = media_post();
        $png = file_get_contents(media_image(8, 8));

        $a = $post->addMediaFromString($png, 'a.png')->withoutConversions()->toMediaCollection();
        $stream = fopen('php://memory', 'w+');
        fwrite($stream, $png);
        rewind($stream);
        $b = $post->addMediaFromStream($stream, 'b.png')->withoutConversions()->toMediaCollection();
        $c = $post->addMediaFromBase64('data:image/png;base64,' . base64_encode($png), 'c')->withoutConversions()->toMediaCollection();

        expect([$a->file_name, $b->file_name, $c->file_name])->toBe(['a.png', 'b.png', 'c.png']);
        expect(glob(sys_get_temp_dir() . '/neo-media-*'))->toBeEmpty();
        expect(fn () => $post->addMediaFromBase64('***не base64***')->toMediaCollection())->toThrow(MediaException::class);
    });

    it('отклоняет: нет файла, несохранённая модель, большой размер', function () {
        media_env(['max_file_size' => 100]);
        $post = media_post();

        expect(fn () => $post->addMedia('/nonexistent/file.png'))->toThrow(FileDoesNotExist::class);
        expect(fn () => (new MediaTestPost())->addMedia(media_image())->toMediaCollection())->toThrow(MediaException::class, 'ещё не сохранена');
        expect(fn () => $post->addMedia(media_image(200, 200))->toMediaCollection())->toThrow(FileIsTooBig::class);
        expect(Media::query()->count())->toBe(0);
    });

    it('отклоняет опасные типы по содержимому', function () {
        media_env();
        $post = media_post();

        $html = media_file('<html><script>alert(1)</script></html>', 'page.png');
        $svg = media_file('<?xml version="1.0"?><svg xmlns="http://www.w3.org/2000/svg"><script>1</script></svg>', 'pic.png');
        $exe = media_file("MZ\x90\x00\x03\x00\x00\x00" . str_repeat("\0", 200), 'setup.exe');

        expect(fn () => $post->addMedia($html)->toMediaCollection())->toThrow(FileTypeNotAllowed::class);
        expect(fn () => $post->addMedia($svg)->toMediaCollection())->toThrow(FileTypeNotAllowed::class);
        expect(fn () => $post->addMedia($exe)->toMediaCollection())->toThrow(FileTypeNotAllowed::class);
        expect(Media::query()->count())->toBe(0);
    });

    it('соблюдает правила коллекции', function () {
        media_env();
        $post = media_post();

        $pdf = media_file("%PDF-1.4\n%test\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF", 'a.pdf');

        expect(fn () => $post->addMedia($pdf)->toMediaCollection('avatar'))->toThrow(CollectionRejectedFile::class);
        expect($post->addMedia($pdf)->toMediaCollection('docs')->mime_type)->toBe('application/pdf');
        expect(fn () => $post->addMedia(media_file(str_repeat('a', 3000), 'big.txt'))->toMediaCollection('docs'))
            ->toThrow(CollectionRejectedFile::class);
    });

    it('откатывает запись, если файл на диск не записался', function () {
        media_env();
        $storage = new StorageManager(new StorageTransfer([
            'default' => 'bad',
            'disks' => ['bad' => ['driver' => 'failing', 'throw' => true, 'serve' => true]],
        ]));
        $storage->extend('failing', static fn (array $disk) => new class extends MemoryDriver {
            public function writeStream(string $path, $stream, array $options = []): void
            {
                throw new RuntimeException('disk full');
            }
        });
        MediaManager::use(new MediaManager($storage, ['disk' => 'bad'] + (require __DIR__ . '/../config.php')));

        $post = media_post();

        expect(fn () => $post->addMedia(media_image())->withoutConversions()->toMediaCollection())->toThrow(Throwable::class);
        expect(Media::query()->count())->toBe(0);
    });
});

describe('чтение', function () {
    it('getMedia: порядок, фильтры, изоляция моделей', function () {
        media_env();
        $a = media_post();
        $b = media_post();

        $m1 = $a->addMedia(media_image())->withoutConversions()->withCustomProperties(['kind' => 'x'])->toMediaCollection('gallery');
        $m2 = $a->addMedia(media_image())->withoutConversions()->withCustomProperties(['kind' => 'y'])->toMediaCollection('gallery');
        $other = $b->addMedia(media_image())->withoutConversions()->toMediaCollection('gallery');

        expect($a->getMedia('gallery'))->toHaveCount(2);
        expect($a->getMedia('gallery')->first()->id)->toBe($m1->id);
        expect($a->getFirstMedia('gallery', ['kind' => 'y'])->id)->toBe($m2->id);
        expect($a->getMedia('gallery', fn (Media $m) => $m->id === $m1->id))->toHaveCount(1);
        expect($a->getLastMedia('gallery')->id)->toBe($m2->id);
        expect($a->hasMedia('gallery'))->toBeTrue();
        expect($a->hasMedia('avatar'))->toBeFalse();
        expect($a->deleteMedia($other))->toBeFalse();
        expect(Media::find($other->id))->not->toBeNull();

        Media::setNewOrder([$m2->id, $m1->id]);
        $a->flushMediaCache();
        expect($a->getFirstMedia('gallery')->id)->toBe($m2->id);
    });

    it('getFirstMediaUrl: файл, запасной URL, пусто', function () {
        media_env();
        $post = media_post();

        expect($post->getFirstMediaUrl('gallery'))->toBe('/img/none.png');
        expect($post->getFirstMediaUrl('nothing'))->toBe('');

        $m = $post->addMedia(media_image())->withoutConversions()->toMediaCollection('gallery');
        expect($post->getFirstMediaUrl('gallery'))->toBe($m->getUrl());
    });

    it('media читаются одним запросом на экземпляр', function () {
        $env = media_env();
        $post = media_post();
        $post->addMedia(media_image())->withoutConversions()->toMediaCollection();
        $post->addMedia(media_image())->withoutConversions()->toMediaCollection();

        $queries = 0;
        $env['db']->connection()->listen(function () use (&$queries) {
            $queries++;
        });

        $loaded = MediaTestPost::find($post->id);
        $queries = 0;
        $loaded->getMedia();
        $loaded->getMedia();
        $loaded->hasMedia();

        expect($queries)->toBe(1);
    });

    it('with(\'media\') грузит файлы списка одним запросом', function () {
        $env = media_env();
        $a = media_post(MediaTestEagerPost::class);
        $b = media_post(MediaTestEagerPost::class);
        $a->addMedia(media_image())->withoutConversions()->toMediaCollection('gallery');
        $a->addMedia(media_image())->withoutConversions()->toMediaCollection('gallery');
        $b->addMedia(media_image())->withoutConversions()->toMediaCollection('gallery');

        $queries = 0;
        $env['db']->connection()->listen(function () use (&$queries) {
            $queries++;
        });

        $posts = MediaTestEagerPost::query()->with('media')->get();
        $afterLoad = $queries;
        $counts = [];
        foreach ($posts as $post) {
            $counts[] = count($post->getMedia('gallery'));
            $post->hasMedia('gallery');
        }

        expect($afterLoad)->toBe(2);
        expect($queries)->toBe(2);
        expect($counts)->toBe([2, 1]);
    });

    it('humanReadableSize, type, extension', function () {
        media_env();
        $m = media_post()->addMedia(media_image())->withoutConversions()->toMediaCollection();

        $m->size = 1536;
        expect($m->humanReadableSize())->toBe('1.5 KB');
        $m->size = 12;
        expect($m->humanReadableSize())->toBe('12 B');
        expect($m->type())->toBe('image');
        expect($m->isImage())->toBeTrue();
        expect($m->extension())->toBe('png');
    });

    it('custom properties с точечной нотацией', function () {
        media_env();
        $m = media_post()->addMedia(media_image())->withoutConversions()->toMediaCollection();

        $m->setCustomProperty('seo.title', 'Заголовок')->setCustomProperty('alt', 'a')->save();
        $fresh = Media::find($m->id);

        expect($fresh->getCustomProperty('seo.title'))->toBe('Заголовок');
        expect($fresh->hasCustomProperty('alt'))->toBeTrue();

        $fresh->forgetCustomProperty('seo.title')->save();
        expect(Media::find($m->id)->hasCustomProperty('seo.title'))->toBeFalse();
        expect(Media::find($m->id)->getCustomProperty('seo'))->toBe([]);
    });

    it('UuidPathGenerator раскладывает по каталогам', function () {
        media_env(['path_generator' => UuidPathGenerator::class, 'path_prefix' => 'media']);
        $m = media_post()->addMedia(media_image())->withoutConversions()->toMediaCollection();

        expect($m->getDirectory())->toMatch('#^media/[0-9a-f]{2}/[0-9a-f]{2}/[0-9a-f-]{36}/$#');
        expect($m->disk()->exists($m->getDiskPath()))->toBeTrue();
    });
});

describe('коллекции', function () {
    it('singleFile заменяет прежний файл и удаляет его с диска', function () {
        $env = media_env();
        $post = media_post();

        $first = $post->addMedia(media_image(), )->withoutConversions()->toMediaCollection('avatar');
        $oldPath = $first->getDiskPath();
        $second = $post->addMedia(media_image(30, 30, 'jpg'))->withoutConversions()->toMediaCollection('avatar');

        expect($post->getMedia('avatar'))->toHaveCount(1);
        expect($post->getFirstMedia('avatar')->id)->toBe($second->id);
        expect(Media::find($first->id))->toBeNull();
        expect($env['storage']->disk('memory')->exists($oldPath))->toBeFalse();
    });

    it('onlyKeepLatest оставляет последние N', function () {
        media_env();
        $post = media_post();
        $ids = [];

        for ($i = 0; $i < 5; $i++) {
            $ids[] = $post->addMedia(media_image())->withoutConversions()->toMediaCollection('gallery')->id;
        }

        expect(array_map(fn ($m) => $m->id, $post->getMedia('gallery')->all()))->toBe(array_slice($ids, 2));
    });

    it('clearMediaCollection и clearMediaCollectionExcept', function () {
        media_env();
        $post = media_post();
        $a = $post->addMedia(media_image())->withoutConversions()->toMediaCollection('gallery');
        $post->addMedia(media_image())->withoutConversions()->toMediaCollection('gallery');
        $post->addMedia(media_image())->withoutConversions()->toMediaCollection('gallery');

        $post->clearMediaCollectionExcept('gallery', [$a]);
        expect($post->getMedia('gallery'))->toHaveCount(1);

        $post->clearMediaCollection('gallery');
        expect($post->getMedia('gallery'))->toHaveCount(0);
        expect(Media::query()->count())->toBe(0);
    });
});

describe('конверсии', function () {
    it('создаёт конверсию: размер, формат, имя, URL', function () {
        $env = media_env();
        $post = media_post();

        $m = $post->addMedia(media_image(400, 200, 'png', 'cat'))->toMediaCollection('gallery');

        expect($m->hasGeneratedConversion('thumb'))->toBeTrue();
        expect($m->hasGeneratedConversion('wide'))->toBeTrue();
        expect($m->generated_conversions['thumb'])->toStartWith('cat-')->toEndWith('-thumb.webp');
        expect($m->getUrl('thumb'))->toEndWith('/conversions/' . $m->generated_conversions['thumb']);

        $info = getimagesizefromstring($m->contents('thumb'));
        expect([$info[0], $info[1]])->toBe([50, 50]);
        expect($info['mime'])->toBe('image/webp');

        $wide = getimagesizefromstring($m->contents('wide'));
        expect([$wide[0], $wide[1]])->toBe([80, 40]);

        // записано в БД
        $fresh = Media::find($m->id);
        expect($fresh->getGeneratedConversions())->toBe(['thumb' => true, 'wide' => true]);
        expect($post->getFirstMediaUrl('gallery', 'thumb'))->toBe($m->getUrl('thumb'));
    });

    it('performOnCollections и конверсии коллекции', function () {
        media_env();
        $post = media_post();

        $a = $post->addMedia(media_image())->toMediaCollection('own');
        expect(array_keys($a->generated_conversions))->toBe(['thumb', 'only-own']);

        $b = $post->addMedia(media_image(), )->toMediaCollection('docs_none');
        expect(array_keys($b->generated_conversions))->toBe(['thumb']);
    });

    it('пока конверсии нет, getUrl возвращает оригинал', function () {
        media_env();
        $m = media_post()->addMedia(media_image())->withoutConversions()->toMediaCollection();

        expect($m->getUrl('thumb'))->toBe($m->getUrl());
        expect($m->getAvailableUrl(['thumb', 'wide']))->toBe($m->getUrl());
    });

    it('сбой одной конверсии не ломает остальные', function () {
        $env = media_env();
        $m = media_post()->addMedia(media_image())->toMediaCollection('broken');

        expect($m->hasGeneratedConversion('thumb'))->toBeTrue();
        expect($m->generated_conversions['boom'])->toBeFalse();
        expect($m->getGeneratedConversions()['boom'])->toBeFalse();

        $failed = array_values(array_filter($env['log']->getArrayCopy(), fn ($e) => $e instanceof ConversionFailed));
        expect($failed)->toHaveCount(1);
        expect($failed[0]->conversion)->toBe('boom');
    });

    it('не-картинки пропускают конверсии', function () {
        media_env();
        $m = media_post()->addMedia(media_file('просто текст', 'note.txt'))->toMediaCollection('misc');

        expect($m->generated_conversions)->toBe([]);
    });

    it('конверсии на отдельном диске', function () {
        $env = media_env(['conversions_disk' => 'archive']);
        $m = media_post()->addMedia(media_image())->toMediaCollection('gallery');

        expect($m->conversions_disk)->toBe('archive');
        expect($env['storage']->disk('archive')->exists($m->getDiskPath('thumb')))->toBeTrue();
        expect($env['storage']->disk('memory')->exists($m->getDiskPath('thumb')))->toBeFalse();

        $m->delete();
        expect($env['storage']->disk('archive')->exists($m->getDiskPath('thumb')))->toBeFalse();
    });

    it('queued: уходит в TaskDispatcher, выполняется задачей', function () {
        $sent = [];
        $dispatcher = new class($sent) implements \Neo\Foundation\Runtime\Tasks\TaskDispatcher {
            public function __construct(public array &$sent) {}

            public function dispatch(string $task, array $payload = []): void
            {
                $this->sent[] = [$task, $payload];
            }
        };
        $env = media_env(['queue_conversions' => true], fn () => $dispatcher);

        $m = media_post()->addMedia(media_image())->toMediaCollection('gallery');

        // thumb помечена nonQueued() -> сразу; wide -> в фон
        expect($m->hasGeneratedConversion('thumb'))->toBeTrue();
        expect($m->hasGeneratedConversion('wide'))->toBeFalse();
        expect($sent)->toHaveCount(1);
        expect($sent[0][0])->toBe(PerformConversionsTask::class);
        expect($sent[0][1])->toBe(['media_id' => $m->id, 'conversions' => ['wide']]);

        (new PerformConversionsTask($env['manager']))->handle($sent[0][1]);
        expect(Media::find($m->id)->hasGeneratedConversion('wide'))->toBeTrue();

        // записи уже нет: задача молча завершается
        (new PerformConversionsTask($env['manager']))->handle(['media_id' => 9999, 'conversions' => ['wide']]);
    });
});

describe('удаление', function () {
    it('delete убирает запись, файлы и пустые каталоги', function () {
        $env = media_env();
        $m = media_post()->addMedia(media_image())->toMediaCollection('gallery');
        $dir = trim($m->getDirectory(), '/');
        $disk = $env['storage']->disk('memory');

        expect($disk->exists($m->getDiskPath('thumb')))->toBeTrue();

        $m->delete();

        expect(Media::find($m->id))->toBeNull();
        expect($disk->exists($m->getDiskPath()))->toBeFalse();
        expect($disk->exists($m->getDiskPath('thumb')))->toBeFalse();
        expect($disk->directoryExists($dir))->toBeFalse();

        $deleted = array_values(array_filter($env['log']->getArrayCopy(), fn ($e) => $e instanceof MediaDeleted));
        expect($deleted)->toHaveCount(1);
        expect($deleted[0]->filesDeleted)->toBeTrue();
    });

    it('удаление модели удаляет её файлы', function () {
        $env = media_env();
        $post = media_post();
        $other = media_post();
        $m = $post->addMedia(media_image())->withoutConversions()->toMediaCollection();
        $keep = $other->addMedia(media_image())->withoutConversions()->toMediaCollection();

        $post->delete();

        expect(Media::find($m->id))->toBeNull();
        expect($env['storage']->disk('memory')->exists($m->getDiskPath()))->toBeFalse();
        expect(Media::find($keep->id))->not->toBeNull();
    });

    it('shouldDeletePreservingMedia сохраняет файлы', function () {
        media_env();
        $post = media_post();
        $m = $post->addMedia(media_image())->withoutConversions()->toMediaCollection();

        MediaTestPost::$keepMedia = true;
        $post->delete();

        expect(Media::find($m->id))->not->toBeNull();
    });
});

describe('copy / move', function () {
    it('copy копирует файл, имя и свойства в другую модель', function () {
        $env = media_env();
        $a = media_post();
        $b = media_post();
        $m = $a->addMedia(media_image())->withoutConversions()->usingName('Красный')->withCustomProperties(['alt' => 'x'])->toMediaCollection('gallery');

        $copy = $m->copy($b, 'gallery', 'archive');

        expect($copy->id)->not->toBe($m->id);
        expect($copy->model_id)->toBe($b->id);
        expect($copy->name)->toBe('Красный');
        expect($copy->disk)->toBe('archive');
        expect($copy->getCustomProperty('alt'))->toBe('x');
        expect($copy->hash)->toBe($m->hash);
        expect($env['storage']->disk('archive')->exists($copy->getDiskPath()))->toBeTrue();
        expect($env['storage']->disk('memory')->exists($m->getDiskPath()))->toBeTrue();
    });

    it('move переносит и удаляет оригинал', function () {
        $env = media_env();
        $a = media_post();
        $b = media_post();
        $m = $a->addMedia(media_image())->withoutConversions()->toMediaCollection('gallery');
        $path = $m->getDiskPath();

        $moved = $m->move($b, 'gallery');

        expect(Media::find($m->id))->toBeNull();
        expect($moved->model_id)->toBe($b->id);
        expect($env['storage']->disk('memory')->exists($moved->getDiskPath()))->toBeTrue();
        expect($env['storage']->disk('memory')->exists($path))->toBeFalse();
    });
});

/** Окружение с настоящим локальным диском в temp-каталоге. */
function media_local_env(): array
{
    $root = sys_get_temp_dir() . '/neo-ml-root-' . bin2hex(random_bytes(4));
    $GLOBALS['media_test_roots'][] = $root;
    $env = media_env();
    $storage = new StorageManager(new StorageTransfer([
        'default' => 'public',
        'disks' => ['public' => ['driver' => 'local', 'root' => $root, 'url' => 'http://x.test/storage', 'serve' => true, 'throw' => false]],
    ]));
    $defaults = require __DIR__ . '/../config.php';
    $manager = new MediaManager($storage, ['disk' => 'public'] + $defaults, $env['events']);
    MediaManager::use($manager);

    return $env + ['root' => $root, 'local' => $manager];
}

function media_run(string $command, array $tokens = []): array
{
    $out = fopen('php://memory', 'w+');
    $code = (new $command())->run($tokens, new \Neo\Foundation\Console\Output($out, false));
    rewind($out);

    return [$code, stream_get_contents($out)];
}

describe('локальный диск и команды', function () {
    it('пишет реальные файлы и отдаёт абсолютный URL', function () {
        $env = media_local_env();
        $m = media_post()->addMedia(media_image())->toMediaCollection('gallery');

        expect($env['root'] . '/' . $m->getDiskPath())->toBeFile();
        expect($m->getPath())->toBe($env['root'] . '/' . $m->getDiskPath());
        expect($m->getUrl('thumb'))->toStartWith('http://x.test/storage/' . $m->id . '/conversions/');

        $m->delete();
        expect(is_dir($env['root'] . '/' . $m->id))->toBeFalse();
    });

    it('media:regenerate пересоздаёт конверсии', function () {
        $env = media_local_env();
        $m = media_post()->addMedia(media_image())->withoutConversions()->toMediaCollection('gallery');
        expect($m->generated_conversions)->toBe([]);

        [$code, $text] = media_run(\Neo\Information\Media\Console\MediaRegenerateCommand::class, ['--conversion=thumb']);

        expect($code)->toBe(0);
        expect($text)->toContain('1 конверсий');
        expect(Media::find($m->id)->hasGeneratedConversion('thumb'))->toBeTrue();
        expect(Media::find($m->id)->hasGeneratedConversion('wide'))->toBeFalse();
    });

    it('media:clean удаляет записи без владельца и каталоги-сироты', function () {
        $env = media_local_env();
        $post = media_post();
        $m = $post->addMedia(media_image())->withoutConversions()->toMediaCollection('gallery');
        $keep = media_post()->addMedia(media_image())->withoutConversions()->toMediaCollection('gallery');

        // владелец пропал в обход ORM, плюс каталог без записи
        $env['db']->connection()->statement('delete from media_test_posts where id = ' . $post->id);
        mkdir($env['root'] . '/777');
        file_put_contents($env['root'] . '/777/x.bin', 'x');

        [, $dry] = media_run(\Neo\Information\Media\Console\MediaCleanCommand::class, ['--dry-run']);
        expect($dry)->toContain('Записей без владельца: 1');
        expect($dry)->toContain('Каталогов-сирот на диске: 1');
        expect(Media::find($m->id))->not->toBeNull();

        media_run(\Neo\Information\Media\Console\MediaCleanCommand::class, ['--force']);

        expect(Media::find($m->id))->toBeNull();
        expect(is_dir($env['root'] . '/777'))->toBeFalse();
        expect(Media::find($keep->id))->not->toBeNull();
        expect($env['root'] . '/' . $keep->getDiskPath())->toBeFile();
    });

    it('media:clear удаляет файлы модели', function () {
        media_local_env();
        $post = media_post();
        $post->addMedia(media_image())->withoutConversions()->toMediaCollection('gallery');
        $post->addMedia(media_image())->withoutConversions()->toMediaCollection('avatar');

        media_run(\Neo\Information\Media\Console\MediaClearCommand::class, [MediaTestPost::class, 'gallery', '--force']);

        expect(Media::query()->count())->toBe(1);
        expect(Media::query()->first()->collection_name)->toBe('avatar');
    });
});
