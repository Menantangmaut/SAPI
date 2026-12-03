@component('layouts.dashboard', ['title' => 'Tambah Pegawai', 'roleLabel' => 'Administrator', 'dashboardRoute' => route('admin.dashboard')])
    <div class="mb-6"><p class="text-sm text-slate-500"><a href="{{ route('admin.dashboard') }}">Dashboard</a> / <a href="{{ route('admin.employees.index') }}">Pegawai</a> / Tambah</p><h2 class="mt-2 text-2xl font-semibold">Tambah pegawai</h2></div>
    @include('admin.employees.form', ['employee' => null, 'isEdit' => false])
@endcomponent
