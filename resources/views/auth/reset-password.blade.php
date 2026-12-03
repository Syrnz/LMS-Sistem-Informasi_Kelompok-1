@extends('layouts.auth-card')

@section('heading', 'Atur ulang kata sandi')
@section('subheading', 'Minimal 8 karakter, memuat huruf besar, huruf kecil, dan angka.')

@section('card')
    <form method="POST" action="{{ route('password.update') }}" class="space-y-5">
        @csrf
        <input type="hidden" name="token" value="{{ $token }}">
        <x-auth.field label="Email" name="email" type="email" :value="old('email', $email)" autocomplete="username" />
        <x-auth.field label="Kata sandi baru" name="password" type="password" autocomplete="new-password" :autofocus="true" />
        <x-auth.field label="Ulangi kata sandi baru" name="password_confirmation" type="password" autocomplete="new-password" />
        <button class="bg-brand-500 shadow-theme-xs hover:bg-brand-600 flex w-full items-center justify-center rounded-lg px-4 py-3 text-sm font-medium text-white transition">Simpan kata sandi</button>
    </form>
@endsection
