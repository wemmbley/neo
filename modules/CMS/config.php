<?php

declare(strict_types=1);

/**
 * Настройки CMS. Копия для правки: app/Config/CMS.php (публикация: тег `cms`).
 * Значения приложения сильнее значений модуля.
 */
return [
    #
    # Модуль включён. false: провайдер ничего не регистрирует (ни маршрутов, ни ресурсов, ни прав),
    # админка и ядро работают как без CMS.
    #
    'enabled' => env('CMS_ENABLED', true),

    #
    # Язык мастер-контента: атрибут lang страниц. Остальные языки появятся с итерацией «Локализация».
    #
    'default_locale' => 'ru',

    #
    # Тема сайта: папка src/UI/Themes/{active}. В ней Layout (хедер, футер и другие блоки), Pages (Blade страниц),
    # при желании свой Post.blade.php, которым тема переопределяет вывод записи. Имена Blade-файлов с заглавной буквы.
    # Шаблоны темы доступны как theme::Layout.Header, theme::Pages.About.
    #
    'theme' => [
        'active' => env('CMS_THEME', 'Minimalism'),
        'path' => base_path('src/UI/Themes'),
    ],

    #
    # Ресурсы админки CMS. Свой ресурс с тем же slug заменяет встроенный: создайте, например,
    # app/Admin/CMS/Resources/PageResource.php, унаследуйте Modules\CMS\Admin\Resources\PageResource
    # и переопределите extraFields(), чтобы добавить поля страницам.
    #
    'resources' => [
        'path' => base_path('app/Admin/CMS/Resources'),
        'namespace' => 'App\\Admin\\CMS\\Resources',
    ],

    #
    # Записи. Один Blade-файл на все записи темы: {тема}/Blog/Post.blade.php (вкладка «Прототип» записи правит именно его).
    # Пока файла нет, запись выводит встроенный cms::Post. stub: с чего начинается «Прототип», если файла ещё нет.
    #
    'post' => [
        'directory' => 'Blog',
        'template' => 'Post',
        'stub' => <<<'BLADE'
@include('theme::Layout.Header')

<main class="mx-auto w-full max-w-3xl px-4 py-12">
    <article itemscope itemtype="http://schema.org/NewsArticle">
        <meta itemprop="mainEntityOfPage" content="{{ $seo['url'] }}">
        <meta itemprop="author" content="{{ $siteName }}">
        <meta itemprop="publisher" content="{{ $siteName }}">
        @if($cover)<meta itemprop="image" content="{{ $cover }}">@endif
        <h1 class="text-4xl font-semibold leading-tight tracking-tight" itemprop="headline">{{ $title }}</h1>
        <div class="mt-3 text-sm text-slate-500">
            <time class="time sct" itemprop="datePublished" content="{{ $published['iso'] }}" data-format="%j% %m% %y%, %h%:%i% %tz%" datetime="{{ $published['datetime'] }}">{{ $published['text'] }}</time>
            <meta itemprop="dateModified" content="{{ $modified['iso'] }}">
        </div>
        @if($cover)<img class="mt-8 w-full rounded-lg" src="{{ $cover }}" alt="{{ $title }}">@endif
        <div class="mt-8 space-y-4 text-lg leading-relaxed" itemprop="articleBody">{!! $html !!}</div>
    </article>
</main>

@include('theme::Layout.Footer')
BLADE,
    ],

    #
    # Страницы. Эти настройки можно переопределить в app/Config/CMS/Page.php (вернуть массив с нужными ключами).
    #
    'page' => [
        # Папка страниц внутри темы.
        'directory' => 'Pages',

        # Право на вкладку «Прототип» (редактор Blade). Blade выполняет PHP на сервере, поэтому по умолчанию только admin и root.
        'blade_permission' => 'page.blade',

        # Адреса в корне сайта, которые страница занять не может (служебные и маршруты модулей).
        'reserved' => ['admin', 'api', 'post', 'preview', 'category', 'tag', 'login', 'logout', 'register', 'resources', 'storage', 'docs'],

        # Содержимое нового Blade-файла страницы. Хедер и футер подключаются автоматически: так тема отвечает за общую разметку,
        # а страница только за свою часть. В файле доступен $page со всеми полями ресурса ($page->title и т.д.).
        'stub' => <<<'BLADE'
@include('theme::Layout.Header')

<main class="mx-auto w-full max-w-3xl px-4 py-12">
    <h1 class="text-3xl font-semibold">{{ $page->title }}</h1>
</main>

@include('theme::Layout.Footer')
BLADE,
    ],

    #
    # Значения настроек по умолчанию (то, что сохранили в админке, перекрывает их). Читаются через cms_setting('группа.ключ').
    #
    'settings' => [
        'site' => [
            'site_name' => null,   // null: берётся app.name
            'tagline' => '',
            'description' => '',
            'contact_email' => '',
            'footer_text' => '',
        ],
        'comments' => [
            'moderate_all' => true,               // все комментарии сначала на модерацию
            'auto_approve_registered' => false,   // комментарии зарегистрированных публикуются сразу
            'moderate_first' => true,             // первый комментарий автора на модерацию
            'posts_enabled' => true,              // комментарии у записей
            'pages_enabled' => false,             // комментарии у страниц
            'max_depth' => 3,                     // глубина ответов
            'rate_limit' => 5,                    // комментариев с одного IP за 10 минут
        ],
    ],

    #
    # Свои сущности для пунктов меню типа «resource» (товары, фотоальбомы и т.д.):
    #   'products' => ['label' => 'Товар', 'items' => fn (): array => [12 => 'Кружка'], 'url' => fn (string $id): ?string => '/shop/' . $id],
    # Пункт хранится как «products:12», адрес вычисляет url().
    #
    'menus' => [
        'resources' => [],
    ],

    #
    # Приватные ссылки предпросмотра («Поделиться приватной ссылкой»).
    # ttl_hours: сколько часов ссылка работает (по умолчанию 7 суток).
    #
    'preview' => [
        'ttl_hours' => 168,
    ],
];
