<div class="mb-5">
    <label class="mb-1 block text-sm font-medium text-[#52606d]">{{ $field->label }}@if($field->isRequired()) <span class="text-red-500">*</span>@endif</label>
    <select name="{{ $field->inputName }}" w-bind="{{ $field->path }}" @if($field->readonly) disabled @endif
            class="w-full rounded-md border border-[#d5dbe5] bg-white px-3 py-2 text-sm outline-none transition focus:border-[#2d7ff9] focus:ring-2 focus:ring-[#2d7ff9]/20 disabled:bg-[#f5f7fa] disabled:text-[#8795a8]">
        @foreach($field->choices as $value => $label)
            <option value="{{ $value }}">{{ \Modules\Admin\UI::text((string) $label) }}</option>
        @endforeach
    </select>
    @if($field->help)
        <p class="mt-1 text-xs text-[#8795a8]">{{ $field->help }}</p>
    @endif
    @if($field->errorPath)
        <p w-for="m in {{ $field->errorPath }}" class="mt-1 text-xs text-red-600">@{{ m }}</p>
    @endif
</div>
