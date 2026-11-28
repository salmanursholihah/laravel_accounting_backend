@extends('layouts.app')
@section('title', 'Tambah Pemasok')
@section('content')
@include('pages.purchasing.suppliers._form', ['action' => route('web.purchasing.suppliers.store'), 'method' => 'POST', 'isEdit' => false])
@endsection
