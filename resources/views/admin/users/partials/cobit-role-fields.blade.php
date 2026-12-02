@php
    $selectedCobitRoleIds = collect(old('cobit_role_ids', $user?->cobitRoles->pluck('role_id')->all() ?? []))
        ->map(fn ($value) => (int) $value)
        ->all();
    $cobitRoleGroups = collect($cobitRoleCatalog ?? [])
        ->groupBy(fn ($role) => $role->stakeholderGroup()?->value ?? 'Lainnya');
@endphp

<div class="col-12">
    <label class="form-label d-block mb-1">Role COBIT 2019</label>
    <div class="form-text mt-0 mb-2">
        Menentukan activity (RACI) yang terlihat oleh Auditee dan Design Factor yang boleh dibuka.
    </div>
    <div class="border rounded-3 p-3 bg-white {{ $errorSource->has('cobit_role_ids.*') ? 'border-danger' : '' }}" style="max-height: 260px; overflow-y: auto;">
        <div class="row g-3">
            @foreach($cobitRoleGroups as $groupName => $roles)
                <div class="col-md-6">
                    <div class="small fw-semibold text-secondary text-uppercase mb-1">{{ $groupName }}</div>
                    @foreach($roles as $role)
                        <div class="form-check">
                            <input
                                id="{{ $prefix }}_cobit_role_{{ $role->role_id }}"
                                type="checkbox"
                                name="cobit_role_ids[]"
                                value="{{ $role->role_id }}"
                                class="form-check-input"
                                {{ in_array((int) $role->role_id, $selectedCobitRoleIds, true) ? 'checked' : '' }}
                            >
                            <label class="form-check-label" for="{{ $prefix }}_cobit_role_{{ $role->role_id }}">
                                {{ $role->displayName() }}
                            </label>
                        </div>
                    @endforeach
                </div>
            @endforeach
        </div>
    </div>
    @if($errorSource->has('cobit_role_ids.*'))
        <div class="invalid-feedback d-block">{{ $errorSource->first('cobit_role_ids.*') }}</div>
    @endif
</div>
