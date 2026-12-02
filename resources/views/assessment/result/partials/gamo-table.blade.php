<div class="card shadow-sm border-0">
    <div class="card-header bg-white py-3">
        <h6 class="mb-0 fw-bold text-primary"><i class="fas fa-list-ol me-2"></i>Nilai per GAMO</h6>
    </div>
    <div class="table-responsive">
        <table class="table table-sm table-bordered table-hover align-middle mb-0">
            <thead class="table-light">
                <tr>
                    <th style="width: 90px;">GAMO</th>
                    <th>Nama</th>
                    @foreach($scopes as $scope)
                        <th class="text-center" style="width: 110px;">{{ $scope['name'] }}</th>
                    @endforeach
                    <th class="text-center" style="width: 80px;">Target</th>
                    <th class="text-center" style="width: 80px;">RACI Saya</th>
                    <th class="text-center" style="width: 130px;">Detail</th>
                </tr>
            </thead>
            <tbody>
                @foreach($gamoRows as $row)
                    <tr>
                        <td class="fw-semibold">{{ $row['objective_id'] }}</td>
                        <td class="small">{{ $row['objective_name'] }}</td>
                        @foreach($scopes as $scope)
                            @php($score = $row['scores'][$scope['id']] ?? null)
                            <td class="text-center fw-bold">{{ $score === null ? '-' : $score }}</td>
                        @endforeach
                        <td class="text-center">{{ $row['target'] ?? '-' }}</td>
                        <td class="text-center"><x-raci-badge :letter="$row['raci']" /></td>
                        <td class="text-center">
                            @if($row['can_open_detail'])
                                <a href="{{ route('assessment.report-activity', ['evalId' => $routeEvalId, 'objectiveId' => $row['objective_id']]) }}"
                                   class="btn btn-sm btn-outline-primary rounded-pill px-3">
                                    <i class="fas fa-tasks me-1"></i>Activity
                                </a>
                            @else
                                <span class="small text-muted" title="Role COBIT anda tidak terlibat di GAMO ini">Tidak terlibat</span>
                            @endif
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
</div>
