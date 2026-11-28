@extends('layouts.app')
@section('title', 'Ubah Pelanggan')
@section('content')
@include('pages.sales.customers._form', ['action' => route('web.sales.customers.update', $row['id']), 'method' => 'PUT', 'isEdit' => true])
@endsection
