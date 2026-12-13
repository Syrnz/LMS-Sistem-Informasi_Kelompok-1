@extends('layouts.fullscreen-layout')

@section('content')
    @include('errors._page', [
        'code' => '404',
        'title' => 'Halaman Tidak Ditemukan',
        'message' => 'Halaman yang Anda cari tidak ditemukan.',
        'showLogin' => false,
    ])
@endsection
