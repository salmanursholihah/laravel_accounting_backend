@extends('layouts.app')
@section('title', 'Ubah Syarat Pembayaran')
@section('content')
@include('pages.accounting.payment-terms._form', ['term' => $term, 'action' => route('web.accounting.payment-terms.update', $term->id), 'method' => 'PUT', 'isEdit' => true])
@endsection
