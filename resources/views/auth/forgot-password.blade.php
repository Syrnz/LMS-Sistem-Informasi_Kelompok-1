@extends('layouts.auth-card')

@section('heading', 'Lupa kata sandi')
@section('subheading', 'Masukkan email kampus Anda. Kami kirim tautan untuk mengatur ulang kata sandi.')

@section('card')
    <form method="POST" action="{{ route('password.email') }}" class="space-y-5">
        @csrf
        <x-auth.field label="Email" name="email" type="email" :value="old('email')" autocomplete="username" placeholder="nama@kampus.ac.id" :autofocus="true" />
        <button class="bg-brand-500 shadow-theme-xs hover:bg-brand-600 flex w-full items-center justify-center rounded-lg px-4 py-3 text-sm font-medium text-white transition">Kirim tautan</button>
    </form>
@endsection
