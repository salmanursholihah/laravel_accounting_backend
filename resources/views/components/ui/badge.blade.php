@props(['tone' => 'off'])
@php
    // Ikon menyertai warna supaya status tidak hanya dibedakan lewat warna (WCAG, Tahap 7).
    $ikon = ['draft' => '◔', 'pending' => '◷', 'posted' => '✓', 'lunas' => '✓✓', 'void' => '✕', 'warn' => '!', 'info' => 'i', 'bad' => '!'][$tone] ?? null;
@endphp
<span {{ $attributes->class(['badge', 'badge-' . $tone]) }}>@if ($ikon)<span aria-hidden="true">{{ $ikon }}&nbsp;</span>@endif{{ $slot }}</span>
