<div class="mb-5">
    <label class="inline-flex cursor-pointer items-center gap-2 text-sm font-medium text-[#52606d]">
        <input type="hidden" name="{{ $field->inputName }}" value="0">
        <input type="checkbox" name="{{ $field->inputName }}" value="1" w-bind="{{ $field->path }}" @if($field->readonly) disabled @endif
               class="h-4 w-4 rounded border-[#d5dbe5] text-[#2d7ff9]">
        {{ $field->label }}
    </label>
    @if($field->help)
        <p class="mt-1 text-xs text-[#8795a8]">{{ $field->help }}</p>
    @endif
</div>
