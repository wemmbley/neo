<?php

declare(strict_types=1);

use Neo\Information\Media\MediaManager;
use Neo\Information\Persistence\Storage\Domain\UploadedFile;
use Neo\Network\Http\Request;
use Neo\Presentation\Admin\Fields\File;
use Neo\Presentation\Admin\Fields\Image;

require_once __DIR__ . '/TestHelpers.php';

afterEach(function (): void {
    MediaManager::use(null);
});

function admin_upload(string $path, string $name, string $mime): UploadedFile
{
    return new UploadedFile($path, $name, $mime, UPLOAD_ERR_OK, true);
}

function admin_field(string $class, string $collection, int $max = 1): File
{
    $field = $class::make('Файл', 'file')->media($collection, 'thumb');
    $max > 1 && $field->multiple($max);
    $field->modelClass = MediaTestPost::class;

    return $field;
}

/** Результат проверки правил поля: список сообщений об ошибках. */
function admin_check(File $field, mixed $value): array
{
    $errors = [];

    foreach ($field->rulesFor(true) as $rule) {
        $rule('file', $value, static function (string $message) use (&$errors): void {
            $errors[] = $message;
        });
    }

    return $errors;
}

function admin_request(array $input = []): Request
{
    return Request::create('/', 'POST', $input);
}

describe('Admin File/Image: режим Media', function () {
    it('поле виртуальное и не имеет колонки', function () {
        $field = admin_field(Image::class, 'avatar');

        expect($field->virtual)->toBeTrue();
        expect($field->isMedia())->toBeTrue();
        expect($field->hasLoader() && $field->hasSaver())->toBeTrue();
        expect(File::make('Файл')->hasSaver())->toBeFalse();
    });

    it('проверка берёт правила коллекции модели', function () {
        media_env();
        $field = admin_field(Image::class, 'avatar');
        $png = admin_upload(media_image(), 'a.png', 'image/png');
        $txt = admin_upload(media_file('hello', 'a.txt'), 'a.txt', 'text/plain');

        expect(admin_check($field, $png))->toBe([]);
        expect(admin_check($field, $txt))->not->toBe([]);
        expect(admin_check($field, null))->toBe([]);
    });

    it('лимит файлов за одну отправку', function () {
        media_env();
        $field = admin_field(File::class, 'gallery', 2);
        $files = [
            admin_upload(media_image(), 'a.png', 'image/png'),
            admin_upload(media_image(), 'b.png', 'image/png'),
            admin_upload(media_image(), 'c.png', 'image/png'),
        ];

        expect(admin_check($field, array_slice($files, 0, 2)))->toBe([]);
        expect(admin_check($field, $files))->not->toBe([]);
    });

    it('один файл: новая загрузка заменяет старую, галочка удаляет', function () {
        media_env();
        $post = media_post();
        $field = admin_field(Image::class, 'avatar');

        $field->persist($post, $field->fromInput([admin_upload(media_image(), 'a.png', 'image/png')], admin_request()), admin_request());
        expect($post->getMedia('avatar')->count())->toBe(1);

        $field->persist($post, [admin_upload(media_image(), 'b.png', 'image/png')], admin_request());
        $fresh = MediaTestPost::find($post->id);
        expect($fresh->getMedia('avatar')->count())->toBe(1);
        expect($fresh->getFirstMedia('avatar')->file_name)->toBe('b.png');

        $field->persist($fresh, [], admin_request(['file__remove' => '1']));
        expect(MediaTestPost::find($post->id)->getMedia('avatar')->count())->toBe(0);
    });

    it('несколько файлов: добавление и удаление отмеченных, чужие id игнорируются', function () {
        media_env();
        $post = media_post();
        $other = media_post();
        $field = admin_field(File::class, 'gallery', 5);

        $field->persist($post, [
            admin_upload(media_image(), 'a.png', 'image/png'),
            admin_upload(media_image(), 'b.png', 'image/png'),
        ], admin_request());
        $foreign = $other->addMedia(media_image())->toMediaCollection('gallery');

        $post = MediaTestPost::find($post->id);
        $ids = array_map(static fn ($m) => $m->id, $post->getMedia('gallery')->all());
        expect($ids)->toHaveCount(2);

        $field->persist($post, [], admin_request(['file__remove' => [(string) $ids[0], (string) $foreign->id, 'x']]));

        $post = MediaTestPost::find($post->id);
        expect($post->getMedia('gallery')->count())->toBe(1);
        expect(MediaTestPost::find($other->id)->getMedia('gallery')->count())->toBe(1);
    });

    it('load и toForm: файл или список', function () {
        media_env();
        $post = media_post();
        $post->addMedia(media_image())->toMediaCollection('gallery');
        $post = MediaTestPost::find($post->id);

        $single = admin_field(Image::class, 'gallery');
        $multi = admin_field(Image::class, 'gallery', 3);
        $items = $single->load($post);

        expect($items)->toHaveCount(1);
        expect(array_keys($items[0]))->toBe(['id', 'name', 'url', 'thumb']);
        expect($single->toForm($items)['name'])->toBe($items[0]['name']);
        expect($multi->toForm($items))->toHaveCount(1);
        expect($single->toForm([]))->toBeNull();
        expect($multi->toForm([]))->toBe([]);
    });

    it('preload: превью всех строк страницы, отсутствие файла — null', function () {
        media_env();
        $a = media_post();
        $b = media_post();
        $c = media_post();
        $a->addMedia(media_image())->toMediaCollection('avatar');
        $b->addMedia(media_image())->toMediaCollection('avatar');

        $field = admin_field(Image::class, 'avatar');
        $rows = [['id' => $a->id], ['id' => $b->id], ['id' => $c->id]];
        $field->preload($rows, 'id');

        expect($field->display(null, $rows[0]))->toBeString()->not->toBe('');
        expect($field->display(null, $rows[1]))->toBeString();
        expect($field->display(null, $rows[2]))->toBeNull();
    });

    it('client передаёт multiple и maxFiles', function () {
        $multi = admin_field(File::class, 'gallery', 4)->client();
        $single = admin_field(Image::class, 'avatar')->client();

        expect([$multi['multiple'], $multi['maxFiles']])->toBe([true, 4]);
        expect([$single['multiple'], $single['maxFiles'], $single['image']])->toBe([false, 1, true]);
    });
});
