<?php

declare(strict_types=1);

namespace Modules\CMS\Admin\Concerns;

use Modules\Admin\Fields\Field;
use Modules\Admin\Fields\Panel;
use Modules\Admin\Fields\Tab;
use Modules\Admin\Fields\Text;
use Modules\Admin\Fields\Textarea;
use Modules\Admin\Fields\Wysiwyg;
use Modules\CMS\Services\Locales;
use Modules\CMS\Services\SeoMetaStore;
use Modules\CMS\Services\Translations;
use Neo\Information\Persistence\ORM\Model;

/**
 * Вкладки переводов для ресурса (отдельная вторая строка под основными вкладками, как в OpenCart): на каждый включённый язык (Система → Языки сайта) отдельная вкладка с флагом.
 * В ней переведённые поля ресурса и SEO-поля этого языка. Всё остальное (адрес, статус, даты, обложка, связи) остаётся
 * в мастер-сущности. Пустые поля не пишутся: сущность без переведённого заголовка на этом языке считается непереведённой.
 *
 * Ресурс описывает переводимые поля в translatable(), добавляет translationTabs() в fields() после вкладки SEO,
 * а в filling()/afterSave() вызывает resetTranslations() и flushTranslations().
 */
trait Translatable
{
    /** @var array<string, array<string, mixed>> язык => поле => значение (контент) */
    private array $trContent = [];

    /** @var array<string, array<string, string>> язык => seo_поле => значение */
    private array $trSeo = [];

    /**
     * Переводимые поля: имя => ['type' => text|textarea|wysiwyg, 'label' => ключ перевода, 'max' => длина].
     * Первое поле считается заголовком (по нему определяется, переведена ли сущность).
     *
     * @return array<string, array{type: string, label: string, max?: int}>
     */
    abstract protected function translatable(): array;

    /** Число вкладок переводов в форме: от него зависит номер вкладки «Предпросмотр». */
    protected function translationTabCount(): int
    {
        return count(Locales::enabled());
    }

    /**
     * Вкладки переводов (по одной на включённый язык). С $seoOnly только SEO-поля языка: для роли «только SEO».
     *
     * @return list<Tab>
     */
    protected function translationTabs(bool $seoOnly = false): array
    {
        $tabs = [];

        foreach (Locales::enabled() as $code) {
            $children = [];

            if (!$seoOnly) {
                foreach ($this->translatable() as $name => $spec) {
                    $children[] = $this->translationField($code, $name, $spec);
                }
            }

            $children[] = $this->translationSeoPanel($code);
            $tabs[] = Tab::make(Locales::name($code), $children)->icon(Locales::flag($code))->row(2);
        }

        return $tabs;
    }

    private function translationField(string $code, string $name, array $spec): Field
    {
        $translations = new Translations();
        $field = 'tr_' . $code . '_' . $name;
        $label = (string) $spec['label'];

        $load = static function (Model $record) use ($translations, $code, $name): mixed {
            $value = $translations->get($record, $code)[$name] ?? null;

            return is_array($value) ? $value : (string) ($value ?? '');
        };
        $save = function (Model $record, mixed $value) use ($code, $name, $spec): void {
            # Документ Wysiwyg приходит JSON-строкой: храним его как вложенный JSON, а не строку в строке.
            if (($spec['type'] ?? 'text') === 'wysiwyg' && is_string($value) && $value !== '') {
                $decoded = json_decode($value, true);
                $value = is_array($decoded) ? $decoded : null;
            }

            $this->trContent[$code][$name] = $value;
        };

        $input = match ($spec['type'] ?? 'text') {
            'textarea' => Textarea::make($label, $field)->rows(4)->rules('nullable', 'string', 'max:' . (int) ($spec['max'] ?? 2000)),
            'wysiwyg' => Wysiwyg::make($label, $field),
            default => Text::make($label, $field)->rules('nullable', 'string', 'max:' . (int) ($spec['max'] ?? 255)),
        };

        return $input->hideFromIndex()->loadUsing($load)->saveUsing($save);
    }

    private function translationSeoPanel(string $code): Panel
    {
        $store = new SeoMetaStore();
        $make = function (string $seoField, string $label, bool $long) use ($store, $code): Field {
            $field = 'trs_' . $code . '_' . $seoField;
            $input = $long
                ? Textarea::make($label, $field)->rows(3)->rules('nullable', 'string', 'max:500')
                : Text::make($label, $field)->rules('nullable', 'string', 'max:255');

            return $input->hideFromIndex()
                ->loadUsing(static fn (Model $record): string => $store->load($record, $code)[$seoField])
                ->saveUsing(function (Model $record, mixed $value) use ($code, $seoField): void {
                    $this->trSeo[$code][$seoField] = (string) $value;
                });
        };

        return Panel::make('cms::cms.seo.tab', [
            $make('seo_title', 'cms::cms.seo.title', false),
            $make('seo_description', 'cms::cms.seo.description', true),
            $make('seo_og_title', 'cms::cms.seo.og_title', false),
            $make('seo_og_description', 'cms::cms.seo.og_description', true),
        ]);
    }

    /** Сбрасывает накопленные значения перед новой записью формы. */
    protected function resetTranslations(): void
    {
        $this->trContent = [];
        $this->trSeo = [];
    }

    /**
     * Записывает накопленные переводы. Возвращает изменения для ревизии: ['translation_en' => [...]].
     *
     * @return array<string, array{old: mixed, new: mixed}>
     */
    protected function flushTranslations(Model $record): array
    {
        $content = $this->trContent;
        $seo = $this->trSeo;
        $this->resetTranslations();

        $translations = new Translations();
        $store = new SeoMetaStore();
        $changes = [];

        foreach (array_keys($content + $seo) as $code) {
            if (!Locales::isEnabled((string) $code)) {
                continue;   // язык выключили между открытием формы и сохранением: не пишем в никуда
            }

            $changed = isset($content[$code]) ? $translations->save($record, (string) $code, $content[$code]) : [];
            $changed += isset($seo[$code]) ? $store->save($record, $seo[$code], (string) $code) : [];

            $changed !== [] && $changes['translation_' . $code] = ['old' => null, 'new' => null];
        }

        return $changes;
    }
}
