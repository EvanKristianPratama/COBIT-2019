@props([
    'roles',
    'designFactors',
    'gamoCount',
    'selectedRole' => null,
    'showLink' => true,
])

{{-- Compact "Role COBIT anda" card: role chips (switch role), DF access, GAMO count. --}}
<section {{ $attributes->merge(['class' => 'cobit-role-card']) }}>
    <div class="cobit-role-card__row">
        <span class="cobit-role-card__icon"><i class="fas fa-user-tag"></i></span>

        <div class="cobit-role-card__body">
            <div class="cobit-role-card__label">Role COBIT anda</div>
            <div class="cobit-role-card__chips">
                @forelse($roles as $role)
                    @php($isActive = $selectedRole && (int) $selectedRole->role_id === (int) $role->role_id)
                    <a href="{{ route('cobit-roles.index', ['role_id' => $role->role_id]) }}"
                       class="cobit-role-card__chip {{ $isActive ? 'is-active' : '' }}"
                       title="{{ $role->stakeholderGroup()?->value }}">
                        {{ $role->displayName() }}
                    </a>
                @empty
                    <span class="cobit-role-card__empty">Belum di-assign. Hubungi admin.</span>
                @endforelse
            </div>
        </div>

        @if($roles->isNotEmpty())
            <div class="cobit-role-card__meta">
                @if($selectedRole?->stakeholderGroup())
                    <span><i class="fas fa-layer-group"></i>{{ $selectedRole->stakeholderGroup()->value }}</span>
                @endif
                <span><i class="fas fa-tools"></i>{{ $designFactors }}</span>
                <span><i class="fas fa-bullseye"></i>{{ $gamoCount }} GAMO</span>
            </div>
        @endif

        @if($showLink && $roles->isNotEmpty())
            <a href="{{ route('cobit-roles.index') }}" class="cobit-role-card__link">
                Lihat RACI <i class="fas fa-arrow-right"></i>
            </a>
        @endif
    </div>

    @if($selectedRole && $selectedRole->displayDescription() !== '')
        <p class="cobit-role-card__desc">{{ $selectedRole->displayDescription() }}</p>
    @endif
</section>

@once
    @push('styles')
        <style>
            .cobit-role-card { background: #fff; border: 1px solid #e5e7eb; border-radius: 16px; padding: .9rem 1.1rem; }
            .cobit-role-card__row { display: flex; align-items: center; gap: .9rem; flex-wrap: wrap; }
            .cobit-role-card__icon { width: 40px; height: 40px; border-radius: 12px; background: #dbeafe; color: #0f2b5c; display: inline-flex; align-items: center; justify-content: center; flex: 0 0 auto; }
            .cobit-role-card__body { flex: 1 1 240px; min-width: 0; }
            .cobit-role-card__label { font-size: .72rem; font-weight: 700; letter-spacing: .06em; text-transform: uppercase; color: #6b7280; }
            .cobit-role-card__chips { display: flex; flex-wrap: wrap; gap: .4rem; margin-top: .3rem; }
            .cobit-role-card__chip { font-size: .85rem; font-weight: 600; color: #0f2b5c; background: #f1f5f9; border: 1px solid #e2e8f0; border-radius: 999px; padding: .2rem .75rem; text-decoration: none; }
            .cobit-role-card__chip:hover { border-color: #94a3b8; color: #0f2b5c; }
            .cobit-role-card__chip.is-active { background: #0f2b5c; border-color: #0f2b5c; color: #fff; }
            .cobit-role-card__empty { font-size: .85rem; color: #b45309; }
            .cobit-role-card__meta { display: flex; flex-wrap: wrap; gap: .4rem; }
            .cobit-role-card__meta span { font-size: .8rem; color: #334155; background: #f8fafc; border: 1px solid #e5e7eb; border-radius: 8px; padding: .25rem .55rem; white-space: nowrap; }
            .cobit-role-card__meta i { color: #94a3b8; margin-right: .35rem; }
            .cobit-role-card__link { font-size: .85rem; font-weight: 600; color: #0f2b5c; text-decoration: none; white-space: nowrap; }
            .cobit-role-card__link:hover { text-decoration: underline; }
            .cobit-role-card__desc { margin: .75rem 0 0; padding-top: .75rem; border-top: 1px solid #f1f5f9; font-size: .85rem; color: #6b7280; }
        </style>
    @endpush
@endonce
