@extends('layouts.app')
@section('title', 'Penomoran')
@section('content')
<div class="head"><h2>Penomoran dokumen</h2></div>
<x-table>
    <x-slot:head>
        <tr><th>Dokumen</th><th>Prefix</th><th>Format</th><th>Reset</th><th>Nomor berikut</th><th class="r">Aksi</th></tr>
    </x-slot:head>
    @foreach ($rows as $r)
        <tr>
            <td><b>{{ $r['label'] }}</b></td>
            <td>{{ $r['prefix'] }}</td>
            <td><code>{{ $r['format'] }}</code></td>
            <td>{{ $resetLabels[$r['reset']] ?? $r['reset'] }}</td>
            <td>{{ $r['contoh_berikut'] }}</td>
            <td class="r">
                @if ($canUpdate)
                    <a href="{{ route('web.accounting.numbering.edit', $r['doc_type']) }}" class="btn btn-sm">Ubah</a>
                @endif
            </td>
        </tr>
    @endforeach
</x-table>
@endsection
