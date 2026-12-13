@extends('layouts.fullscreen-layout')

@section('content')
    @include('errors._page', [
        'code' => '419',
        'title' => 'Sesi Kedaluwarsa',
        'message' => 'Sesi Anda telah berakhir. Silakan masuk kembali untuk melanjutkan.',
        'showLogin' => true,
    ])
@endsection
