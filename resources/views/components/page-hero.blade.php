@props(['title', 'subtitle' => null])

{{-- Same hero header used across assessment/report pages. Put buttons in the default slot. --}}
<div class="card shadow-sm mb-4 hero-card" style="border:none;box-shadow:0 22px 45px rgba(14,33,70,0.15);">
    <div class="card-header hero-header py-4" style="background:linear-gradient(135deg,#081a3d,#0f2b5c);color:#fff;border:none;">
        <div class="d-flex flex-wrap gap-3 justify-content-between align-items-center">
            <div>
                <div class="hero-title" style="font-size:1.5rem;font-weight:700;letter-spacing:0.04em;">{{ $title }}</div>
                @if($subtitle)
                    <div class="hero-subtitle" style="font-size:1.05rem;font-weight:400;margin-top:0.25rem;color:rgba(255,255,255,0.85);">
                        {{ $subtitle }}
                    </div>
                @endif
            </div>
            @if(trim($slot) !== '')
                <div class="d-flex flex-wrap gap-2">{{ $slot }}</div>
            @endif
        </div>
    </div>
</div>
