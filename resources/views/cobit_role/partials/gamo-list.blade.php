{{--
    Spreadsheet-style RACI sheet. Per practice, activities and information flows sit side by side:
    GaMO | Nama GaMO | Practice | Activity | Level | RACI | From | Input | Output | To | Master Evidence
--}}
@if($gamos === [])
    <div class="text-center py-5 bg-white rounded shadow-sm border text-muted">
        <i class="fas fa-table fa-2x opacity-25 mb-2 d-block"></i>
        Role ini belum punya data RACI. Isi RACI lewat menu Practice.
    </div>
@else
    <div class="raci-sheet">
        <div class="raci-sheet__bar">
            <span class="fw-semibold">{{ count($gamos) }} GAMO</span>
            <span class="text-muted small"><i class="fas fa-arrows-alt-h me-1"></i>Tarik garis antar judul kolom untuk mengubah lebar · klik dua kali untuk reset</span>
        </div>
        <div class="raci-sheet__scroll">
            <table class="raci-sheet__table" data-resizable-table="cobit-role-raci-sheet">
                <colgroup>
                    @foreach([80, 180, 240, 420, 60, 60, 110, 240, 240, 150, 280] as $width)
                        <col style="width: {{ $width }}px;">
                    @endforeach
                </colgroup>
                <thead>
                    <tr>
                        <th>GaMO</th>
                        <th>Nama GaMO</th>
                        <th>Management Practice</th>
                        <th>Activity</th>
                        <th class="text-center">Level</th>
                        <th class="text-center">RACI</th>
                        <th class="raci-sheet__flow-start">From</th>
                        <th>Input</th>
                        <th>Output</th>
                        <th>To</th>
                        <th class="raci-sheet__evidence-head">Master Evidence</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($gamos as $gamo)
                        @php
                            $practiceRowCounts = collect($gamo['practices'])
                                ->map(fn ($practice) => max(count($practice['activities']), count($practice['flows']), 1));
                            $gamoRowspan = $practiceRowCounts->sum() + ($gamo['unmapped_refs'] !== [] ? 1 : 0);
                        @endphp
                        @foreach($gamo['practices'] as $practiceIndex => $practice)
                            @php
                                $rowCount = $practiceRowCounts[$practiceIndex];
                            @endphp
                            @for($row = 0; $row < $rowCount; $row++)
                                @php
                                    $activity = $practice['activities'][$row] ?? null;
                                    $flow = $practice['flows'][$row] ?? null;
                                    $isGamoStart = $practiceIndex === 0 && $row === 0;
                                @endphp
                                <tr class="{{ $isGamoStart ? 'is-gamo-start' : '' }}">
                                    @if($isGamoStart)
                                        <td rowspan="{{ $gamoRowspan }}" class="raci-sheet__gamo">{{ $gamo['objective_id'] }}</td>
                                        <td rowspan="{{ $gamoRowspan }}" class="raci-sheet__gamo">{{ $gamo['objective_name'] }}</td>
                                    @endif
                                    @if($row === 0)
                                        <td rowspan="{{ $rowCount }}">
                                            <div class="fw-bold">{{ $practice['practice_id'] }}</div>
                                            <div class="text-secondary">{{ $practice['practice_name'] }}</div>
                                        </td>
                                    @endif
                                    <td>{{ $activity['description'] ?? '' }}</td>
                                    <td class="text-center">{{ $activity['capability_level'] ?? '' }}</td>
                                    @if($row === 0)
                                        <td rowspan="{{ $rowCount }}" class="text-center"><x-raci-badge :letter="$practice['raci']" /></td>
                                    @endif
                                    <td class="raci-sheet__flow-start">{{ $flow['from'] ?? '' }}</td>
                                    <td>{{ $flow['input'] ?? '' }}</td>
                                    <td>{{ $flow['output'] ?? '' }}</td>
                                    <td>{{ $flow['to'] ?? '' }}</td>
                                    <td class="raci-sheet__evidence">
                                        @include('cobit_role.partials.evidence-refs', ['refs' => $flow['refs'] ?? []])
                                    </td>
                                </tr>
                            @endfor
                        @endforeach
                        @if($gamo['unmapped_refs'] !== [])
                            <tr>
                                <td colspan="8" class="raci-sheet__unmapped">
                                    <i class="fas fa-info-circle me-1"></i>Referensi dokumen {{ $gamo['objective_id'] }} yang belum dipetakan ke input/output
                                </td>
                                <td class="raci-sheet__evidence">
                                    @include('cobit_role.partials.evidence-refs', ['refs' => $gamo['unmapped_refs']])
                                </td>
                            </tr>
                        @endif
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>

    <x-resizable-table-script />

    @push('styles')
        <style>
            .raci-sheet { background: #fff; border: 1px solid #e5e7eb; border-radius: 14px; overflow: hidden; }
            .raci-sheet__bar { display: flex; justify-content: space-between; align-items: center; gap: 1rem; flex-wrap: wrap; padding: .7rem 1rem; border-bottom: 1px solid #e5e7eb; }
            .raci-sheet__scroll { max-height: 75vh; overflow: auto; }
            .raci-sheet__table { table-layout: fixed; border-collapse: separate; border-spacing: 0; min-width: 100%; font-size: .84rem; color: #1f2937; }
            .raci-sheet__table th, .raci-sheet__table td { border-right: 1px solid #e5e7eb; border-bottom: 1px solid #e5e7eb; padding: .45rem .6rem; vertical-align: top; overflow-wrap: anywhere; }
            .raci-sheet__table th:last-child, .raci-sheet__table td:last-child { border-right: 0; }
            .raci-sheet__table thead th { position: sticky; top: 0; z-index: 2; background: #f8fafc; font-size: .72rem; font-weight: 700; letter-spacing: .05em; text-transform: uppercase; color: #475569; }
            .raci-sheet__table tr.is-gamo-start > td { border-top: 2px solid #cbd5e1; }
            .raci-sheet__table tbody tr:first-child > td { border-top: 0; }
            .raci-sheet__gamo { vertical-align: middle !important; text-align: center; font-weight: 700; background: #fcfdfe; }
            .raci-sheet__flow-start { border-left: 2px solid #dbe3ee; }
            .raci-sheet__evidence-head { background: #fff7e0 !important; }
            .raci-sheet__evidence { background: #fffdf5; }
            .raci-sheet__unmapped { color: #6b7280; font-style: italic; background: #fafafa; }
        </style>
    @endpush
@endif
