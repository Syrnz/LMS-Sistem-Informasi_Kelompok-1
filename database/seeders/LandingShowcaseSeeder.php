<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class LandingShowcaseSeeder extends Seeder
{
    public function run(): void
    {
        $now = Carbon::now();

        if (Schema::hasTable('events')) {
            $eventColumns = Schema::getColumnListing('events');

            $eventsData = [
                [
                    'title' => 'Seminar Nasional: Transformasi Digital & Tata Kelola Sistem Informasi Berkelanjutan',
                    'event_type' => 'seminar',
                    'location' => 'Auditorium Kampus & Hybrid Zoom',
                    'start_at' => $now->copy()->addDays(7)->setTime(9, 0),
                    'end_at' => $now->copy()->addDays(7)->setTime(12, 0),
                    'status' => 'published',
                    'description' => 'Membahas penerapan sistem informasi modern, tata kelola data, dan analisis kebutuhan bisnis di era transformasi digital bersama praktisi industri dan akademisi Sistem Informasi.',
                ],
                [
                    'title' => 'Workshop Praktis: Perancangan Basis Data & Pengembangan Aplikasi Web Modern',
                    'event_type' => 'workshop',
                    'location' => 'Lab Komputer & Sistem Informasi',
                    'start_at' => $now->copy()->addDays(14)->setTime(13, 0),
                    'end_at' => $now->copy()->addDays(14)->setTime(16, 0),
                    'status' => 'published',
                    'description' => 'Sesi praktik langsung mulai dari pemodelan relasi data, perancangan alur sistem, hingga implementasi aplikasi web yang terstruktur untuk mendukung proyek kuliah dan tugas akhir.',
                ],
                [
                    'title' => 'Seminar & Bedah Riset: Pemanfaatan Sistem Informasi untuk UMKM & Potensi Daerah',
                    'event_type' => 'seminar',
                    'location' => 'Ruang Seminar Fakultas',
                    'start_at' => $now->copy()->addDays(21)->setTime(10, 0),
                    'end_at' => $now->copy()->addDays(21)->setTime(12, 30),
                    'status' => 'published',
                    'description' => 'Diskusi interaktif mengenai perancangan sistem pendukung keputusan, katalog digital, dan pengelolaan informasi berbasis kebutuhan masyarakat serta pelaku usaha lokal.',
                ],
                [
                    'title' => 'Sharing Session Alumni: Jalur Karier System Analyst, UI/UX & Web Developer',
                    'event_type' => 'event',
                    'location' => 'Aula Kampus & Daring',
                    'start_at' => $now->copy()->addDays(28)->setTime(13, 30),
                    'end_at' => $now->copy()->addDays(28)->setTime(15, 30),
                    'status' => 'published',
                    'description' => 'Berbagi pengalaman nyata alumni Sistem Informasi dalam menyusun portofolio, menghadapi rekrutmen industri teknologi, serta menyelaraskan kompetensi akademik dengan kebutuhan kerja.',
                ],
            ];

            foreach ($eventsData as $row) {
                $payload = [];
                foreach ($row as $key => $val) {
                    if (in_array($key, $eventColumns, true)) {
                        $payload[$key] = $val;
                    }
                }

                if (in_array('created_at', $eventColumns, true)) {
                    $payload['created_at'] = $now;
                }
                if (in_array('updated_at', $eventColumns, true)) {
                    $payload['updated_at'] = $now;
                }

                if (isset($payload['title'])) {
                    DB::table('events')->updateOrInsert(
                        ['title' => $payload['title']],
                        $payload
                    );
                }
            }
        }

        if (Schema::hasTable('announcements')) {
            $announcementColumns = Schema::getColumnListing('announcements');

            $announcementsData = [
                [
                    'title' => 'Pendaftaran Peserta Seminar & Workshop Semester Berjalan Dibuka',
                    'scope' => 'program',
                    'status' => 'published',
                    'is_pinned' => 1,
                    'published_at' => $now->copy()->subDays(1),
                    'content' => 'Diberitahukan kepada seluruh mahasiswa Program Studi Sistem Informasi bahwa pendaftaran kegiatan seminar dan workshop akademik telah dibuka. Peserta yang memenuhi syarat kehadiran akan memperoleh e-sertifikat kegiatan.',
                ],
                [
                    'title' => 'Sosialisasi Pengisian KRS & Perwalian Akademik Mahasiswa Sistem Informasi',
                    'scope' => 'program',
                    'status' => 'published',
                    'is_pinned' => 0,
                    'published_at' => $now->copy()->subDays(3),
                    'content' => 'Mahasiswa diimbau memperhatikan jadwal perwalian bersama dosen wali masing-masing serta memastikan tidak ada bentrok jadwal mata kuliah wajib maupun praktikum sebelum masa pengisian KRS berakhir.',
                ],
                [
                    'title' => 'Panduan Penyusunan Proposal & Seminar Hasil Tugas Akhir / Skripsi',
                    'scope' => 'program',
                    'status' => 'published',
                    'is_pinned' => 0,
                    'published_at' => $now->copy()->subDays(5),
                    'content' => 'Informasi terbaru terkait alur administrasi, kelengkapan berkas, dan jadwal pelaksanaan seminar proposal serta sidang tugas akhir bagi mahasiswa tingkat akhir telah diperbarui.',
                ],
            ];

            foreach ($announcementsData as $row) {
                $payload = [];
                foreach ($row as $key => $val) {
                    if (in_array($key, $announcementColumns, true)) {
                        $payload[$key] = $val;
                    }
                }

                if (in_array('created_at', $announcementColumns, true)) {
                    $payload['created_at'] = $now;
                }
                if (in_array('updated_at', $announcementColumns, true)) {
                    $payload['updated_at'] = $now;
                }

                if (isset($payload['title'])) {
                    DB::table('announcements')->updateOrInsert(
                        ['title' => $payload['title']],
                        $payload
                    );
                }
            }
        }
    }
}
