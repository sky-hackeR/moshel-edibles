@extends('staff.layout.dashboard')

@section('content')
    @include('shared.erp.inventory.index', [
        'portal' => 'staff',
        'inventories' => $inventories,
        'canViewInventoryCosts' => $canViewInventoryCosts,
        'canCreateProduction' => $canCreateProduction,
        'canAccessPos' => $canAccessPos,
    ])
@endsection
