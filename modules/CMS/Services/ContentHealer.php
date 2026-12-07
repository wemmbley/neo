<?php

declare(strict_types=1);

namespace Modules\CMS\Services;

use Modules\CMS\Admin\Resources\PostResource;
use Modules\CMS\Models\Page;
use Modules\CMS\Models\Post;
use Modules\CMS\Models\Taxonomy;
use Modules\CMS\Models\Term;
use Neo\Information\Persistence\ORM\Model;

/**
 * Самоисцеление данных. Страница или запись могла попасть в базу без пермалинка или без Blade-файла (создана сидером,
 * импортом, скриптом, до обновления модуля, файл темы удалён): на сайте это «NotFoundHttpException», а в предпросмотре
 * и по приватной ссылке тоже. Здесь недостающее достраивается из самой сущности: адрес из слага, файл из заготовки.
 * Идемпотентно: у здоровой сущности ничего не делает.
 */
final class ContentHealer
{
    /** Чинит сущность: шаблон страницы и актуальный пермалинк. Возвращает актуальный Permalink-путь или null. */
    public static function heal(Model $entity): ?string
    {
        try {
            $entity instanceof Page && self::template($entity);

            return self::permalink($entity);
        } catch (\Throwable) {
            return null;   // чинить нечем (нет прав на запись, таблицы нет): дальше отработает обычный 404
        }
    }

    /** Имя шаблона у страницы есть и файл существует; иначе создаёт из заготовки. */
    public static function template(Page $page): void
    {
        if (!Themes::validTemplate($page->template)) {
            $page->template = Themes::nameFor($page->title !== '' ? $page->title : $page->slug, $page);
            $page->forceFill(['template' => $page->template])->save();
        }

        Themes::ensure($page->template);
    }

    /** Актуальный путь сущности; если адреса нет, закрепляет его по слагу. Свободный адрес берёт через unique(). */
    public static function permalink(Model $entity): ?string
    {
        $manager = new PermalinkManager();
        $current = $manager->current($entity);

        if ($current !== null) {
            return $current->path;
        }

        $prefix = match (true) {
            $entity instanceof Post => PostResource::PREFIX,
            $entity instanceof Term => (int) $entity->taxonomyId === (int) Taxonomy::ensure(Taxonomy::TAG)->getKey() ? 'tag' : 'category',
            default => '',
        };
        $slug = (string) $entity->getAttribute('slug');

        if ($slug === '') {
            $slug = \Modules\CMS\Support\Slugger::slug((string) $entity->getAttribute('title'));
        }

        $slug = $manager->unique($prefix, $slug, $entity);

        return $manager->assign($entity, $prefix, $slug)->path;
    }
}
