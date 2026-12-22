@if($item['action'] === 'error')
    <div class="font-size-12 fw-semibold" style="color: #b91c1c;">
        <i class="bx bx-error-circle me-1"></i> {{ $item['error'] }}
    </div>
@elseif($item['action'] === 'unchanged')
    <span class="text-muted font-size-12 fst-italic">No changes detected. Matches your current records.</span>
@else
    @if(!empty($item['error']))
        <div class="font-size-12 fw-semibold mb-2" style="color: {{ $item['action'] === 'delete_blocked' ? '#991b1b' : '#c2410c' }};">
            <i class="bx bx-error-circle me-1"></i> {{ $item['error'] }}
        </div>
    @endif

    @if(!empty($item['diffs']))
        <div class="diff-chips-wrap">
            @foreach($item['diffs'] as $diff)
                <div class="diff-chip">
                    <span class="diff-chip-label">{{ $diff['field'] }}:</span>
                    @if($diff['old'] !== '-')
                        <span class="diff-old-val">{{ $diff['old'] }}</span>
                        <i class="bx bx-right-arrow-alt text-muted"></i>
                    @endif
                    <span class="diff-new-val">{{ $diff['new'] }}</span>
                </div>
            @endforeach
        </div>
    @endif

    @if(!empty($item['dependency_info']))
        @php $dep = $item['dependency_info']; @endphp
        <div class="dependency-summary-box">
            <div class="fw-bold text-dark mb-1">
                <i class="bx bx-git-branch me-1" style="color: #e11d48;"></i> Dependency Inspection:
            </div>
            <div class="d-flex flex-wrap gap-2 text-muted">
                <span>Stock: <strong>{{ number_format($dep['stock_qty'] ?? 0, 2) }}</strong></span>
                <span>•</span>
                <span>Recipes: <strong>{{ $dep['recipe_count'] ?? 0 }}</strong></span>
                <span>•</span>
                <span>Productions: <strong>{{ $dep['production_count'] ?? 0 }}</strong></span>
                <span>•</span>
                <span>Stock-Ins: <strong>{{ $dep['stock_in_count'] ?? 0 }}</strong></span>
                <span>•</span>
                <span>Opening Audits: <strong>{{ $dep['opening_stock_count'] ?? 0 }}</strong></span>
            </div>
        </div>
    @endif

    @if(!empty($item['potential_matches']))
        <div class="duplicate-match-box">
            <div class="fw-bold text-dark mb-1">
                <i class="bx bx-search-alt me-1" style="color: #ea580c;"></i> Possible Matching Existing Record(s):
            </div>
            @foreach($item['potential_matches'] as $match)
                <div class="d-flex align-items-center justify-content-between py-0.5 flex-wrap gap-1">
                    <span>
                        <strong>{{ $match['name'] }}</strong>
                        <span class="text-muted">({{ $match['base_unit'] }}, Stock: {{ number_format($match['stock'], 2) }})</span>
                        @if(!empty($match['is_trashed']))
                            <span class="badge bg-secondary font-size-10 ms-1">Deleted</span>
                        @endif
                    </span>
                    <span class="badge tone-duplicate font-size-10">{{ $match['reason'] }}</span>
                </div>
            @endforeach
        </div>
    @endif
@endif
