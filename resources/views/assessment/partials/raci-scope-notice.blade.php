@if(!empty($isRaciScoped))
    <div class="alert alert-info border-0 shadow-sm small">
        <i class="fas fa-user-tag me-2"></i>Hanya activity dari practice yang memuat RACI role COBIT anda yang ditampilkan. Nilai capability tetap dihitung dari seluruh activity.
        <a href="{{ route('cobit-roles.index') }}" class="alert-link ms-1">Lihat role saya</a>
    </div>
@endif
