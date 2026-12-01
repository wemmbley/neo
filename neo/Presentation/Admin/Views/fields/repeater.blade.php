<div class="mb-5">
    <label class="mb-1 block text-sm font-medium text-[#52606d]">{{ $field->label }}</label>

    <div class="space-y-3">
        <div w-for="row, i in {{ $field->path }}" class="flex items-start gap-3 rounded-lg border border-[#e5e9f0] bg-[#f9fafc] p-3">
            <div class="grid min-w-0 flex-1 gap-3 md:grid-cols-2">
                @foreach($field->children() as $child)
                    {!! $child->render() !!}
                @endforeach
            </div>
            <button type="button" w-on="click:removeRow('{{ $field->name }}', i)" class="mt-6 rounded px-2 py-1 text-[#8795a8] transition hover:bg-red-50 hover:text-red-600" title="{{ __('admin::ui.common.delete') }}">
                <i class="fa-solid fa-xmark"></i>
            </button>
        </div>
    </div>

    <button type="button" w-on="click:addRow('{{ $field->name }}')" class="mt-3 rounded-md border border-dashed border-[#c3cddb] px-3 py-1.5 text-sm text-[#52606d] transition hover:border-[#2d7ff9] hover:text-[#2d7ff9]">
        <i class="fa-solid fa-plus mr-1"></i>{{ __('admin::ui.common.add') }}
    </button>

    @if($field->help)
        <p class="mt-1 text-xs text-[#8795a8]">{{ $field->help }}</p>
    @endif
    @if($field->errorPath)
        <p w-for="m in {{ $field->errorPath }}" class="mt-1 text-xs text-red-600">@{{ m }}</p>
    @endif
</div>
