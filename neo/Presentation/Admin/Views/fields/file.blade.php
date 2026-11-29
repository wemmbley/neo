<div class="mb-5">
    <label class="mb-1 block text-sm font-medium text-[#52606d]">{{ $field->label }}@if($field->isRequired()) <span class="text-red-500">*</span>@endif</label>
    <div w-if="{{ $field->path }}" class="mb-2 flex items-center gap-3 rounded-md border border-[#e5e9f0] bg-[#f9fafc] p-2 text-sm">
        @if($field instanceof \Neo\Presentation\Admin\Fields\Image)
            <img w-src="{{ $field->path }}.url" alt="" class="h-14 w-14 rounded object-cover">
        @endif
        <a href="@{{ {{ $field->path }}.url }}" target="_blank" rel="noopener" class="min-w-0 flex-1 truncate text-[#2d7ff9] hover:underline">@{{ {{ $field->path }}.name }}</a>
        <label class="flex items-center gap-1 text-xs text-[#52606d]"><input type="checkbox" name="{{ $field->name }}__remove" value="1"> удалить</label>
    </div>
    <{{ $tag }} name="{{ $field->name }}"></{{ $tag }}>
    @if($field->help)
        <p class="mt-1 text-xs text-[#8795a8]">{{ $field->help }}</p>
    @endif
    @if($field->errorPath)
        <p w-for="m in {{ $field->errorPath }}" class="mt-1 text-xs text-red-600">@{{ m }}</p>
    @endif
</div>
