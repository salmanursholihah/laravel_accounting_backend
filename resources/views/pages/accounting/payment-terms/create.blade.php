@extends('layouts.app')
@section('title', 'Tambah Syarat Pembayaran')
@section('content')
@include('pages.accounting.payment-terms._form', ['term' => $term, 'action' => route('web.accounting.payment-terms.store'), 'method' => 'POST', 'isEdit' => false])
@endsection
