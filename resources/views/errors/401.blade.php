@extends('layouts.fullscreen-layout')

@section('content')
    @include('errors._page', [
        'code' => '401',
        'title' => 'Perlu Masuk',
        'message' => 'Anda perlu masuk terlebih dahulu untuk membuka halaman ini.',
        'showLogin' => true,
    ])
@endsection
