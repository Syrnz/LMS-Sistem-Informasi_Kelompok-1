@php
    $editing = $user !== null;
    $profileType = $editing ? ($user->student ? 'student' : ($user->lecturer ? 'lecturer' : 'none')) : old('profile_type', 'student');
    $profile = $editing ? ($user->student ?? $user->lecturer) : null;
    $selectedRoles = old('roles', $editing ? $user->getRoleNames()->all() : []);
    $selectedScope = old('scope_study_program_ids', $editing ? $user->studyPrograms->pluck('id')->all() : []);
    $card = 'rounded-2xl border border-gray-200 bg-white p-5 dark:border-gray-800 dark:bg-white/3 md:p-6';
    $checkbox = 'text-brand-500 focus:ring-brand-500/20 size-4 rounded border-gray-300 dark:border-gray-700';
@endphp

<form method="POST" action="{{ $editing ? route('admin.users.update', $user) : route('admin.users.store') }}"
    x-data="{ profileType: '{{ $profileType }}' }" class="space-y-6">
    @csrf
    @if ($editing)
        @method('PUT')
    @endif

    <div class="{{ $card }}">
        <h3 class="mb-4 text-base font-semibold text-gray-800 dark:text-white/90">Akun</h3>
        <div class="grid grid-cols-1 gap-5 md:grid-cols-2">
            <x-form.input label="Nama lengkap" name="name" :value="$user?->name" :required="true" />
            <x-form.input label="Email kampus" name="email" type="email" :value="$user?->email" :required="true"
                placeholder="nama@trunojoyo.ac.id" hint="Hanya domain kampus yang diizinkan." />
        </div>

        <div class="mt-5">
            <span class="mb-2 block text-sm font-medium text-gray-700 dark:text-gray-400">Role<span class="text-error-500">*</span></span>
            <div class="flex flex-wrap gap-x-6 gap-y-2">
                @foreach ($assignableRoles as $role)
                    <label class="flex items-center gap-2 text-sm text-gray-700 dark:text-gray-300">
                        <input type="checkbox" name="roles[]" value="{{ $role->value }}" class="{{ $checkbox }}"
                            @checked(in_array($role->value, $selectedRoles, true)) />
                        {{ $role->label() }}
                    </label>
                @endforeach
            </div>
            @error('roles') <p class="text-error-500 mt-1.5 text-xs">{{ $message }}</p> @enderror
            @error('roles.*') <p class="text-error-500 mt-1.5 text-xs">{{ $message }}</p> @enderror
        </div>

        <div class="mt-5">
            <input type="hidden" name="is_active" value="0" />
            <label class="flex items-center gap-2 text-sm text-gray-700 dark:text-gray-300">
                <input type="checkbox" name="is_active" value="1" class="{{ $checkbox }}"
                    @checked(old('is_active', $editing ? $user->is_active : true)) />
                Akun aktif
            </label>
            @error('is_active') <p class="text-error-500 mt-1.5 text-xs">{{ $message }}</p> @enderror
        </div>
    </div>

    <div class="{{ $card }}">
        <h3 class="mb-4 text-base font-semibold text-gray-800 dark:text-white/90">Profil akademik</h3>

        @if ($editing)
            <p class="mb-4 text-sm text-gray-500 dark:text-gray-400">
                Jenis profil: <strong>{{ ['student' => 'Mahasiswa', 'lecturer' => 'Dosen', 'none' => 'Tanpa profil (staf/admin)'][$profileType] }}</strong>
                (tidak dapat diubah).
            </p>
        @else
            <div class="mb-5 flex flex-wrap gap-x-6 gap-y-2">
                @foreach (['student' => 'Mahasiswa', 'lecturer' => 'Dosen', 'none' => 'Tanpa profil (staf/admin)'] as $value => $label)
                    @if ($value !== 'none' || $isSuperAdmin)
                        <label class="flex items-center gap-2 text-sm text-gray-700 dark:text-gray-300">
                            <input type="radio" name="profile_type" value="{{ $value }}" x-model="profileType" class="{{ $checkbox }}" />
                            {{ $label }}
                        </label>
                    @endif
                @endforeach
            </div>
            @error('profile_type') <p class="text-error-500 -mt-3 mb-4 text-xs">{{ $message }}</p> @enderror
        @endif

        @if (! $editing || $profileType !== 'none')
        <div x-show="profileType !== 'none'" class="grid grid-cols-1 gap-5 md:grid-cols-2">
            <x-form.select label="Program studi" name="study_program_id" :required="true">
                <option value="">— pilih prodi —</option>
                @foreach ($programs as $program)
                    <option value="{{ $program->id }}" @selected(old('study_program_id', $profile?->study_program_id) === $program->id)>
                        {{ $program->code }} — {{ $program->name }}
                    </option>
                @endforeach
            </x-form.select>

            <template x-if="profileType === 'student'">
                <div class="contents">
                    @if (! $editing || $user->student)
                        <x-form.input label="NIM" name="nim" :value="$profile?->nim" :required="true" />
                        <x-form.input label="Tahun masuk" name="entry_year" type="number" :value="$profile?->entry_year" :required="true" placeholder="2024" />
                    @endif
                </div>
            </template>
            <template x-if="profileType === 'lecturer'">
                <div class="contents">
                    @if (! $editing || $user->lecturer)
                        <x-form.input label="NIDN" name="nidn" :value="$profile?->nidn" :required="true" />
                        <x-form.input label="Jabatan akademik" name="academic_rank" :value="$profile?->academic_rank" placeholder="Lektor, Asisten Ahli, ..." />
                    @endif
                </div>
            </template>

            <x-form.input label="Nomor telepon" name="phone" :value="$profile?->phone" />

            <x-form.select label="Status profil" name="profile_status">
                @php $statusNow = old('profile_status', $profile?->status ?? 'active'); @endphp
                <option value="active" @selected($statusNow === 'active')>Aktif</option>
                <option value="inactive" @selected($statusNow === 'inactive')>Nonaktif</option>
                <template x-if="profileType === 'student'">
                    <optgroup label="Khusus mahasiswa">
                        <option value="graduated" @selected($statusNow === 'graduated')>Lulus</option>
                        <option value="dropped" @selected($statusNow === 'dropped')>Keluar/DO</option>
                    </optgroup>
                </template>
            </x-form.select>
        </div>
        @endif
        <p @if ($editing) @else x-show="profileType === 'none'" @endif class="text-sm text-gray-500 dark:text-gray-400 @if ($editing && $profileType !== 'none') hidden @endif">Akun staf/admin tidak memiliki profil mahasiswa atau dosen.</p>
    </div>

    @if ($isSuperAdmin)
        <div class="{{ $card }}">
            <h3 class="mb-1 text-base font-semibold text-gray-800 dark:text-white/90">Cakupan prodi</h3>
            <p class="mb-4 text-sm text-gray-500 dark:text-gray-400">Wajib untuk Admin Prodi dan Kaprodi: prodi yang boleh dikelola. Super Admin tidak memerlukannya.</p>
            <div class="flex flex-wrap gap-x-6 gap-y-2">
                @forelse ($programs as $program)
                    <label class="flex items-center gap-2 text-sm text-gray-700 dark:text-gray-300">
                        <input type="checkbox" name="scope_study_program_ids[]" value="{{ $program->id }}" class="{{ $checkbox }}"
                            @checked(in_array($program->id, $selectedScope, true)) />
                        {{ $program->code }} — {{ $program->name }}
                    </label>
                @empty
                    <span class="text-sm text-gray-500">Belum ada prodi. Tambahkan lewat tinker/seeder (CRUD prodi ada di Fase 3).</span>
                @endforelse
            </div>
            @error('scope_study_program_ids') <p class="text-error-500 mt-1.5 text-xs">{{ $message }}</p> @enderror
        </div>
    @endif

    @unless ($editing)
        <p class="text-sm text-gray-500 dark:text-gray-400">
            Kata sandi sementara dibuat otomatis dan ditampilkan satu kali setelah akun disimpan. Pengguna wajib menggantinya saat login pertama.
        </p>
    @endunless

    <div class="flex items-center gap-3">
        <button class="bg-brand-500 shadow-theme-xs hover:bg-brand-600 rounded-lg px-5 py-3 text-sm font-medium text-white transition">
            {{ $editing ? 'Simpan perubahan' : 'Buat akun' }}
        </button>
        <a href="{{ route('admin.users.index') }}" class="rounded-lg px-5 py-3 text-sm font-medium text-gray-700 hover:bg-gray-100 dark:text-gray-300 dark:hover:bg-white/5">Batal</a>
    </div>
</form>
