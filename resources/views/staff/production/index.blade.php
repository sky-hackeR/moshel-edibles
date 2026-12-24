@extends('staff.layout.dashboard')

@section('content')
    @include('shared.erp.production.index', [
        'portal' => 'staff',
        'products' => $products,
        'stats' => $stats,
        'productionMatrix' => $productionMatrix,
        // Keep polling on the browser's current origin. APP_URL deliberately
        // omits local development ports in some environments.
        'inventoryStatusUrl' => route('staff.production.inventoryStatus', [], false),
    ])
@endsection
