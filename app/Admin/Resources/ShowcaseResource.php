<?php

declare(strict_types=1);

namespace App\Admin\Resources;

use App\Database\Models\Showcase;
use App\Database\Models\User;
use Modules\Admin\Fields\Boolean;
use Modules\Admin\Fields\Color;
use Modules\Admin\Fields\Date;
use Modules\Admin\Fields\DateTime;
use Modules\Admin\Fields\File;
use Modules\Admin\Fields\ID;
use Modules\Admin\Fields\Image;
use Modules\Admin\Fields\Number;
use Modules\Admin\Fields\Panel;
use Modules\Admin\Fields\Password;
use Modules\Admin\Fields\Repeater;
use Modules\Admin\Fields\Select;
use Modules\Admin\Fields\Tab;
use Modules\Admin\Fields\Text;
use Modules\Admin\Fields\Textarea;
use Modules\Admin\Fields\Wysiwyg;
use Modules\Admin\Resource;
use Modules\Admin\ResourceRequest;

/**
 * Витрина полей админки: все типы полей в одной форме. Вкладки, панели, валидация, Select (список, поиск по связи,
 * мультивыбор, теги), Repeater, Wysiwyg и файлы: Media (одна обложка, галерея, вложения) и обычные Image/File с путём в колонке.
 * Нужна как образец; удалите ресурс, модель Showcase и миграцию Showcases, когда они станут не нужны.
 */
class ShowcaseResource extends Resource
{
    public static ?string $model = Showcase::class;

    public function fields(ResourceRequest $request): array
    {
        return [
            ID::make()->sortable(),

            # Таблица показывает превью первой картинки обложки (один запрос на страницу).
            Image::make('Обложка', 'cover')->media('cover', 'thumb')->maxKb(4096)
                ->help('Одна картинка (JPEG, PNG, WebP). Новая загрузка заменяет старую.'),

            Tab::make('Основное', [
                Text::make('Название', 'title')->rules('required', 'string', 'max:255'),

                Select::make('Статус', 'status')->options(['draft' => 'Черновик', 'review' => 'На проверке', 'live' => 'Опубликован'])
                    ->rules('required'),

                Select::make('Автор', 'author_id')->relation(User::class, 'email')
                    ->help('Поиск по связи на сервере.'),

                Boolean::make('Активен', 'is_active'),
                Boolean::make('Рекомендуемый', 'is_featured')->switch(),
                Boolean::make('Подтверждён', 'verified_at')->timestamp()
                    ->help('Галка пишет текущее время, снятие — NULL.'),

                Textarea::make('Кратко', 'summary')->rows(3)->rules('nullable', 'string', 'max:1000')->hideFromIndex(),
            ]),

            Tab::make('Контакты и числа', [
                Panel::make('Контакты', [
                    Text::make('Email', 'email')->type('email')->rules('nullable', 'email', 'max:255'),
                    Text::make('Сайт', 'website')->type('url')->rules('nullable', 'url', 'max:255')->hideFromIndex(),
                ]),

                Panel::make('Числа и даты', [
                    Number::make('Цена', 'price')->step('0.01')->rules('nullable', 'numeric', 'min:0'),
                    Number::make('Количество', 'quantity')->rules('required', 'integer', 'min:0'),
                    Date::make('Дата релиза', 'release_date')->rules('nullable', 'date'),
                    DateTime::make('Начало', 'starts_at')->rules('nullable')->hideFromIndex(),
                    Color::make('Цвет бренда', 'brand_color')->hideFromIndex(),
                ]),
            ]),

            Tab::make('Контент', [
                Select::make('Категории', 'categories')
                    ->options(['news' => 'Новости', 'blog' => 'Блог', 'shop' => 'Магазин', 'docs' => 'Документация'])
                    ->multiple()->hideFromIndex(),

                Select::make('Теги', 'tags')->tags(['php', 'swoole', 'neo'])->hideFromIndex(),

                Repeater::make('Характеристики', 'features')->fields([
                    Text::make('Название', 'name')->rules('required'),
                    Text::make('Значение', 'value'),
                    Number::make('Порядок', 'order'),
                    Boolean::make('Важно', 'important'),
                    Color::make('Цвет', 'color'),
                ])->hideFromIndex(),

                Wysiwyg::make('Описание', 'body')->hideFromIndex(),
            ]),

            Tab::make('Файлы (Media)', [
                Image::make('Галерея', 'gallery')->media('gallery', 'thumb')->multiple(12)->maxKb(4096)->hideFromIndex()
                    ->cropper(16 / 9)->output('image/webp', 0.9, 1920)
                    ->help('До 12 картинок. Перетаскивайте карточки, чтобы поменять порядок; карандаш открывает редактор (обрезка, поворот, фильтры, alt).'),

                # Галерея как повторитель: у каждой строки одна картинка (Dropzone) и подпись; строки переставляются за ручку.
                Repeater::make('Фотографии (повторитель)', 'photos')->fields([
                    Image::make('Фото', 'image')->rules('required')->cropper(4 / 3, aspects: [4 / 3, 1, 16 / 9, 0])->filters(),
                    Text::make('Подпись', 'caption'),
                ])->hideFromIndex()->help('Строки меняются местами за ручку слева. Картинка обязательна.'),

                File::make('Вложения', 'attachments')->media('attachments')->multiple(5)->maxKb(8192)->hideFromIndex()
                    ->help('PDF, ZIP или текст.'),
            ]),

            Tab::make('Обычные файлы', [
                Image::make('Картинка (путь в колонке)', 'legacy_image')->hideFromIndex(),
                File::make('Файл (путь в колонке)', 'legacy_file')->hideFromIndex(),
                Password::make('Секрет (хэшируется)', 'secret')
                    ->updateRules('nullable', 'min:8')
                    ->help('Пустое поле при редактировании не меняет значение.'),
            ]),
        ];
    }
}
