@extends('layouts.app')
@section('title', 'Tambah Pelanggan')
@section('content')
@include('pages.sales.customers._form', ['action' => route('web.sales.customers.store'), 'method' => 'POST', 'isEdit' => false])
@endsection
