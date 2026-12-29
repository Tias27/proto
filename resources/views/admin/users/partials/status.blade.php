@if ($u->is_active)
    <span class="badge text-emerald-700 bg-emerald-50 ring-emerald-200"><x-icon name="check" class="h-3.5 w-3.5" />Aktif</span>
@else
    <span class="badge text-slate-700 bg-slate-100 ring-slate-300"><x-icon name="x-mark" class="h-3.5 w-3.5" />Nonaktif</span>
@endif
@if ($u->must_change_password)<span class="badge text-amber-800 bg-amber-50 ring-amber-200 mt-1">Wajib ganti sandi</span>@endif
