{{-- Judul halaman: kirim variabel $title dari route/controller, mis. view('...', ['title' => 'Dashboard']) --}}
<title>{{ ($title ?? 'Dashboard') . ' | ' . config('app.name') }}</title>
<link rel="icon" href="/favicon.ico">
