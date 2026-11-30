@extends('layouts.app')

@section('content')
    <div>
        <x-common.page-breadcrumb pageTitle="Tambah Pengguna" />
        @include('admin.users._form')
    </div>
@endsection
