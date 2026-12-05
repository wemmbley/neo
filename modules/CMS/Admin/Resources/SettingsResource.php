<?php

declare(strict_types=1);

namespace Modules\CMS\Admin\Resources;

use Modules\Admin\Resource;
use Modules\CMS\Models\Setting;
use Modules\CMS\Services\Settings;
use Neo\Information\Persistence\ORM\Model;
use Neo\Network\Http\Request;

/**
 * Основа ресурсов-настроек: без списка, сразу открывается форма единственной записи группы. Все поля формы
 * сохраняются в cms_settings.data (JSON) и читаются в шаблонах через cms_setting('группа.поле').
 * Значения по умолчанию задаёт config cms.settings.{группа}.
 */
abstract class SettingsResource extends Resource
{
    public static ?string $model = Setting::class;
    public static bool $single = true;
    public static bool $softDeletes = false;

    /** Имя группы настроек: site, comments. */
    abstract protected function group(): string;

    public function singleRecord(): ?Model
    {
        return Setting::forGroup($this->group());
    }

    /** Значения формы: сохранённое поверх значений по умолчанию. */
    public function values(Model $record): array
    {
        return Settings::group($this->group()) + ['id' => $record->getKey()];
    }

    /** Все поля формы уходят в data; ключи, которых в форме нет, сохраняются как были. */
    public function filling(Request $request, ?Model $record, array $assign): array
    {
        $current = $record instanceof Setting ? $record->values() : [];

        return [
            'data' => json_encode(array_replace($current, $assign), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            'updated_at' => date('Y-m-d H:i:s'),
        ];
    }

    /** После сохранения остаёмся на той же форме (списка у ресурса нет). */
    public function afterSave(Request $request, Model $model, bool $creating, string $action): mixed
    {
        return redirect('/' . trim((string) config('admin.url', 'admin'), '/') . '/' . static::slug() . '/' . $model->getKey() . '/edit')
            ->with('admin_flash', ['type' => 'success', 'text' => __('admin::ui.form.saved')]);
    }
}
