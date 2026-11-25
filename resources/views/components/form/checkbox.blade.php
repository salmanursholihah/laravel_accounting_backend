@props(['name', 'label', 'checked' => false])
<div class="field">
    {{-- hidden 0 agar kotak yang tidak dicentang tetap terkirim sebagai nilai 0 --}}
    <input type="hidden" name="{{ $name }}" value="0">
    <label class="check">
        <input type="checkbox" name="{{ $name }}" value="1" @checked((bool) old($name, $checked))>
        {{ $label }}
    </label>
    @error($name)
        <p class="err">{{ $message }}</p>
    @enderror
</div>
