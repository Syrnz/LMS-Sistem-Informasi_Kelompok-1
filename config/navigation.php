<?php

/*
|--------------------------------------------------------------------------
| Menu sidebar dashboard
|--------------------------------------------------------------------------
| - 'icon'        : nama ikon di App\Helpers\MenuHelper::getIconSvg()
|                   (dashboard, calendar, user-profile, task, forms, tables,
|                    pages, charts, chat, email, layout, ui-elements, ...)
| - 'path'        : URL path halaman
| - 'roles'       : item tampil jika user punya salah satu role (Spatie)
| - 'permissions' : item tampil jika user punya salah satu permission
| - tanpa roles & permissions = tampil untuk semua user yang sudah login
|
| Sebelum Spatie dipasang, hanya item tanpa batasan (Dashboard) yang tampil.
| Menu yang disembunyikan BUKAN pengaman; backend tetap wajib memakai
| middleware + Policy.
*/

return [
    'groups' => [
        [
            'title' => 'Menu Utama',
            'items' => [
                [
                    'icon' => 'dashboard',
                    'name' => 'Dashboard',
                    'path' => '/dashboard',
                ],
                [
                    'icon' => 'layout',
                    'name' => 'Kelas Saya',
                    'path' => '/kelas-saya',
                    'roles' => ['dosen', 'mahasiswa'],
                ],
                [
                    'icon' => 'task',
                    'name' => 'Tugas',
                    'path' => '/tugas',
                    'roles' => ['dosen', 'mahasiswa'],
                ],
                [
                    'icon' => 'forms',
                    'name' => 'Kuis',
                    'path' => '/kuis',
                    'roles' => ['dosen', 'mahasiswa', 'admin_prodi', 'super_admin'],
                ],
                [
                    'icon' => 'calendar',
                    'name' => 'Presensi',
                    'path' => '/presensi',
                    'roles' => ['dosen', 'mahasiswa'],
                ],
                [
                    'icon' => 'tables',
                    'name' => 'Nilai',
                    'path' => '/nilai',
                    'roles' => ['dosen', 'mahasiswa'],
                ],
                [
                    'icon' => 'chat',
                    'name' => 'Diskusi',
                    'path' => '/diskusi',
                    'roles' => ['dosen', 'mahasiswa'],
                ],
            ],
        ],
        [
            'title' => 'Informasi Prodi',
            'items' => [
                [
                    'icon' => 'email',
                    'name' => 'Pengumuman',
                    'path' => '/pengumuman',
                ],
                [
                    'icon' => 'calendar',
                    'name' => 'Kegiatan',
                    'path' => '/kegiatan',
                ],
            ],
        ],
        [
            'title' => 'Administrasi',
            'items' => [
                [
                    'icon' => 'user-profile',
                    'name' => 'Pengguna',
                    'permissions' => ['manage users'],
                    'subItems' => [
                        ['name' => 'Akun Pengguna', 'path' => '/admin/pengguna'],
                        ['name' => 'Mahasiswa',     'path' => '/admin/mahasiswa'],
                        ['name' => 'Dosen',         'path' => '/admin/dosen'],
                    ],
                ],
                [
                    'icon' => 'tables',
                    'name' => 'Program Studi',
                    'path' => '/admin/prodi',
                    'permissions' => ['manage study programs'],
                ],
                [
                    'icon' => 'tables',
                    'name' => 'Skala Nilai',
                    'path' => '/admin/skala-nilai',
                    'permissions' => ['manage study programs'],
                ],
                [
                    'icon' => 'pages',
                    'name' => 'Akademik',
                    'permissions' => ['manage academic data'],
                    'subItems' => [
                        ['name' => 'Tahun Akademik', 'path' => '/admin/tahun-akademik'],
                        ['name' => 'Semester', 'path' => '/admin/semester'],
                        ['name' => 'Mata Kuliah', 'path' => '/admin/mata-kuliah'],
                        ['name' => 'Kelas Perkuliahan', 'path' => '/admin/kelas'],
                        ['name' => 'Impor CSV', 'path' => '/admin/pengguna/impor'],
                    ],
                ],
                [
                    'icon' => 'email',
                    'name' => 'Kelola Pengumuman',
                    'path' => '/admin/pengumuman',
                    'permissions' => ['manage announcements'],
                ],
                [
                    'icon' => 'calendar',
                    'name' => 'Kelola Kegiatan',
                    'path' => '/admin/kegiatan',
                    'permissions' => ['manage events'],
                ],
                [
                    'icon' => 'charts',
                    'name' => 'Laporan',
                    'path' => '/laporan',
                    'permissions' => ['view academic reports'],
                ],
            ],
        ],
    ],
];
