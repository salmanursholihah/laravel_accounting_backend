@props(['tone' => 'off'])
<span {{ $attributes->class(['badge', 'badge-ok' => $tone === 'ok', 'badge-off' => $tone === 'off']) }}>{{ $slot }}</span>
