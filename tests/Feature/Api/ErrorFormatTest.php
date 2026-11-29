<?php

it('menolak /me tanpa login dengan 401 JSON', function () {
    $this->getJson('/api/v1/me')
        ->assertUnauthorized()
        ->assertJsonStructure(['message']);
});

it('endpoint API tidak dikenal mengembalikan 404 JSON', function () {
    $this->getJson('/api/v1/tidak-ada')
        ->assertNotFound()
        ->assertJsonPath('message', 'Data atau endpoint tidak ditemukan.');
});

it('404 API tetap JSON walau tanpa header Accept', function () {
    $this->get('/api/v1/tidak-ada')
        ->assertNotFound()
        ->assertHeader('Content-Type', 'application/json');
});
