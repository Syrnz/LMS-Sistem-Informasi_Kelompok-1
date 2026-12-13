@extends('layouts.fullscreen-layout')

@section('content')
    @include('errors._page', [
        'code' => '500',
        'title' => 'Terjadi Kesalahan',
        'message' => 'Terjadi kesalahan pada server. Silakan coba lagi beberapa saat lagi.',
        'showLogin' => false,
    ])
@endsection
