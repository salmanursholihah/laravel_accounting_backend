@props(['name', 'label', 'value' => null, 'hint' => null])
<div class="field">
    <label class="label" for="{{ $name }}">{{ $label }}</label>
    <textarea id="{{ $name }}" name="{{ $name }}" rows="3" {{ $attributes->class(['input', 'is-invalid' => $errors->has($name)]) }}>{{ old($name, $value) }}</textarea>
    @if ($hint)
        <p class="hint">{{ $hint }}</p>
    @endif
    @error($name)
        <p class="err">{{ $message }}</p>
    @enderror
</div>
