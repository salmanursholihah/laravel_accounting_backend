@extends('layouts.app')
@section('title', 'Ubah Pemasok')
@section('content')
@include('pages.purchasing.suppliers._form', ['action' => route('web.purchasing.suppliers.update', $row['id']), 'method' => 'PUT', 'isEdit' => true])
@endsection
