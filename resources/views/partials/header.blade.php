<header class="header-area bg-white mb-4 rounded-bottom-15" id="header-area">
    <div class="header-bar">
        <div class="header-left">
            <button type="button" class="header-burger-menu bg-transparent p-0 border-0 flex-shrink-0" id="header-burger-menu" aria-label="Toggle menu">
                <span class="material-symbols-outlined">menu</span>
            </button>
            <div class="d-flex align-items-center min-w-0">
                <span class="material-symbols-outlined text-primary me-2 flex-shrink-0">local_hospital</span>
                <h6 class="header-facility-title mb-0 fw-semibold text-dark">
                    @auth
                        {{ auth()->user()->facility->name ?? 'BOSCHMA EHR' }}
                    @else
                        BOSCHMA EHR
                    @endauth
                </h6>
            </div>
        </div>

        <div class="right-header-content">
            <ul class="d-flex align-items-center justify-content-end ps-0 mb-0 list-unstyled gap-2 gap-sm-3">
                @auth
                <li class="header-right-item d-none d-md-inline-flex">
                    <span class="badge bg-primary-subtle text-primary px-3 py-2 rounded-pill">
                        <span class="material-symbols-outlined fs-14 me-1 align-middle">badge</span>
                        {{ auth()->user()->roles->first()->name ?? 'User' }}
                    </span>
                </li>
                @endauth

                <li class="header-right-item">
                    <div class="light-dark">
                        <button type="button" class="switch-toggle settings-btn dark-btn p-0 bg-transparent" id="switch-toggle" aria-label="Toggle dark mode">
                            <span class="dark"><i class="material-symbols-outlined">light_mode</i></span>
                            <span class="light"><i class="material-symbols-outlined">dark_mode</i></span>
                        </button>
                    </div>
                </li>

                <li class="header-right-item">
                    <div class="dropdown notifications">
                        <button class="btn btn-secondary dropdown-toggle border-0 p-0 position-relative" type="button" data-bs-toggle="dropdown" aria-expanded="false" aria-label="Notifications">
                            <span class="material-symbols-outlined">notifications</span>
                            <span class="badge bg-danger rounded-circle position-absolute notification-badge">0</span>
                        </button>
                        <div class="dropdown-menu dropdown-lg p-0 border-0 dropdown-menu-end">
                            <span class="fw-semibold fs-15 text-secondary title d-flex justify-content-between align-items-center">
                                Notifications
                                <span class="badge bg-primary-subtle text-primary rounded-pill">0 New</span>
                            </span>
                            <div class="max-h-275" data-simplebar>
                                <div class="notification-menu">
                                    <p class="text-center text-muted py-4">No new notifications</p>
                                </div>
                            </div>
                        </div>
                    </div>
                </li>

                <li class="header-right-item">
                    <div class="dropdown admin-profile">
                        <button class="btn btn-secondary dropdown-toggle border-0 bg-transparent p-0" type="button" data-bs-toggle="dropdown" aria-expanded="false" aria-label="Account menu">
                            <div class="d-flex align-items-center">
                                <div class="position-relative">
                                    <div class="wh-40 bg-primary-subtle rounded-circle d-flex align-items-center justify-content-center">
                                        <span class="material-symbols-outlined text-primary">person</span>
                                    </div>
                                    <span class="active-status position-absolute bg-success rounded-circle"></span>
                                </div>
                                <div class="ms-2 text-start d-none d-lg-block header-profile-meta">
                                    <span class="d-block fs-14 fw-medium text-dark text-truncate">
                                        @auth
                                            {{ auth()->user()->name ?? 'User' }}
                                        @else
                                            Guest
                                        @endauth
                                    </span>
                                    <span class="d-block fs-12 text-muted text-truncate">
                                        @auth
                                            {{ auth()->user()->email ?? '' }}
                                        @endauth
                                    </span>
                                </div>
                            </div>
                        </button>
                        <div class="dropdown-menu dropdown-lg border-0 dropdown-menu-end">
                            <div class="d-flex align-items-center info border-bottom pb-3 gap-3">
                                <div class="flex-shrink-0">
                                    <div class="bg-primary-subtle rounded-circle d-flex align-items-center justify-content-center" style="width:44px;height:44px">
                                        <span class="material-symbols-outlined text-primary fs-4">person</span>
                                    </div>
                                </div>
                                <div class="flex-grow-1 min-w-0">
                                    <h6 class="fw-semibold mb-1" style="font-size:14px">
                                        @auth
                                            {{ auth()->user()->name ?? 'User' }}
                                        @else
                                            Guest
                                        @endauth
                                    </h6>
                                    <span class="fs-13 text-muted d-block">
                                        @auth
                                            {{ auth()->user()->roles->first()->name ?? 'User' }}
                                        @endauth
                                    </span>
                                </div>
                            </div>
                            <ul class="admin-link ps-0 mb-0 list-unstyled mt-3">
                                <li>
                                    <a class="dropdown-item d-flex align-items-center text-body" href="{{ route('dashboard') }}">
                                        <i class="material-symbols-outlined">dashboard</i>
                                        <span class="ms-2">Dashboard</span>
                                    </a>
                                </li>
                                <li>
                                    <form action="{{ route('logout') }}" method="POST" class="d-inline">
                                        @csrf
                                        <button type="submit" class="dropdown-item d-flex align-items-center text-body w-100 border-0 bg-transparent">
                                            <i class="material-symbols-outlined text-danger">logout</i>
                                            <span class="ms-2 text-danger">Logout</span>
                                        </button>
                                    </form>
                                </li>
                            </ul>
                        </div>
                    </div>
                </li>
            </ul>
        </div>
    </div>
</header>
