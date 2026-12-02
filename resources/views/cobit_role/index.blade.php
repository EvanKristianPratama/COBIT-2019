@extends('layouts.app')

@section('content')
<div class="container-fluid p-4">
    <x-page-hero title="Role COBIT 2019 & RACI" subtitle="Role → GAMO → Practice (RACI) → Activity">
        @if(auth()->user()->can('assessments.result.view') || auth()->user()->can('assessments.view'))
            <a href="{{ route('assessment.index') }}" class="btn btn-light btn-sm rounded-pill px-3">
                <i class="fas fa-list me-2"></i>Assessment
            </a>
        @endif
    </x-page-hero>

    @if($isRaciScoped)
        {{-- Auditee: own roles only → compact card on top, GAMO list full width --}}
        <x-cobit-role-card class="mb-4"
            :roles="$roles"
            :selected-role="$selectedRole"
            :design-factors="$selectedDesignFactors"
            :gamo-count="count($gamos)"
            :show-link="false" />

        @includeWhen($selectedRole, 'cobit_role.partials.gamo-list')
    @else
        <div class="row g-4">
            <div class="col-lg-4">
                @include('cobit_role.partials.role-list')
            </div>
            <div class="col-lg-8">
                @if($selectedRole)
                    @include('cobit_role.partials.role-header')
                    @include('cobit_role.partials.gamo-list')
                @endif
            </div>
        </div>
    @endif
</div>
@endsection
