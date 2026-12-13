@extends('layouts.fullscreen-layout')

@section('content')
    @include('errors._page', [
        'code' => '503',
        'title' => 'Layanan Tidak Tersedia',
        'message' => 'Layanan sedang tidak tersedia. Silakan coba lagi nanti.',
        'showLogin' => false,
    ])
@endsection
