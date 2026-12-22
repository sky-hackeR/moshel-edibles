@extends('staff.layout.dashboard')

@section('content')
    @include('shared.erp.users.profile', [
        'portal' => 'staff',
        'user' => $staff,
        'staffRoles' => $staffRoles,
        'staffPermissionsByGroup' => $staffPermissionsByGroup,
        'staffPermissionSources' => $staffPermissionSources,
        'staffPermissionCount' => $staffPermissionCount,
    ])
@endsection
