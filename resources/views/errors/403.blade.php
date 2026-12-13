@extends('layouts.fullscreen-layout')

@section('content')
    @include('errors._page', [
        'code' => '403',
        'title' => 'Akses Ditolak',
        'message' => 'Anda tidak memiliki akses ke halaman ini.',
        'showLogin' => false,
    ])
@endsection
