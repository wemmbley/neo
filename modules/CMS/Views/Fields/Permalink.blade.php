<div class="mb-5" data-cms-slug data-source="{{ $field->source }}">
    <label class="mb-1 block text-sm font-medium text-[#52606d]">{{ $field->label }}@if($field->isRequired()) <span class="text-red-500">*</span>@endif</label>
    <div class="flex items-center gap-2">
        <span class="shrink-0 text-sm text-[#8795a8]">{{ $field->prefix }}</span>
        <input type="text" name="{{ $field->inputName }}" w-bind="{{ $field->path }}" readonly data-cms-slug-input placeholder="{{ $field->placeholder }}"
               class="min-w-0 flex-1 rounded-md border border-[#d5dbe5] bg-[#f5f7fa] px-3 py-2 text-sm text-[#52606d] outline-none transition focus:border-[#2d7ff9] focus:bg-white focus:ring-2 focus:ring-[#2d7ff9]/20">
        <button type="button" data-cms-slug-edit title="{{ __('cms::cms.permalink.edit') }}" class="shrink-0 rounded-md border border-[#d5dbe5] bg-white px-2.5 py-2 text-xs text-[#52606d] hover:bg-[#f5f7fa]">
            <i class="fa-solid fa-pen"></i>
        </button>
    </div>
    <p class="mt-1 text-xs text-[#8795a8]">{{ $field->help ?: __('cms::cms.permalink.help') }}</p>
    @if($field->errorPath)
        <p w-for="m in {{ $field->errorPath }}" class="mt-1 text-xs text-red-600">@{{ m }}</p>
    @endif
</div>
