<div class="card shadow-sm border-0">
    <div class="card-header bg-white py-3">
        <h6 class="mb-0 fw-bold text-primary"><i class="fas fa-users-cog me-2"></i>Role ({{ $roles->count() }})</h6>
    </div>
    <div class="list-group list-group-flush" style="max-height: 70vh; overflow-y: auto;">
        @foreach($roles->groupBy(fn ($role) => $role->stakeholderGroup()?->value ?? 'Lainnya') as $groupName => $groupRoles)
            <div class="list-group-item bg-light small fw-semibold text-secondary text-uppercase py-1">{{ $groupName }}</div>
            @foreach($groupRoles as $role)
                @php($isSelected = $selectedRole && (int) $selectedRole->role_id === (int) $role->role_id)
                <a href="{{ route('cobit-roles.index', ['role_id' => $role->role_id]) }}"
                   class="list-group-item list-group-item-action d-flex justify-content-between align-items-center {{ $isSelected ? 'active' : '' }}">
                    <span>{{ $role->displayName() }}</span>
                    @if(in_array((int) $role->role_id, $ownRoleIds, true))
                        <span class="badge rounded-pill {{ $isSelected ? 'bg-light text-primary' : 'bg-success' }}">Role saya</span>
                    @endif
                </a>
            @endforeach
        @endforeach
    </div>
</div>
