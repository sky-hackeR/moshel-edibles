@extends('admin.layout.dashboard')

@section('content')
    @include('shared.erp.production.index', [
        'portal' => 'admin',
        'products' => $products,
        'stats' => $stats,
        'productionMatrix' => $productionMatrix,
        // Keep polling on the browser's current origin. APP_URL deliberately
        // omits local development ports in some environments.
        'inventoryStatusUrl' => route('admin.production.inventoryStatus', [], false),
    ])
@endsection
