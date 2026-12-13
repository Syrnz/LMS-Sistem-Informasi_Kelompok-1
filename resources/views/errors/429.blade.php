@extends('layouts.fullscreen-layout')

@section('content')
    @include('errors._page', [
        'code' => '429',
        'title' => 'Terlalu Banyak Permintaan',
        'message' => 'Terlalu banyak permintaan. Coba lagi beberapa saat lagi.',
        'showLogin' => false,
    ])
@endsection
