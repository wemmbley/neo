<?php

declare(strict_types=1);

namespace Modules\CMS\Admin\Resources;

use Modules\Admin\Fields\Choice;
use Modules\Admin\Fields\ID;
use Modules\Admin\Fields\Number;
use Modules\Admin\Fields\Repeater;
use Modules\Admin\Fields\Text;
use Modules\Admin\Resource;
use Modules\Admin\ResourceRequest;
use Modules\CMS\Models\Menu;
use Modules\CMS\Models\MenuItem;
use Modules\CMS\Services\Locales;
use Modules\CMS\Services\Menus;
use Neo\Information\Persistence\ORM\Model;
use Neo\Network\Http\Request;

/**
 * Меню сайта. Список в обычной таблице; внутри меню повторитель пунктов с перетаскиванием. Вложенность задаёт поле
 * «Уровень» (0: верхний, 1: подпункт предыдущего с уровнем 0 и так далее, до 5).
 * В теме меню выводится так: cms_menu('main') (дерево пунктов с готовыми адресами).
 */
class MenuResource extends Resource
{
    public static ?string $model = Menu::class;
    public static ?string $slug = 'menus';
    public static bool $softDeletes = false;
    public static int $order = 50;

    public function fields(ResourceRequest $request): array
    {
        $menus = new Menus();
        $record = $request->record();

        $types = [];
        foreach (MenuItem::TYPES as $type) {
            $types[$type] = (string) __('cms::cms.menu.type.' . $type);
        }

        $targets = ['_self' => (string) __('cms::cms.menu.target._self'), '_blank' => (string) __('cms::cms.menu.target._blank')];
        $visibility = [];
        foreach (MenuItem::VISIBILITY as $mode) {
            $visibility[$mode] = (string) __('cms::cms.menu.visibility.' . $mode);
        }

        # Названия пункта: основной язык хранится в title, остальные включённые языки — в title_{код} (переводы меню).
        $variants = [['code' => Locales::default(), 'field' => 'title', 'label' => Locales::name(Locales::default()), 'flag' => Locales::flag(Locales::default())]];
        $titles = [];

        foreach (Locales::enabled() as $code) {
            $titles[] = Text::make((string) __('cms::cms.menu.title_in', ['lang' => Locales::name($code)]), 'title_' . $code)->rules('nullable', 'string', 'max:255');
            $variants[] = ['code' => $code, 'field' => 'title_' . $code, 'label' => Locales::name($code), 'flag' => Locales::flag($code)];
        }

        $items = Repeater::make('cms::cms.menu.items', 'items')->fields([
            Choice::make('cms::cms.menu.type_label', 'type')->options($types)->default('internal'),
            Text::make('cms::cms.menu.title', 'title')->rules('required', 'string', 'max:255'),
            ...$titles,
            Choice::make('cms::cms.menu.ref', 'ref')->options($menus->refOptions())->help('cms::cms.menu.ref_help'),
            Text::make('URL', 'url')->rules('nullable', 'string', 'max:500')->help('cms::cms.menu.url_help'),
            Choice::make('cms::cms.menu.visibility_label', 'visibility')->options($visibility)->default('all'),
            Text::make('cms::cms.menu.css', 'css_classes')->rules('nullable', 'string', 'max:255'),
            Text::make('cms::cms.menu.css_id', 'css_id')->rules('nullable', 'string', 'max:120', 'regex:/^[A-Za-z][A-Za-z0-9_:.-]*$/'),
            Number::make('cms::cms.menu.depth', 'depth')->default(0)->rules('nullable', 'integer', 'min:0', 'max:' . Menus::MAX_DEPTH)->help('cms::cms.menu.depth_help'),
            Choice::make('cms::cms.menu.target_label', 'target')->options($targets)->default('_self'),
            Text::make('cms::cms.menu.icon', 'icon')->rules('nullable', 'string', 'max:120')->help('cms::cms.menu.icon_help'),
        ])
            ->tabs([
                (string) __('cms::cms.menu.tab_content') => ['type', 'title', 'ref', 'url', 'visibility'],
                (string) __('cms::cms.menu.tab_advanced') => ['css_classes', 'css_id', 'depth', 'target', 'icon'],
            ])
            ->languages('title', $variants)
            ->when('ref', 'type', ['internal', 'taxonomy', 'resource'])
            ->when('url', 'type', ['external', 'custom'])
            ->indent('depth');

        return [
            ID::make()->sortable(),
            Text::make('cms::cms.menu.name', 'name')->rules('required', 'string', 'max:255'),
            Text::make('cms::cms.menu.slug', 'slug')->rules('required', 'string', 'max:80', $this->slugRule($record))
                ->help('cms::cms.menu.slug_help'),
            $items
                ->rules($this->rowsRule())
                ->hideFromIndex()
                ->loadUsing(static fn (Model $menu): array => $menus->rows($menu))
                ->saveUsing(static function (Model $menu, mixed $rows) use ($menus): void {
                    # Repeater отдаёт строки JSON-строкой.
                    $list = is_string($rows) ? (json_decode($rows, true) ?: []) : (array) $rows;
                    $menus->saveItems($menu, array_values(array_filter($list, 'is_array')));
                }),
        ];
    }

    /** Приводит адрес меню к нижнему регистру: main, footer, mobile-menu. */
    public function filling(Request $request, ?Model $record, array $assign): array
    {
        isset($assign['slug']) && $assign['slug'] = strtolower(trim((string) $assign['slug']));

        return $assign;
    }

    /** Адрес меню: латиница, цифры и дефисы, уникален. */
    private function slugRule(?Model $record): \Closure
    {
        return static function (string $attribute, mixed $value, \Closure $fail) use ($record): void {
            $slug = strtolower(trim((string) $value));

            if (preg_match('/^[a-z0-9]+(?:[-_][a-z0-9]+)*$/', $slug) !== 1) {
                $fail((string) __('cms::cms.permalink.invalid'));

                return;
            }

            $other = Menu::query()->where('slug', $slug)->first();

            if ($other instanceof Menu && ($record === null || (int) $other->getKey() !== (int) $record->getKey())) {
                $fail((string) __('cms::cms.permalink.taken'));
            }
        };
    }

    /** Каждая строка должна вести куда-то: для внутренних типов выбрана цель, для ссылок указан адрес. */
    private function rowsRule(): \Closure
    {
        return static function (string $attribute, mixed $value, \Closure $fail): void {
            foreach (array_values((array) $value) as $i => $row) {
                $type = (string) ($row['type'] ?? 'custom');
                $needsRef = in_array($type, ['internal', 'taxonomy', 'resource'], true);

                if ($needsRef && trim((string) ($row['ref'] ?? '')) === '') {
                    $fail((string) __('cms::cms.menu.need_ref', ['n' => $i + 1]));

                    return;
                }

                if (!$needsRef && trim((string) ($row['url'] ?? '')) === '') {
                    $fail((string) __('cms::cms.menu.need_url', ['n' => $i + 1]));

                    return;
                }
            }
        };
    }
}
