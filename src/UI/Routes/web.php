<?php

declare(strict_types=1);

use Neo\Network\Http\Facades\Route;

#
# Маршруты сайта. Группа middleware «web» (куки, сессия, CSRF)
# Подключена в app/Config/Http.php.
#

# Главная: лента записей CMS (тема Minimalism, Blog/Index). Прежняя заглушка view('Home') осталась в src/UI/Views.
Route::get('/', fn () => function_exists('cms_home') && config('cms.enabled', true) ? cms_home() : view('Home'));

#
# Маршрут API-документации. Можно отключить.
#
Route::documentation('/docs/api');

#
# Документация из markdown-файлов (папка и настройки: app/Config/Docs.php).
# Статический /docs/api выше важнее динамического /docs/{path}.
#
Route::docs('/docs');