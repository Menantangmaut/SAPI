@component('layouts.dashboard', ['title' => 'Password Sementara', 'roleLabel' => 'Administrator', 'dashboardRoute' => route('admin.dashboard')])
    <div class="mx-auto max-w-4xl">
        <div class="mb-6 rounded-2xl border border-amber-300 bg-amber-50 p-5">
            <h2 class="text-xl font-semibold">Password sementara — tampil satu kali</h2>
            <p class="mt-2 text-sm leading-6">{{ isset($isPasswordReset) ? 'Simpan dan sampaikan password sementara ini dengan aman.' : "{$createdCount} akun baru dibuat; {$existingCount} akun yang telah terdaftar dipertahankan." }} Unduh CSV sekarang. Sistem menyimpan salinan terenkripsi sementara selama 10 menit dan menghapusnya setelah unduhan pertama.</p>
        </div>
        <section class="overflow-hidden rounded-2xl border border-slate-200 bg-white">
            <div class="overflow-x-auto"><table class="w-full min-w-[650px] text-left text-sm"><thead class="bg-slate-50 text-xs uppercase text-slate-500"><tr><th class="px-5 py-3">Kode pegawai</th><th class="px-5 py-3">Nama</th><th class="px-5 py-3">Password sementara</th></tr></thead><tbody class="divide-y divide-slate-100">@foreach ($credentials as $credential)<tr><td class="px-5 py-4 font-mono">{{ $credential['employee_number'] }}</td><td class="px-5 py-4">{{ $credential['name'] }}</td><td class="px-5 py-4 font-mono text-xs select-all">{{ $credential['temporary_password'] }}</td></tr>@endforeach</tbody></table></div>
            <div class="flex flex-wrap items-center justify-between gap-3 border-t border-slate-100 p-5">
                <form method="POST" action="{{ route('admin.employee-accounts.credentials.download') }}">@csrf<input type="hidden" name="credential_token" value="{{ $credentialToken }}"><button class="rounded-lg bg-neutral-900 px-4 py-2.5 text-sm font-semibold text-white">Unduh CSV sekali</button></form>
                <a href="{{ route('admin.employee-accounts.index') }}" class="text-sm font-semibold underline">Kembali ke akun pegawai</a>
            </div>
        </section>
    </div>
@endcomponent
