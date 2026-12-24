<div class="card border-0 shadow-sm mb-4" style="border-radius: 14px; overflow: hidden;">
    <div class="card-header bg-white py-3 px-4 border-bottom d-flex flex-wrap align-items-center justify-content-between gap-2">
        <div>
            <h6 class="fw-bold mb-0 font-size-14 text-dark"><i class="bx bx-book-open me-1 text-primary"></i> Product Formula Groups</h6>
            <p class="text-muted font-size-11 mb-0">Each card represents one dedicated product worksheet and its complete formula.</p>
        </div>
        <span class="badge bg-primary-subtle text-primary border border-primary-subtle rounded-pill font-size-11 px-3 py-1">
            {{ count($items) }} {{ \Illuminate\Support\Str::plural('product formula', count($items)) }} detected
        </span>
    </div>
    <div class="card-body p-3 bg-light">
        <div class="row g-3">
            @forelse($items as $item)
                @php
                    $isError = $item['action'] === 'error';
                    $border = $isError ? '#dc2626' : ($item['action'] === 'update' ? '#f59e0b' : ($item['action'] === 'restore' ? '#7c3aed' : '#10b981'));
                @endphp
                <div class="col-xl-6">
                    <div class="h-100 bg-white border shadow-sm p-3" style="border-radius: 12px; border-left: 4px solid {{ $border }} !important;">
                        <div class="d-flex align-items-start justify-content-between gap-2 mb-2">
                            <div>
                                <h6 class="mb-1 fw-bold text-dark font-size-13">{{ $item['identifier'] }}</h6>
                                <span class="text-muted font-size-11">{{ $item['recipe_name'] ?: 'Recipe name needs attention' }}</span>
                            </div>
                            @include('admin.erp.excel.partials.operation-badge', ['action' => $item['action']])
                        </div>

                        <div class="d-flex flex-wrap gap-1 mb-3">
                            @foreach($item['excel_rows'] ?? [] as $row)
                                <span class="badge bg-light text-muted border font-size-10">Workbook line {{ $row }}</span>
                            @endforeach
                        </div>

                        <div class="mb-3 p-2 rounded bg-primary-subtle border border-primary-subtle text-primary font-size-11">
                            <i class="bx bx-package me-1"></i>
                            <strong>Standard batch output:</strong>
                            @if((float) ($item['standard_yield_quantity'] ?? 0) > 0)
                                {{ rtrim(rtrim(number_format((float) $item['standard_yield_quantity'], 3, '.', ''), '0'), '.') }}
                                {{ \App\Support\SalesUnit::forQuantity($item['sales_unit'] ?? 'Unit', $item['standard_yield_quantity']) }}
                            @else
                                Needs a confirmed yield before this formula can be produced.
                            @endif
                        </div>

                        @if($isError)
                            <div class="alert alert-danger border-0 font-size-12 py-2 px-3 mb-3">
                                <i class="bx bx-error-circle me-1"></i>{{ $item['error'] }}
                            </div>
                        @endif

                        <div class="text-uppercase text-muted fw-bold font-size-10 mb-2">Formula ingredients</div>
                        <div class="d-flex flex-wrap gap-2">
                            @forelse($item['formula_lines'] ?? [] as $line)
                                <span class="badge bg-success-subtle text-success border border-success-subtle font-size-11 px-2 py-1.5 rounded-pill">
                                    <i class="bx bx-layer me-1"></i>{{ $line['ingredient'] }}: {{ rtrim(rtrim(number_format((float) $line['quantity'], 3, '.', ''), '0'), '.') }} {{ $line['unit'] }}
                                </span>
                            @empty
                                <span class="text-muted font-size-12">No valid ingredient lines could be read from this group.</span>
                            @endforelse
                        </div>

                        @if(!empty($item['recipe_note']))
                            <div class="mt-3 pt-2 border-top text-muted font-size-11">
                                <i class="bx bx-note me-1 text-primary"></i>{{ $item['recipe_note'] }}
                            </div>
                        @endif
                    </div>
                </div>
            @empty
                <div class="col-12 text-center text-muted py-4 font-size-13">No recipe lines were found in this workbook.</div>
            @endforelse
        </div>
    </div>
</div>
