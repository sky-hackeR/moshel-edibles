@extends('staff.layout.dashboard')

@section('content')

    {{-- PAGE HEADER --}}
    <div class="row">
        <div class="col-12">
            <div class="page-title-box d-sm-flex align-items-center justify-content-between mb-3">
                <div>
                    <h4 class="mb-sm-0 font-size-18 text-primary fw-bold">My Production History</h4>
                    <p class="text-muted font-size-12 mb-0">Personal log of recorded bakery production runs and material usage.</p>
                </div>
                <div class="page-title-right d-flex align-items-center">
                    <a href="{{ url('staff/production') }}" class="btn btn-primary shadow-sm">
                        <i class="bx bx-plus-circle me-1 font-size-15 align-middle"></i> Record New Batch
                    </a>
                    <ol class="breadcrumb m-0 ms-3 d-none d-md-flex">
                        <li class="breadcrumb-item active">History</li>
                    </ol>
                </div>
            </div>
        </div>
    </div>

    @php
        $totalBatches = $history->count();
        $totalUnitsProduced = $history->sum('actual_output_quantity');
    @endphp

    {{-- SUMMARY KPI CARDS --}}
    <div class="row g-3 mb-4">
        <div class="col-md-6">
            <div class="card border-0 shadow-sm h-100" style="border-radius: 12px; border-left: 4px solid #581a62 !important;">
                <div class="card-body p-3">
                    <div class="d-flex align-items-center justify-content-between">
                        <div>
                            <p class="text-muted text-uppercase font-size-11 fw-bold mb-1">My Total Batches</p>
                            <h3 class="mb-0 fw-bold text-dark">{{ number_format($totalBatches) }}</h3>
                            <small class="text-muted font-size-11">Total baking runs recorded by you</small>
                        </div>
                        <div class="avatar-sm flex-shrink-0">
                            <span class="avatar-title bg-soft-primary text-white rounded-circle font-size-20">
                                <i class="bx bx-history"></i>
                            </span>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div class="col-md-6">
            <div class="card border-0 shadow-sm h-100" style="border-radius: 12px; border-left: 4px solid #10b981 !important;">
                <div class="card-body p-3">
                    <div class="d-flex align-items-center justify-content-between">
                        <div>
                            <p class="text-muted text-uppercase font-size-11 fw-bold mb-1">Total Finished Output</p>
                            <h3 class="mb-0 fw-bold text-success">{{ number_format($totalUnitsProduced) }}</h3>
                            <small class="text-muted font-size-11">Cumulative units baked</small>
                        </div>
                        <div class="avatar-sm flex-shrink-0">
                            <span class="avatar-title bg-soft-success text-white rounded-circle font-size-20">
                                <i class="mdi mdi-cookie"></i>
                            </span>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    {{-- MAIN TABLE CARD --}}
    <div class="row">
        <div class="col-12">
            <div class="card border-0 shadow-sm" style="border-radius: 12px;">
                <div class="card-header bg-transparent border-bottom py-3 d-flex justify-content-between align-items-center">
                    <h5 class="card-title mb-0 fw-bold text-dark">
                        <i class="bx bx-list-check text-primary me-2 font-size-18"></i>Recorded Production Entries
                    </h5>
                    <span class="badge bg-light text-secondary font-size-12 px-3 py-2 border">
                        <i class="bx bx-check-circle text-success me-1"></i> {{ $totalBatches }} Batches
                    </span>
                </div>

                <div class="card-body p-4">
                    <div class="table-responsive">
                        <table id="datatable-buttons" class="table table-hover align-middle w-100">
                            <thead class="table-light">
                                <tr class="text-muted text-uppercase font-size-11">
                                    <th style="width: 50px;">#</th>
                                    <th>Date & Time</th>
                                    <th>Product</th>
                                    <th class="text-center">Quantity Produced</th>
                                    <th class="text-center">Status</th>
                                    <th class="text-center" style="width: 100px;">Actions</th>
                                </tr>
                            </thead>

                            <tbody>
                                @forelse($history as $record)
                                    @php
                                        $actualOutput = $record->actual_output_quantity;
                                        $unitSource = $record->product_unit_snapshot ?? $record->product->sales_unit ?? 'Unit';
                                        $salesUnit = \App\Support\SalesUnit::forQuantity($unitSource, $actualOutput);
                                    @endphp
                                    <tr>
                                        <td class="text-muted font-size-12 fw-bold">
                                            {{ $loop->iteration }}
                                        </td>
                                        <td data-order="{{ $record->created_at->timestamp }}">
                                            <div class="fw-bold text-dark font-size-13">
                                                {{ $record->created_at->format('d M, Y') }}
                                            </div>
                                            <small class="text-muted font-size-11">
                                                <i class="mdi mdi-clock-outline me-1"></i>{{ $record->created_at->format('h:i A') }}
                                            </small>
                                        </td>
                                        <td>
                                            <div class="fw-bold text-dark font-size-14">
                                                {{ $record->product->name ?? 'Unknown Product' }}
                                            </div>
                                        </td>
                                        <td class="text-center">
                                            <span class="badge bg-soft-primary text-primary font-size-13 px-2 py-1 fw-bold">
                                                {{ rtrim(rtrim(number_format($actualOutput, 3, '.', ''), '0'), '.') }} {{ $salesUnit }}
                                            </span>
                                            @if($record->batch_count !== null)
                                                <div class="text-muted font-size-11 mt-1">{{ rtrim(rtrim(number_format($record->batch_count, 3, '.', ''), '0'), '.') }} planned {{ (float) $record->batch_count === 1.0 ? 'batch' : 'batches' }}</div>
                                            @endif
                                        </td>
                                        <td class="text-center">
                                            <span class="badge bg-soft-success text-success font-size-12 px-2 py-1 fw-bold">
                                                <i class="bx bx-check-double me-1"></i> Completed
                                            </span>
                                        </td>
                                        <td class="text-center">
                                            <button type="button" 
                                                    class="btn btn-sm btn-outline-primary px-3 shadow-none"
                                                    data-bs-toggle="modal"
                                                    data-bs-target="#viewBatch{{ $record->id }}"
                                                    title="View Batch Details">
                                                <i class="mdi mdi-eye me-1"></i> View Details
                                            </button>
                                        </td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="6" class="text-center py-5">
                                            <div class="avatar-md mx-auto mb-3">
                                                <span class="avatar-title bg-light text-muted rounded-circle font-size-24">
                                                    <i class="bx bx-receipt"></i>
                                                </span>
                                            </div>
                                            <h5 class="fw-bold text-dark">No Production Records Found</h5>
                                            <p class="text-muted font-size-13 mb-3">You have not recorded any production batches yet.</p>
                                            <a href="{{ url('staff/production') }}" class="btn btn-primary btn-sm">
                                                Record New Batch
                                            </a>
                                        </td>
                                    </tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>

    {{-- DETAIL MODALS --}}
    @include('staff.partials.modals.production.batch-details-modals')

@endsection
