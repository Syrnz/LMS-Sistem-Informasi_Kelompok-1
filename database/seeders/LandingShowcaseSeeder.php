<?php

namespace Database\Seeders;

use App\Models\Announcement;
use App\Models\AnnouncementCategory;
use App\Models\Event;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;

class LandingShowcaseSeeder extends Seeder
{
    public function run(): void
    {
        $now = Carbon::now('Asia/Jakarta');
        $creator = User::query()
            ->whereHas('roles', fn ($roles) => $roles->where('name', 'super_admin'))
            ->orderBy('created_at')
            ->firstOrFail();

        $categories = collect([
            ['name' => 'Akademik', 'slug' => 'akademik', 'description' => 'Informasi akademik program studi.'],
            ['name' => 'Kegiatan Prodi', 'slug' => 'kegiatan-prodi', 'description' => 'Agenda dan kegiatan program studi.'],
            ['name' => 'Kemahasiswaan', 'slug' => 'kemahasiswaan', 'description' => 'Informasi untuk mahasiswa.'],
        ])->mapWithKeys(function (array $category) {
            $model = AnnouncementCategory::query()->updateOrCreate(
                ['slug' => $category['slug']],
                $category + ['is_active' => true],
            );

            return [$category['slug'] => $model];
        });

        $eventData = [
            [
                'title' => 'Seminar Nasional: Transformasi Digital dan Tata Kelola Sistem Informasi',
                'event_type' => 'seminar',
                'location' => 'Auditorium Universitas Trunojoyo Madura',
                'online_url' => null,
                'start_at' => $now->copy()->addDays(7)->setTime(9, 0),
                'end_at' => $now->copy()->addDays(7)->setTime(12, 0),
                'description' => 'Diskusi bersama akademisi dan praktisi mengenai tata kelola data, transformasi digital, dan pengembangan sistem informasi yang berkelanjutan.',
            ],
            [
                'title' => 'Workshop Perancangan Basis Data dan Aplikasi Web',
                'event_type' => 'workshop',
                'location' => 'Laboratorium Sistem Informasi',
                'online_url' => null,
                'start_at' => $now->copy()->addDays(14)->setTime(13, 0),
                'end_at' => $now->copy()->addDays(14)->setTime(16, 0),
                'description' => 'Praktik pemodelan data relasional dan pengembangan aplikasi web untuk mendukung proyek perkuliahan mahasiswa.',
            ],
            [
                'title' => 'Kuliah Tamu: Analitik Data untuk Pengembangan UMKM Madura',
                'event_type' => 'guest_lecture',
                'location' => 'Ruang Seminar Fakultas',
                'online_url' => null,
                'start_at' => $now->copy()->addDays(21)->setTime(10, 0),
                'end_at' => $now->copy()->addDays(21)->setTime(12, 0),
                'description' => 'Kuliah tamu tentang pemanfaatan analitik dan sistem informasi untuk membantu UMKM mengembangkan layanan serta jangkauan pasar.',
            ],
            [
                'title' => 'Sharing Alumni: Karier System Analyst dan Pengembang Aplikasi',
                'event_type' => 'other',
                'location' => 'Aula Kampus',
                'online_url' => null,
                'start_at' => $now->copy()->addDays(28)->setTime(13, 30),
                'end_at' => $now->copy()->addDays(28)->setTime(15, 30),
                'description' => 'Alumni berbagi pengalaman membangun portofolio, menghadapi rekrutmen, dan menerapkan kompetensi Sistem Informasi di industri.',
            ],
        ];

        collect($eventData)->each(function (array $data) use ($creator, $now) {
            $event = Event::withTrashed()->updateOrCreate(
                ['title' => $data['title']],
                $data + [
                    'organizer' => 'Program Studi Sistem Informasi UTM',
                    'registration_required' => true,
                    'registration_open_at' => $now->copy(),
                    'registration_close_at' => $data['start_at']->copy()->subDay(),
                    'capacity' => 100,
                    'status' => 'published',
                    'created_by' => $creator->id,
                ],
            );
            if ($event->trashed()) {
                $event->restore();
            }
        });

        $announcementData = [
            [
                'title' => 'Pendaftaran Seminar dan Workshop Sistem Informasi Dibuka',
                'category_id' => $categories['kegiatan-prodi']->id,
                'is_pinned' => true,
                'published_at' => $now->copy()->subDay(),
                'content' => 'Pendaftaran seminar dan workshop Program Studi Sistem Informasi telah dibuka. Mahasiswa dapat mengikuti kegiatan sesuai jadwal yang tercantum pada informasi kegiatan.',
            ],
            [
                'title' => 'Informasi Perwalian dan Pengisian KRS Semester Berjalan',
                'category_id' => $categories['akademik']->id,
                'is_pinned' => false,
                'published_at' => $now->copy()->subDays(3),
                'content' => 'Mahasiswa dimohon berkoordinasi dengan dosen wali sebelum mengisi KRS dan memastikan pilihan mata kuliah sesuai rencana studi serta jadwal perkuliahan.',
            ],
            [
                'title' => 'Pembaruan Panduan Seminar Proposal Tugas Akhir',
                'category_id' => $categories['akademik']->id,
                'is_pinned' => false,
                'published_at' => $now->copy()->subDays(5),
                'content' => 'Panduan alur administrasi, kelengkapan dokumen, dan persiapan seminar proposal tugas akhir telah diperbarui. Mahasiswa dapat menghubungi program studi untuk informasi lebih lanjut.',
            ],
            [
                'title' => 'Komunitas Mahasiswa Sistem Informasi Membuka Pendaftaran Anggota',
                'category_id' => $categories['kemahasiswaan']->id,
                'is_pinned' => false,
                'published_at' => $now->copy()->subDays(6),
                'content' => 'Mahasiswa yang berminat mengembangkan kemampuan teknologi dan berkolaborasi dalam kegiatan kemahasiswaan dapat mendaftarkan diri melalui perwakilan komunitas di program studi.',
            ],
        ];

        foreach ($announcementData as $data) {
            $announcement = Announcement::withTrashed()->updateOrCreate(
                ['title' => $data['title']],
                $data + [
                    'course_offering_id' => null,
                    'event_id' => null,
                    'cover_media_file_id' => null,
                    'content' => $data['content'],
                    'scope' => 'program',
                    'status' => 'published',
                    'expires_at' => null,
                    'created_by' => $creator->id,
                    'updated_by' => null,
                ],
            );
            if ($announcement->trashed()) {
                $announcement->restore();
            }
        }
    }
}
