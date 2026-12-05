{{-- Редактор пунктов меню: обычный Repeater (перетаскивание за ручку), строки со сдвигом по уровню вложенности (depth). --}}
<div class="mb-5" @if($field->errorPath) w-class="{ 'admin-invalid': {{ $field->errorPath }}.length > 0 }" @endif>
    <label class="mb-2 block text-sm font-medium text-[#52606d]">{{ $field->label }}@if($field->isRequired()) <span class="text-red-500">*</span>@endif</label>

    <div class="admin-rep space-y-2.5" w-drag="{ mode: 'list', handle: '.admin-rep-grip', itemKey: '_k' }" w-drag-list="{{ $field->path }}">
        <div w-for="row, i in {{ $field->path }} traceby row._k" class="admin-rep-row" style="margin-left: @{{ (row.depth || 0) * 28 }}px">
            <span class="admin-rep-grip" title="{{ __('admin::ui.repeater.drag') }}" aria-label="{{ __('admin::ui.repeater.drag') }}">
                <i class="fa-solid fa-grip-vertical"></i>
                <b class="admin-rep-n">@{{ i + 1 }}</b>
            </span>
            <input type="hidden" name="{{ $field->name }}[@{{ i }}][_k]" value="@{{ row._k }}">
            <div class="admin-rep-body grid min-w-0 flex-1 gap-x-4 md:grid-cols-3">
                @foreach($field->children() as $child)
                    <div class="{{ $child instanceof \Modules\Admin\Fields\File || $child instanceof \Modules\Admin\Fields\Textarea ? 'md:col-span-2' : '' }}">{!! $child->render(['tag' => $tags[$field->name . '.' . $child->name] ?? null, 'tags' => $tags]) !!}</div>
                @endforeach
            </div>
            <button type="button" w-on="click:removeRow('{{ $field->name }}', i)" class="admin-rep-del" title="{{ __('admin::ui.common.delete') }}" aria-label="{{ __('admin::ui.common.delete') }}">
                <i class="fa-solid fa-trash-can"></i>
            </button>
        </div>
    </div>

    <button type="button" w-on="click:addRow('{{ $field->name }}')" class="admin-rep-add">
        <i class="fa-solid fa-plus"></i>{{ __('admin::ui.common.add') }}
    </button>

    @if($field->help)
        <p class="mt-1 text-xs text-[#8795a8]">{{ $field->help }}</p>
    @endif
    @if($field->errorPath)
        <p w-for="m in {{ $field->errorPath }}" class="mt-1.5 text-xs font-medium text-red-600"><i class="fa-solid fa-circle-exclamation mr-1"></i>@{{ m }}</p>
    @endif
</div>
