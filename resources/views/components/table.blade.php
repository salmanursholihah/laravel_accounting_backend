{{-- Tabel standar. Pakai: <x-table><x-slot:head><tr><th>..</th></tr></x-slot:head> ...baris <tr>... </x-table> --}}
<div class="card" style="padding:0">
    <div class="tbl-wrap">
        <table class="tbl">
            <thead>{{ $head }}</thead>
            <tbody>{{ $slot }}</tbody>
        </table>
    </div>
</div>
