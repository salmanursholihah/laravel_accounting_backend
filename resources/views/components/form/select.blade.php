@props(['name', 'label', 'options' => [], 'value' => null, 'placeholder' => null, 'hint' => null])
{{-- $options: [nilai => teks]. $placeholder: teks opsi kosong (null = tanpa opsi kosong). --}}
<div class="field">
    <label class="label" for="{{ $name }}">{{ $label }}</label>
    <select id="{{ $name }}" name="{{ $name }}" {{ $attributes->class(['input', 'is-invalid' => $errors->has($name)]) }}>
        @if ($placeholder !== null)
            <option value="">{{ $placeholder }}</option>
        @endif
        @foreach ($options as $k => $text)
            <option value="{{ $k }}" @selected((string) old($name, $value) === (string) $k)>{{ $text }}</option>
        @endforeach
    </select>
    @if ($hint)
        <p class="hint">{{ $hint }}</p>
    @endif
    @error($name)
        <p class="err">{{ $message }}</p>
    @enderror
</div>
