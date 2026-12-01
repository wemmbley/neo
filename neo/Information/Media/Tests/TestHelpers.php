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

class MediaTestPost extends Model implements HasMedia
{
    use InteractsWithMedia;

    protected ?string $table = 'media_test_posts';
    protected bool $timestamps = false;

    #[PrimaryKey]
    public int $id;
    public string $title = '';

    public static bool $keepMedia = false;

    public function registerMediaCollections(): void
    {
        $this->addMediaCollection('avatar')->singleFile()->acceptsMimeTypes(['image/png', 'image/jpeg']);
        $this->addMediaCollection('gallery')->onlyKeepLatest(3)->useFallbackUrl('/img/none.png');
        $this->addMediaCollection('docs')->acceptsMimeTypes(['application/pdf', 'text/*'])->maxFileSize(2000);
        $this->addMediaCollection('own')->registerMediaConversions(function (Media $m): void {
            $this->addMediaConversion('only-own')->width(20);
        });
    }

    public function registerMediaConversions(?Media $media = null): void
    {
        $this->addMediaConversion('thumb')->cover(50, 50)->format('webp')->quality(70)->nonQueued();
        $this->addMediaConversion('wide')->width(80)->performOnCollections('gallery');
        $this->addMediaConversion('boom')->manipulate(function () {
            throw new RuntimeException('boom');
        })->performOnCollections('broken');
    }

    public function shouldDeletePreservingMedia(): bool
    {
        return self::$keepMedia;
    }
}

#[MorphMany(Media::class, 'model', name: 'media')]
class MediaTestEagerPost extends Model implements HasMedia
{
    use InteractsWithMedia;

    protected ?string $table = 'media_test_posts';
    protected bool $timestamps = false;

    #[PrimaryKey]
    public int $id;
    public string $title = '';
}

/** @return array{db: DatabaseManager, storage: StorageManager, manager: MediaManager, events: Dispatcher, log: ArrayObject} */
function media_env(array $config = [], ?Closure $tasks = null): array
{
    $db = new DatabaseManager([
        'default' => 'sqlite',
        'connections' => ['sqlite' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '', 'foreign_key_constraints' => false]],
    ]);
    Model::setConnectionResolver($db);

    $events = new Dispatcher();
    Model::setEventDispatcher($events);
    $events->listen('orm.deleted: *', (new CascadeDelete())(...));

    $c = $db->connection();
    $c->schema()->create('media', static fn (Blueprint $t) => MediaTable::define($t));
    $c->statement('create table media_test_posts (id integer primary key autoincrement, title varchar(100) not null default \'\')');

    $storage = new StorageManager(new StorageTransfer([
        'default' => 'memory',
        'disks' => [
            'memory' => ['driver' => 'memory', 'throw' => true, 'serve' => true],
            'archive' => ['driver' => 'memory', 'throw' => true, 'serve' => true],
        ],
    ]));

    $defaults = require __DIR__ . '/../config.php';
    $defaults['disk'] = 'memory';
    $manager = new MediaManager($storage, array_merge($defaults, $config), $events, $tasks);
    MediaManager::use($manager);

    $log = new ArrayObject();
    foreach ([MediaAdded::class, MediaDeleted::class, ConversionFailed::class] as $event) {
        $events->listen($event, static function (object $e) use ($log): void {
            $log[] = $e;
        });
    }

    return compact('db', 'storage', 'manager', 'events', 'log');
}

function media_post(string $class = MediaTestPost::class): Model
{
    $post = new $class();
    $post->title = 'Hello';
    $post->save();

    return $post;
}

/** Временная картинка нужного размера; возвращает путь. */
function media_image(int $w = 200, int $h = 100, string $type = 'png', string $name = 'photo'): string
{
    $im = imagecreatetruecolor($w, $h);
    imagefill($im, 0, 0, imagecolorallocate($im, 200, 40, 40));
    imagefilledrectangle($im, 0, 0, intdiv($w, 2), intdiv($h, 2), imagecolorallocate($im, 20, 200, 40));
    $path = sys_get_temp_dir() . '/' . $name . '-' . bin2hex(random_bytes(4)) . '.' . $type;
    ob_start();
    $type === 'png' ? imagepng($im) : imagejpeg($im);
    file_put_contents($path, ob_get_clean());

    return $path;
}

function media_file(string $contents, string $name): string
{
    $path = sys_get_temp_dir() . '/' . bin2hex(random_bytes(4)) . '-' . $name;
    file_put_contents($path, $contents);

    return $path;
}
