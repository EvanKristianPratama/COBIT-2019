<div class="card shadow-sm border-0 mb-4">
    <div class="card-body">
        <h5 class="fw-bold mb-1">{{ $selectedRole->displayName() }}</h5>
        <div class="text-muted small mb-3">{{ $selectedRole->displayDescription() }}</div>
        <div class="d-flex flex-wrap gap-3 small">
            <span><i class="fas fa-layer-group me-1 text-secondary"></i>Kelompok: <strong>{{ $selectedRole->stakeholderGroup()?->value ?? '-' }}</strong></span>
            <span><i class="fas fa-tools me-1 text-secondary"></i>Design Factor: <strong>{{ $selectedDesignFactors }}</strong></span>
            <span><i class="fas fa-bullseye me-1 text-secondary"></i>GAMO terlibat: <strong>{{ count($gamos) }}</strong></span>
        </div>
    </div>
</div>
