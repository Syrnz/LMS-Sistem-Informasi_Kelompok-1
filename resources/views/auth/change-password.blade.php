@extends('layouts.auth-card')

@section('heading', 'Ganti kata sandi')
@section('subheading')
    @if (auth()->user()->must_change_password)
        Demi keamanan, ganti kata sandi sementara Anda sebelum melanjutkan.
    @else
        Masukkan kata sandi saat ini dan kata sandi baru Anda.
    @endif
@endsection

@section('card')
    <form method="POST" action="{{ route('password.change.update') }}" class="space-y-5">
        @csrf
        @method('PUT')
        <x-auth.field label="Kata sandi saat ini" name="current_password" type="password" autocomplete="current-password" :autofocus="true" />
        <x-auth.field label="Kata sandi baru" name="password" type="password" autocomplete="new-password" />
        <x-auth.field label="Ulangi kata sandi baru" name="password_confirmation" type="password" autocomplete="new-password" />
        <button class="bg-brand-500 shadow-theme-xs hover:bg-brand-600 flex w-full items-center justify-center rounded-lg px-4 py-3 text-sm font-medium text-white transition">Simpan kata sandi</button>
    </form>
    <form method="POST" action="{{ route('logout') }}" class="mt-4 text-center">
        @csrf
        <button class="text-sm text-gray-500 hover:text-gray-700 dark:text-gray-400">Keluar</button>
    </form>
@endsection
