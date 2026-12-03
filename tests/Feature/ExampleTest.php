<?php

it('menampilkan halaman landing pada root', function () {
    $this->get('/')->assertOk();
});
