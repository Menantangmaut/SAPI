@component('layouts.dashboard', ['title' => 'Edit Pegawai', 'roleLabel' => 'Administrator', 'dashboardRoute' => route('admin.dashboard')])
    <div class="mb-6"><p class="text-sm text-slate-500"><a href="{{ route('admin.dashboard') }}">Dashboard</a> / <a href="{{ route('admin.employees.index') }}">Pegawai</a> / Edit</p><h2 class="mt-2 text-2xl font-semibold">Edit data pegawai</h2><p class="mt-1 text-sm text-slate-500">{{ $employee->name }}</p></div>
    @include('admin.employees.form', ['employee' => $employee, 'isEdit' => true])
@endcomponent
