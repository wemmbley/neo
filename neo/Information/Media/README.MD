# Neo\Media

Файлы для моделей ORM: загрузка с проверкой, коллекции, конверсии картинок, удаление вместе с моделью. Аналог `spatie/laravel-medialibrary`.

Полное описание: `docs/Specifications/Media Specification.md`.

## Быстрый старт

1. Провайдер `Neo\Information\Media\MediaServiceProvider` в `app.providers` (после Storage, Database, Events, ORM).
2. `php cli migrate` создаст таблицу `media`.
3. Подключите модель:

```php
final class Post extends Model implements HasMedia
{
    use InteractsWithMedia;

    public function registerMediaCollections(): void
    {
        $this->addMediaCollection('cover')->singleFile()->acceptsMimeTypes(['image/jpeg', 'image/png']);
    }

    public function registerMediaConversions(?Media $media = null): void
    {
        $this->addMediaConversion('thumb')->cover(300, 200)->format('webp');
    }
}

$post->addMedia($request->file('cover'))->toMediaCollection('cover');
$post->getFirstMediaUrl('cover', 'thumb');
```

Команды: `media:regenerate`, `media:clean`, `media:clear`. Тесты: `neo/Information/Media/Tests`.
