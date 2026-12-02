<div class="mb-5">
    <label class="mb-1 block text-sm font-medium text-[#52606d]">{{ $field->label }}@if($field->isRequired()) <span class="text-red-500">*</span>@endif</label>
    <div class="flex items-center gap-3">
        <input type="color" name="{{ $field->inputName }}" w-bind="{{ $field->path }}" class="h-10 w-16 cursor-pointer rounded border border-[#d5dbe5] bg-white p-1">
        <span class="font-mono text-sm text-[#52606d]">@{{ {{ $field->path }} }}</span>
    </div>
    @if($field->help)
        <p class="mt-1 text-xs text-[#8795a8]">{{ $field->help }}</p>
    @endif
    @if($field->errorPath)
        <p w-for="m in {{ $field->errorPath }}" class="mt-1 text-xs text-red-600">@{{ m }}</p>
    @endif
</div>
