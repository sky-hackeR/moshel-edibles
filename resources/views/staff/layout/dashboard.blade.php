@php
    $staff = Auth::guard('staff')->user();
    $staffInitials = collect(explode(' ', trim($staff?->name ?? '')))
        ->filter()
        ->map(fn ($part) => strtoupper(substr($part, 0, 1)))
        ->take(2)
        ->implode('');
    if ($staffInitials === '') {
        $staffInitials = 'S';
    }
@endphp
<!doctype html>
<html lang="en">

<head>
    <meta charset="utf-8" />
    <title>{{ !empty($pageGlobalData->setting) ? $pageGlobalData->setting->site_name : "Food Production System" }} - Staff Dashboard</title>
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta content="{{ !empty($pageGlobalData->setting) ? $pageGlobalData->setting->description : "Production & Inventory Management" }}" name="description" />
    <meta content="skyhackeR" name="author" />

    <link rel="shortcut icon" href="{{ !empty($pageGlobalData->setting) ? asset($pageGlobalData->setting->favicon) : '' }}">

    <link href="{{ asset('assets/css/bootstrap.min.css') }}" rel="stylesheet" />
    <link href="{{ asset('assets/css/icons.min.css') }}" rel="stylesheet" />
    <link href="{{ asset('assets/css/app.min.css') }}" rel="stylesheet" id="app-style"/>
    <link href="{{ asset('assets/css/moshel-erp-components.css') }}" rel="stylesheet" type="text/css" />

    <link rel="stylesheet" href="{{ asset('assets/cdn.jsdelivr.net/gh/iconoir-icons/iconoir%40main/css/iconoir.css') }}">
    <style>
        /* Keeps the original cards, while allowing permission-filtered sections to fill their row. */
        .staff-adaptive-card-grid {
            --staff-grid-columns: 1;
            display: grid;
            grid-template-columns: repeat(var(--staff-grid-columns), minmax(0, 1fr));
            gap: 1rem;
        }

        .staff-adaptive-card-grid > * {
            min-width: 0;
        }

        @media (min-width: 768px) {
            .staff-adaptive-card-grid[data-item-count="2"] { --staff-grid-columns: 2; }
            .staff-adaptive-card-grid[data-item-count="3"] { --staff-grid-columns: 3; }
            .staff-adaptive-card-grid[data-item-count="4"] { --staff-grid-columns: 2; }
            .staff-adaptive-card-grid[data-item-count="6"] { --staff-grid-columns: 3; }
        }

        @media (min-width: 1200px) {
            .staff-adaptive-card-grid[data-item-count="3"] { --staff-grid-columns: 3; }
            .staff-adaptive-card-grid[data-item-count="4"] { --staff-grid-columns: 4; }
            .staff-adaptive-card-grid[data-item-count="6"] { --staff-grid-columns: 3; }
        }

        @media (min-width: 1400px) {
            .staff-adaptive-card-grid[data-item-count="5"] { --staff-grid-columns: 5; }
        }

        .header-profile-initials {
            width: 36px;
            height: 36px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            border-radius: 50%;
            background: linear-gradient(135deg, #059669, #10b981);
            color: #ffffff;
            font-size: 12px;
            font-weight: 800;
            letter-spacing: 0.02em;
            vertical-align: middle;
        }
    </style>
</head>

<body data-sidebar="light">
@include('sweetalert::alert')

<div id="layout-wrapper">

    <header id="page-topbar">
        <div class="navbar-header">
            <div class="d-flex">
                <div class="navbar-brand-box">
                    <a href="{{ url('/staff/home') }}" class="logo logo-dark">
                        <span class="logo-sm">
                            <img src="{{ asset($pageGlobalData->setting?->favicon) }}" alt="Favicon" style="height: 30px; width: auto; object-fit: contain;">
                        </span>
                        <span class="logo-lg">
                            <img src="{{ asset($pageGlobalData->setting?->logo) }}" alt="Logo" style="height: 40px; width: auto; max-width: 100%; object-fit: contain;">
                        </span>
                    </a>
                    <a href="{{ url('/staff/home') }}" class="logo logo-light">
                        <span class="logo-sm">
                            <img src="{{ asset($pageGlobalData->setting?->favicon) }}" alt="Favicon" style="height: 30px; width: auto; object-fit: contain;">
                        </span>
                        <span class="logo-lg">
                            <img src="{{ asset($pageGlobalData->setting?->logo) }}" alt="Logo" style="height: 40px; width: auto; max-width: 100%; object-fit: contain;">
                        </span>
                    </a>
                </div>

                <button type="button" class="btn btn-sm px-3 font-size-16 header-item waves-effect" id="vertical-menu-btn">
                    <i class="fa fa-fw fa-bars"></i>
                </button>
            </div>

            <div class="d-flex">
                <div class="dropdown d-inline-block">
                    <button type="button" class="btn header-item waves-effect" id="page-header-user-dropdown" data-bs-toggle="dropdown" aria-haspopup="true" aria-expanded="false">
                        <span class="header-profile-initials" aria-hidden="true">{{ $staffInitials }}</span>
                        <span class="d-none d-xl-inline-block ms-1">{{ auth('staff')->user()?->name ?? 'Staff Member' }}</span>
                        <i class="mdi mdi-chevron-down d-none d-xl-inline-block"></i>
                    </button>
                    <div class="dropdown-menu dropdown-menu-end">
                        @if($staff && $staff->hasPermission('profile.manage'))
                            <a class="dropdown-item" href="{{ url('/staff/profile') }}"><i class="bx bx-user font-size-16 align-middle me-1"></i> Profile</a>
                        @endif
                        <div class="dropdown-divider"></div>
                        <a class="dropdown-item text-danger" href="{{ url('/staff/logout') }}" 
                           onclick="event.preventDefault(); document.getElementById('logout-form-dropdown').submit();">
                            <i class="bx bx-power-off font-size-16 align-middle me-1 text-danger"></i> Logout
                        </a>
                        <form id="logout-form-dropdown" action="{{ url('/staff/logout') }}" method="POST" style="display:none;">
                            @csrf
                        </form>
                    </div>
                </div>
            </div>
        </div>
    </header>

    <div class="vertical-menu">
        <div data-simplebar class="h-100">
            <div id="sidebar-menu">
                <ul class="metismenu list-unstyled">

                    <li class="menu-title">Menu</li>
                    @if($staff && $staff->hasPermission('dashboard.view'))
                    <li>
                        <a href="{{ url('/staff/home') }}"><i class="bx bx-home-circle"></i><span>Dashboard</span></a>
                    </li>
                    @endif

                    @if($staff && $staff->hasAnyPermission(['production.view', 'production.history.own', 'production.history.team', 'production.history.all']))
                    <li class="menu-title">Production</li>
                    @endif
                    @if($staff && $staff->hasPermission('production.view'))
                    <li>
                        <a href="{{ url('/staff/production') }}"><i class="bx bx-wrench"></i><span>Production</span></a>
                    </li>
                    @endif

                    @if($staff && $staff->hasAnyPermission(['production.history.own', 'production.history.team', 'production.history.all']))
                    <li>
                        <a href="{{ url('/staff/productionHistory') }}"><i class="bx bx-history"></i><span>Production History</span></a>
                    </li>
                    @endif

                    @if($staff && $staff->hasPermission('inventory.view'))
                    <li class="menu-title">Inventory</li>
                    <li>
                        <a href="{{ url('/staff/inventory') }}">
                            <i class="bx bx-bar-chart-alt-2"></i>
                            <span>Current Stock</span>
                        </a>
                    </li>
                    @endif

                    @if($staff && $staff->hasAnyPermission(['bulk.ingredients.download', 'bulk.ingredients.upload', 'bulk.products.download', 'bulk.products.upload', 'bulk.recipes.download', 'bulk.recipes.upload', 'bulk.stock-in.download', 'bulk.stock-in.upload', 'bulk.customers.download', 'bulk.customers.upload', 'bulk.opening-stock.download', 'bulk.opening-stock.upload']))
                    <li class="menu-title">Data Operations</li>
                    <li>
                        <a href="{{ route('bulk.operations.index') }}"><i class="bx bxs-spreadsheet"></i><span>Bulk Operations</span></a>
                    </li>
                    @endif

                    @if($staff && $staff->hasAnyPermission(['pos.access', 'sales.view.own', 'sales.view.team', 'sales.view.all']))
                    <li class="menu-title">Sales & POS</li>
                    @endif
                    @if($staff && $staff->hasPermission('pos.access'))
                    <li>
                        <a href="{{ url('/staff/pos') }}"><i class="bx bx-cart"></i><span>Point of Sale (POS)</span></a>
                    </li>
                    @endif
                    @if($staff && $staff->hasAnyPermission(['sales.view.own', 'sales.view.team', 'sales.view.all']))
                    <li>
                        <a href="{{ url('/staff/salesHistory') }}"><i class="bx bx-list-check"></i><span>Sales History</span></a>
                    </li>
                    @endif

                    @if($staff && $staff->hasAnyPermission(['sales.void.request', 'inventory.stock-clear.request']))
                    <li class="menu-title">Approvals</li>
                    <li>
                        <a href="{{ route('approval-requests.index') }}"><i class="bx bx-shield-quarter"></i><span>My Requests</span></a>
                    </li>
                    @endif

                    <li>
                        <a href="{{ url('/staff/logout') }}" 
                        onclick="event.preventDefault(); document.getElementById('logout-form-sidebar').submit();">
                            <i class="bx bx-power-off text-danger"></i><span class="text-danger">Logout</span>
                        </a>

                        <form id="logout-form-sidebar" action="{{ url('/staff/logout') }}" method="POST" style="display:none;">
                            @csrf
                        </form>
                    </li>

                </ul>
            </div>
        </div>
    </div>

    <div class="main-content">
        <div class="page-content">
            <div class="container-fluid">
                @yield('content')
            </div>
        </div>

        <footer class="footer">
            <div class="container-fluid">
                <div class="row">
                    <div class="col-sm-6">
                        © <script>document.write(new Date().getFullYear())</script> 
                        {{ $pageGlobalData->setting->site_name ?? 'Food Production System' }}
                    </div>
                    <div class="col-sm-6 text-end">
                        Built by {{ env('APP_AUTHOR') }}
                    </div>
                </div>
            </div>
        </footer>
    </div>
</div>

<script src="{{ asset('assets/libs/jquery/jquery.min.js') }}"></script>
<script src="{{ asset('assets/libs/bootstrap/js/bootstrap.bundle.min.js') }}"></script>
<script src="{{ asset('assets/libs/metismenu/metisMenu.min.js') }}"></script>
<script src="{{ asset('assets/libs/simplebar/simplebar.min.js') }}"></script>
<script src="{{ asset('assets/libs/node-waves/waves.min.js') }}"></script>

<script src="{{ asset('assets/js/pages/lazy-datatables.init.js') }}?v={{ file_exists(public_path('assets/js/pages/lazy-datatables.init.js')) ? filemtime(public_path('assets/js/pages/lazy-datatables.init.js')) : '1.0.0' }}"></script>
<script src="{{ asset('assets/js/app.js') }}"></script>

@yield('script')
@yield('scripts')

</body>
</html>
