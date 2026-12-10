@props(['title' => 'FuLafia | Alumni'])

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta http-equiv="X-UA-Compatible" content="ie=edge">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ $title }}</title>

    <link rel="stylesheet" href="/css/themify-icons.css">
    <!-- Feather Icons CDN -->
    <script src="https://cdn.jsdelivr.net/npm/feather-icons/dist/feather.min.js"></script>
    <!-- Favicon icon -->
    <link rel="icon" type="/image/png" sizes="16x16" href="/images/favicon.png">
    <!-- Custom Stylesheet -->
    <link rel="stylesheet" href="/css/style.css">
    <link rel="stylesheet" href="/css/emoji.css">
    
    <link rel="stylesheet" href="/css/lightbox.css">
    @livewireStyles
    @stack('styles')
</head>

<body class="color-theme-blue mont-font">
    <div class="preloader"></div>
    
    <div class="main-wrapper">
        <!-- navigation top-->
        <div class="nav-header bg-white shadow-xs border-0">
            <div class="nav-top">
                <a href="{{ route('admin.dashboard') }}"><i class="text-success display1-size me-2 ms-0"></i><span class="d-inline-block fredoka-font ls-3 fw-600 text-current font-xxl logo-text mb-0">{{ config('app.name') }}</span> </a>
                <a href="#" class="mob-menu ms-auto me-2 chat-active-btn"><i class="feather-message-circle text-grey-900 font-sm btn-round-md bg-greylight"></i></a>
                <a href="default-video.html" class="mob-menu me-2"><i class="feather-video text-grey-900 font-sm btn-round-md bg-greylight"></i></a>
                <a href="#" class="me-2 menu-search-icon mob-menu"><i class="feather-search text-grey-900 font-sm btn-round-md bg-greylight"></i></a>
                <button class="nav-menu me-0 ms-2"></button>
            </div>
            
            <form action="#" class="float-right header-search">
                <div class="form-group mb-0 icon-input" style="float:right">
                    <i class="feather-search font-sm text-grey-400"></i>
                    <input type="text" placeholder="Start typing to search.." class="bg-grey border-0 lh-32 pt-2 pb-2 ps-5 pe-3 font-xssss fw-500 rounded-xl w350 theme-dark-bg">
                </div>
            </form>

            <div style="position: absolute; right: 20px; top: 50%; transform: translateY(-50%);">
                <div class="user-avatar-header-slot">
                    <x-user-avatar-dropdown link-class="p-0 menu-icon" dropdown-id="adminAvatarDropdown" />
                </div>
            </div>
        </div>
        <!-- navigation top -->

        <!-- navigation left -->
        <nav class="navigation scroll-bar">
            <div class="container ps-0 pe-0">
                <div class="nav-content">
                    <div class="nav-wrap bg-white bg-transparent-card rounded-3 shadow-sm ps-3 pe-3 pt-0 pb-3 mb-2 mt-2">
                        <ul class="mb-1 pt-0">
                            <li class="nav-item">
                                <a href="{{ route('admin.dashboard') }}" class="nav-content-bttn open-font {{ request()->routeIs('admin.dashboard') ? 'active' : '' }}">
                                    <i data-feather="home" class="btn-round-md me-3" style="width: 16px; height: 16px;"></i>
                                    <span>Dashboard</span>
                                </a>
                            </li>
                            <li class="nav-item">
                                <a href="{{ route('admin.users') }}" class="nav-content-bttn open-font {{ request()->routeIs('admin.users*') ? 'active' : '' }}">
                                    <i data-feather="users" class="btn-round-md me-3" style="width: 16px; height: 16px;"></i>
                                    <span>Manage Users</span>
                                </a>
                            </li>
                            <li class="nav-item">
                                <a href="{{ route('admin.director-linkages.index') }}" class="nav-content-bttn open-font {{ request()->routeIs('admin.director-linkages*') ? 'active' : '' }}">
                                    <i data-feather="link" class="btn-round-md me-3" style="width: 16px; height: 16px;"></i>
                                    <span>Director Linkages</span>
                                </a>
                            </li>
                            <li><a href="{{ route('upload.alumni') }}" class="nav-content-bttn open-font" ><i data-feather="award" class="btn-round-md me-3" style="width: 16px; height: 16px;"></i><span>Upload Alumni</span></a></li>
                            <li class="nav-item">
                                <a href="{{ route('admin.fee-types.index') }}" class="nav-content-bttn open-font {{ request()->routeIs('admin.fee-types*') ? 'active' : '' }}">
                                    <i data-feather="list" class="btn-round-md me-3" style="width: 16px; height: 16px;"></i>
                                    <span>Fee Types</span>
                                </a>
                            </li>
                            <li class="nav-item">
                                <a href="{{ route('admin.onboarding-settings.index') }}" class="nav-content-bttn open-font {{ request()->routeIs('admin.onboarding-settings*') ? 'active' : '' }}">
                                    <i data-feather="settings" class="btn-round-md me-3" style="width: 16px; height: 16px;"></i>
                                    <span>Onboarding Settings</span>
                                </a>
                            </li>
                            <li class="nav-item">
                                <a href="{{ route('admin.backups.index') }}" class="nav-content-bttn open-font {{ request()->routeIs('admin.backups*') ? 'active' : '' }}">
                                    <i data-feather="database" class="btn-round-md me-3" style="width: 16px; height: 16px;"></i>
                                    <span>Backup &amp; Restore</span>
                                </a>
                            </li>
                            <li class="nav-item">
                                <a href="{{ route('admin.fee-templates.index') }}" class="nav-content-bttn open-font {{ request()->routeIs('admin.fee-templates*') ? 'active' : '' }}">
                                    <i data-feather="file-text" class="btn-round-md me-3" style="width: 16px; height: 16px;"></i>
                                    <span>Fee Templates</span>
                                </a>
                            </li>
                            <li class="nav-item">
                                <a href="{{ route('admin.payment-structures.index') }}" class="nav-content-bttn open-font {{ request()->routeIs('admin.payment-structures*') ? 'active' : '' }}">
                                    <i data-feather="layers" class="btn-round-md me-3" style="width: 16px; height: 16px;"></i>
                                    <span>Payment Structures</span>
                                </a>
                            </li>
                            <li class="nav-item">
                                <a href="{{ route('admin.alumni-categories.index') }}" class="nav-content-bttn open-font {{ request()->routeIs('admin.alumni-categories*') ? 'active' : '' }}">
                                    <i data-feather="tag" class="btn-round-md me-3" style="width: 16px; height: 16px;"></i>
                                    <span>Categories</span>
                                </a>
                            </li>
                            <li class="nav-item">
                                <a href="{{ route('admin.alumni-categories.assign') }}" class="nav-content-bttn open-font {{ request()->routeIs('admin.alumni-categories.assign*') ? 'active' : '' }}">
                                    <i data-feather="user-check" class="btn-round-md me-3" style="width: 16px; height: 16px;"></i>
                                    <span>Assign Categories</span>
                                </a>
                            </li>
                            <li class="nav-item">
                                <a href="{{ route('admin.transactions.index') }}" class="nav-content-bttn open-font {{ request()->routeIs('admin.transactions*') ? 'active' : '' }}">
                                    <i data-feather="credit-card" class="btn-round-md me-3" style="width: 16px; height: 16px;"></i>
                                    <span>Transactions</span>
                                </a>
                            </li>
                            <li class="nav-item">
                                <a href="{{ route('admin.skipped-payments.index') }}" class="nav-content-bttn open-font {{ request()->routeIs('admin.skipped-payments*') ? 'active' : '' }}">
                                    <i data-feather="alert-circle" class="btn-round-md me-3" style="width: 16px; height: 16px;"></i>
                                    <span>Skipped Payments</span>
                                </a>
                            </li>
                            <li class="nav-item">
                                <a href="{{ route('admin.payment-years.index') }}" class="nav-content-bttn open-font {{ request()->routeIs('admin.payment-years*') ? 'active' : '' }}">
                                    <i data-feather="calendar" class="btn-round-md me-3" style="width: 16px; height: 16px;"></i>
                                    <span>Dues Config</span>
                                </a>
                            </li>
                            <li class="nav-item">
                                <a href="{{ route('alumni-years.index') }}" class="nav-content-bttn open-font {{ request()->routeIs('alumni-years.*') ? 'active' : '' }}">
                                    <i data-feather="clock" class="btn-round-md me-3" style="width: 16px; height: 16px;"></i>
                                    <span>Alumni Years (legacy)</span>
                                </a>
                            </li>
                            <li><a href="{{ route('create.event.index') }}" class="nav-content-bttn open-font" ><i data-feather="zap" class="btn-round-md me-3" style="width: 16px; height: 16px;"></i><span>Create Event</span></a></li>
                            <li class="nav-item">
                                <a href="{{ route('elcom.elections.index') }}" class="nav-content-bttn open-font {{ request()->routeIs('elcom.elections*') ? 'active' : '' }}">
                                    <i data-feather="users" class="btn-round-md me-3" style="width: 16px; height: 16px;"></i>
                                    <span>Manage Elections</span>
                                </a>
                            </li>
                        </ul>
                    </div>

                    @php($user = auth()->user())
                    @if($user && ($user->hasRole('student-affairs') || $user->hasRole('academic-affairs')))
                        <div class="nav-wrap bg-white bg-transparent-card rounded-3 shadow-sm ps-3 pe-3 pt-0 pb-3 mb-2">
                            <div class="nav-caption fw-600 font-xssss text-grey-500 mb-2">Divisions</div>
                            <ul class="mb-1 pt-0">
                                @if($user->hasRole('student-affairs'))
                                    <li class="nav-item">
                                        <a href="{{ route('student-affairs.home') }}" class="nav-content-bttn open-font {{ request()->routeIs('student-affairs.home') ? 'active' : '' }}">
                                            <i data-feather="home" class="btn-round-md me-3" style="width: 16px; height: 16px;"></i>
                                            <span>Student Affairs Dashboard</span>
                                        </a>
                                    </li>
                                    <li class="nav-item">
                                        <a href="{{ route('student-affairs.clearance') }}" class="nav-content-bttn open-font {{ request()->routeIs('student-affairs.clearance') ? 'active' : '' }}">
                                            <i data-feather="user-check" class="btn-round-md me-3" style="width: 16px; height: 16px;"></i>
                                            <span>Student Affairs Clearance</span>
                                        </a>
                                    </li>
                                @endif
                                @if($user->hasRole('academic-affairs'))
                                    <li class="nav-item">
                                        <a href="{{ route('academic-affairs.home') }}" class="nav-content-bttn open-font {{ request()->routeIs('academic-affairs.home') ? 'active' : '' }}">
                                            <i data-feather="home" class="btn-round-md me-3" style="width: 16px; height: 16px;"></i>
                                            <span>Academic Affairs Dashboard</span>
                                        </a>
                                    </li>
                                    <li class="nav-item">
                                        <a href="{{ route('academic-affairs.clearance') }}" class="nav-content-bttn open-font {{ request()->routeIs('academic-affairs.clearance') ? 'active' : '' }}">
                                            <i data-feather="user-check" class="btn-round-md me-3" style="width: 16px; height: 16px;"></i>
                                            <span>Academic Affairs Clearance</span>
                                        </a>
                                    </li>
                                @endif
                            </ul>
                        </div>
                    @endif

                    <!-- Statistics Section -->
                    <div class="nav-wrap bg-white bg-transparent-card rounded-3 shadow-sm ps-3 pe-3 pt-0 pb-3 mb-2">
                        <div class="nav-caption fw-600 font-xssss text-grey-500 mb-2">Statistics</div>
                        <ul class="mb-1 pt-0">
                            <li class="nav-item">
                                <a href="{{ route('admin.statistics.transactions') }}" class="nav-content-bttn open-font {{ request()->routeIs('admin.statistics.transactions') ? 'active' : '' }}">
                                    <i data-feather="bar-chart-2" class="btn-round-md me-3" style="width: 16px; height: 16px;"></i>
                                    <span>Transactions</span>
                                </a>
                            </li>
                            <li class="nav-item">
                                <a href="{{ route('admin.statistics.alumni-distribution') }}" class="nav-content-bttn open-font {{ request()->routeIs('admin.statistics.alumni-distribution') ? 'active' : '' }}">
                                    <i data-feather="pie-chart" class="btn-round-md me-3" style="width: 16px; height: 16px;"></i>
                                    <span>Alumni Distribution</span>
                                </a>
                            </li>
                            @if (auth()->user()?->hasRole('administrator'))
                                <li>
                                    <a href="{{ route('admin.nysc-onboarding') }}" class="nav-content-bttn open-font {{ request()->routeIs('admin.nysc-onboarding') ? 'active' : '' }}">
                                        <i data-feather="flag" class="btn-round-md me-3" style="width: 16px; height: 16px;"></i><span>NYSC Onboarding</span>
                                    </a>
                                </li>
                            @endif
                            <li>
                                <a href="{{ route('admin.clearance-audit') }}" class="nav-content-bttn open-font {{ request()->routeIs('admin.clearance-audit') ? 'active' : '' }}">
                                    <i data-feather="clipboard" class="btn-round-md me-3" style="width: 16px; height: 16px;"></i><span>Clearance Audit</span>
                                </a>
                            </li>
                        </ul>
                    </div>

                    <x-sidebar-my-profile class="mb-2" />
                </div>
            </div>
        </nav>
        <!-- navigation left -->
     
        @if (session()->has('success'))
        <div class="alert alert-success">
            {{ session('success') }}
        </div>
        @endif

        @if (session()->has('error'))
        <div class="alert alert-danger">
            {{ session('error') }}
        </div>
        @endif

        {{ $slot }}

        @stack('styles')

    <script src="/js/plugin.js"></script>
    <script src="/js/lightbox.js"></script>
    <script src="/js/scripts.js"></script>
    <script>
        // Initialize Feather Icons
        document.addEventListener('DOMContentLoaded', function() {
            feather.replace();
        });
    </script>
    
    </div>
    @livewireScripts

    <!-- Scripts -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
    <script src="/js/script.js"></script>
    @stack('scripts')
</body>
</html>