<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Valora mas | @yield('title')</title>
    <link rel="icon" href="{{ asset('img/valoramas.png') }}">
    <!-- CSRF Token -->
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <!-- Bootstrap CSS -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css">
    <!-- Scripts -->
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @yield('styles')
    <style>
        /* Reset básico para evitar conflictos */
        body {
            box-sizing: border-box;
            overflow-x: hidden;
        }

        /* Degradado principal (morado-azul) */
        .sidebar-gradient {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
        }

        .navbar-gradient {
            background: linear-gradient(135deg, rgba(102, 126, 234, 0.1) 0%, rgba(118, 75, 162, 0.1) 100%);
            border-bottom: 1px solid rgba(102, 126, 234, 0.2);
        }

        /* Sidebar: Ancho fijo y visible por defecto */
        #sidebar-wrapper {
            width: 250px;
            min-width: 250px;
            height: 100vh;
            position: fixed;
            top: 0;
            left: 0;
            z-index: 1000;
            transition: margin-left 0.3s ease;
            overflow-y: auto;
            scrollbar-width: thin;
            scrollbar-color: rgba(255, 255, 255, 0.2) rgba(0, 0, 0, 0.1);
        }

        /* Custom scrollbar for sidebar (WebKit browsers) */
        #sidebar-wrapper::-webkit-scrollbar {
            width: 6px;
        }

        #sidebar-wrapper::-webkit-scrollbar-track {
            background: rgba(0, 0, 0, 0.1);
        }

        #sidebar-wrapper::-webkit-scrollbar-thumb {
            background: rgba(255, 255, 255, 0.25);
            border-radius: 3px;
        }

        #sidebar-wrapper::-webkit-scrollbar-thumb:hover {
            background: rgba(255, 255, 255, 0.45);
        }

        /* Contenido principal: Empujado a la derecha y ancho dinámico, ahora flex para footer sticky */
        #page-content-wrapper {
            margin-left: 250px;
            width: calc(100% - 250px);
            min-height: 100vh;
            display: flex;
            flex-direction: column;
            transition: margin-left 0.3s ease, width 0.3s ease;
            box-sizing: border-box;
        }

        /* Contenido principal crece para empujar footer abajo */
        #page-content-wrapper .container-fluid {
            flex: 1;
            padding: 1rem 2rem;
        }

        /* Footer siempre al fondo */
        .footer {
            background: linear-gradient(135deg, rgba(102, 126, 234, 0.05) 0%, rgba(118, 75, 162, 0.05) 100%);
            border-top: 1px solid rgba(102, 126, 234, 0.1);
            margin-top: auto;
            padding: 1rem 0;
        }

        /* Sidebar items */
        .list-group-item {
            background: transparent !important;
            border: none !important;
            color: rgba(255, 255, 255, 0.9) !important;
            transition: all 0.3s ease;
            padding: 1rem 1.5rem;
        }

        .list-group-item:hover {
            background: rgba(255, 255, 255, 0.1) !important;
            color: white !important;
            transform: translateX(5px);
        }

        .sidebar-heading {
            background: rgba(0, 0, 0, 0.2);
            color: white;
            padding: 1.5rem;
            font-weight: bold;
            border-bottom: 1px solid rgba(255, 255, 255, 0.1);
        }

        /* Toggle button */
        #menu-toggle {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            border: none;
            color: white;
            padding: 0.5rem 1rem;
            border-radius: 0.375rem;
            transition: all 0.3s ease;
        }

        #menu-toggle:hover {
            transform: translateY(-2px);
            box-shadow: 0 5px 15px rgba(102, 126, 234, 0.4);
        }

        /* Navbar nav-links */
        .nav-link {
            color: #667eea !important;
            font-weight: 500;
            transition: color 0.3s ease;
        }

        .nav-link:hover {
            color: #764ba2 !important;
        }

        /* Estado toggled: Ocultar sidebar y expandir contenido */
        #wrapper.toggled #sidebar-wrapper {
            margin-left: -250px;
        }

        #wrapper.toggled #page-content-wrapper {
            margin-left: 0;
            width: 100%;
        }

        /* Responsive: En móviles, sidebar oculto por defecto */
        @media (max-width: 768px) {
            #sidebar-wrapper {
                margin-left: -250px;
                /* Oculto por defecto en móvil */
            }

            #page-content-wrapper {
                margin-left: 0;
                width: 100%;
            }

            #wrapper.toggled #sidebar-wrapper {
                margin-left: 0;
                /* Mostrar al togglear en móvil */
            }

            #page-content-wrapper .container-fluid {
                padding: 1rem;
            }
        }
    </style>
</head>

<body>
    <div class="d-flex" id="wrapper">
        <!-- Sidebar -->
        <div class="border-right sidebar-gradient" id="sidebar-wrapper">
            <img src="{{ asset('valoramas.png') }}" alt="Logo Valora Más" style="width: 60%; margin-left: 20%;">
            <div class="sidebar-heading">Valora mas</div>
            <div class="list-group list-group-flush">
                @if(Auth::user()->hasPowerBiRole(1))
                    <a href="{{ url('/home') }}"
                        class="list-group-item list-group-item-action {{ request()->is('home*') ? 'active' : '' }}">
                        <i class="bi bi-house-fill me-2"></i>Inicio
                    </a>
                @endif
                @if(Auth::user()->hasPowerBiRole(2))
                    <a href="{{ route('resumen-ejecutivo.index') }}"
                        class="list-group-item list-group-item-action {{ request()->routeIs('resumen-ejecutivo.*') ? 'active' : '' }}">
                        <i class="bi bi-bar-chart-line me-2"></i>Flujo de Opertivo
                    </a>
                @endif
                @if(Auth::user()->hasPowerBiRole(3))
                    <a href="{{ route('operaciones-cartera.index') }}"
                        class="list-group-item list-group-item-action {{ request()->routeIs('operaciones-cartera.*') ? 'active' : '' }}">
                        <i class="bi bi-briefcase-fill me-2"></i>Movimiento de Inventario de Depositaria
                    </a>
                @endif
                @if(Auth::user()->hasPowerBiRole(4))
                    <a href="{{ route('ventas.index') }}"
                        class="list-group-item list-group-item-action {{ request()->routeIs('ventas.*') ? 'active' : '' }}">
                        <i class="bi bi-cart-check-fill me-2"></i>Ventas y Pagos
                    </a>
                @endif
                @if(Auth::user()->hasPowerBiRole(5))
                    <a href="{{ route('inventario-piso.index') }}"
                        class="list-group-item list-group-item-action {{ request()->routeIs('inventario-piso.*') ? 'active' : '' }}">
                        <i class="bi bi-box-seam me-2"></i>Inventario en Piso
                    </a>
                @endif
                @if(Auth::user()->hasPowerBiRole(6))
                    <a href="{{ route('inventario-apartados.index') }}"
                        class="list-group-item list-group-item-action {{ request()->routeIs('inventario-apartados.*') ? 'active' : '' }}">
                        <i class="bi bi-bookmark-heart-fill me-2"></i>Inventario en Apartados
                    </a>
                @endif
                @if(Auth::user()->hasPowerBiRole(7))
                    <a href="{{ route('inventario-rematado.index') }}"
                        class="list-group-item list-group-item-action {{ request()->routeIs('inventario-rematado.*') ? 'active' : '' }}">
                        <i class="bi bi-hammer me-2"></i>Inventario Rematado
                    </a>
                @endif
                @if(Auth::user()->hasPowerBiRole(20) || Auth::user()->is_admin || (method_exists(Auth::user(), 'hasPermission') && Auth::user()->hasPermission(89)))
                    <a href="{{ route('caminado.index') }}"
                        class="list-group-item list-group-item-action {{ request()->routeIs('caminado.*') ? 'active' : '' }}">
                        <i class="bi bi-hand-index-fill me-2"></i>Caminado
                    </a>
                @endif
                @if(Auth::user()->hasPowerBiRole(8))
                    <a href="{{ route('clientes.index') }}"
                        class="list-group-item list-group-item-action {{ request()->routeIs('clientes.*') ? 'active' : '' }}">
                        <i class="bi bi-people-fill me-2"></i>Clientes
                    </a>
                @endif
                @if(Auth::user()->hasPowerBiRole(9))
                    <a href="{{ route('creditos.index') }}"
                        class="list-group-item list-group-item-action {{ request()->routeIs('creditos.*') || request()->routeIs('inventario-credito.*') ? 'active' : '' }}">
                        <i class="bi bi-credit-card-2-front-fill me-2"></i>Créditos y Cartera
                    </a>
                @endif
                @if(Auth::user()->hasPowerBiRole(21) || Auth::user()->is_admin || (method_exists(Auth::user(), 'hasPermission') && (Auth::user()->hasPermission(84) || Auth::user()->hasPermission(85))))
                    <a href="{{ route('credito-externo.index') }}"
                        class="list-group-item list-group-item-action {{ request()->routeIs('credito-externo.*') ? 'active' : '' }}">
                        <i class="bi bi-wallet2 me-2"></i>Crédito Externo (Atrato)
                    </a>
                @endif
                @if(Auth::user()->hasPowerBiRole(22) || Auth::user()->is_admin || (method_exists(Auth::user(), 'hasPermission') && (Auth::user()->hasPermission(30) || Auth::user()->hasPermission(31))))
                    <a href="{{ route('tarjetas-lealtad.index') }}"
                        class="list-group-item list-group-item-action {{ request()->routeIs('tarjetas-lealtad.*') ? 'active' : '' }}">
                        <i class="bi bi-star-fill me-2"></i>Tarjetas de Lealtad
                    </a>
                @endif
                @if(Auth::user()->hasPowerBiRole(10))
                    <a href="{{ route('certificados.index') }}"
                        class="list-group-item list-group-item-action {{ request()->routeIs('certificados.*') ? 'active' : '' }}">
                        <i class="bi bi-shield-check me-2"></i>Certificados de Confianza
                    </a>
                @endif
                @if(Auth::user()->hasPowerBiRole(11))
                    <a href="{{ route('gastos-finanzas.index') }}"
                        class="list-group-item list-group-item-action {{ request()->routeIs('gastos-finanzas.*') ? 'active' : '' }}">
                        <i class="bi bi-cash-stack me-2"></i>Gastos y Finanzas
                    </a>
                @endif
                @if(Auth::user()->hasPowerBiRole(12))
                    <a href="{{ route('bancos.index') }}"
                        class="list-group-item list-group-item-action {{ request()->routeIs('bancos.*') ? 'active' : '' }}">
                        <i class="bi bi-bank2 me-2"></i>Bancos y Flujos
                    </a>
                @endif
                @if(Auth::user()->hasPowerBiRole(13))
                    <a href="{{ route('reporte-pagos-tarjeta.index') }}"
                        class="list-group-item list-group-item-action {{ request()->routeIs('reporte-pagos-tarjeta.*') ? 'active' : '' }}">
                        <i class="bi bi-credit-card me-2"></i>Reporte Pagos con Tarjeta
                    </a>
                @endif
                @if(Auth::user()->hasPowerBiRole(14))
                    <a href="{{ route('control-caja-arqueos.index') }}"
                        class="list-group-item list-group-item-action {{ request()->routeIs('control-caja-arqueos.*') ? 'active' : '' }}">
                        <i class="bi bi-cash-coin me-2"></i>Control de Caja y Arqueos
                    </a>
                @endif
                @if(Auth::user()->hasPowerBiRole(15))
                    <a href="{{ route('colaboradores.index') }}"
                        class="list-group-item list-group-item-action {{ request()->routeIs('colaboradores.*') ? 'active' : '' }}">
                        <i class="bi bi-people-fill me-2"></i>Productividad Personal
                    </a>
                @endif
                @if(Auth::user()->hasPowerBiRole(16))
                    <a href="{{ route('bonos-comisiones.index') }}"
                        class="list-group-item list-group-item-action {{ request()->routeIs('bonos-comisiones.*') ? 'active' : '' }}">
                        <i class="bi bi-award-fill me-2"></i>Bonos y Comisiones
                    </a>
                @endif
                @if(Auth::user()->hasPowerBiRole(17))
                    <a href="{{ route('metas-forecast.index') }}"
                        class="list-group-item list-group-item-action {{ request()->routeIs('metas-forecast.*') ? 'active' : '' }}">
                        <i class="bi bi-bullseye me-2"></i>Metas y Forecast
                    </a>
                @endif
                @if(Auth::user()->hasPowerBiRole(18))
                    <a href="{{ route('tablero-control.index') }}"
                        class="list-group-item list-group-item-action {{ request()->routeIs('tablero-control.*') ? 'active' : '' }}">
                        <i class="bi bi-speedometer2 me-2"></i>Tablero de Control
                    </a>
                @endif
                @if(Auth::user()->hasPowerBiRole(19))
                    <a href="{{ route('graficas.index') }}"
                        class="list-group-item list-group-item-action {{ request()->routeIs('graficas.*') ? 'active' : '' }}">
                        <i class="bi bi-pie-chart-fill me-2"></i>Dashboard de Gráficas
                    </a>
                @endif
                @if(Auth::user()->hasMysondaAccess())
                    <a href="{{ route('mysonda.index') }}"
                        class="list-group-item list-group-item-action {{ request()->routeIs('mysonda.*') ? 'active' : '' }}">
                        <i class="bi bi-diagram-3-fill me-2"></i>MySonda (Operaciones)
                    </a>
                @endif
                <a class="list-group-item list-group-item-action" href="{{ route('logout') }}" onclick="event.preventDefault();
                                 document.getElementById('logout-form').submit();">
                    <i class="bi bi-door-open-fill me-2" aria-hidden="true"></i>Salir
                </a>
                <form id="logout-form" action="{{ route('logout') }}" method="POST" class="d-none">
                    @csrf
                </form>
            </div>
        </div>
        <!-- /#sidebar-wrapper -->

        <!-- Page Content -->
        <div id="page-content-wrapper">
            <nav class="navbar navbar-expand-lg navbar-light navbar-gradient border-bottom">
                <div class="container-fluid">
                    <!-- Botón toggle -->
                    <button class="btn btn-primary" id="menu-toggle"><i class="bi bi-list"></i></button>

                    <!-- Navbar collapse para notificaciones -->
                    <div class="collapse navbar-collapse" id="navbarSupportedContent">
                        <ul class="navbar-nav ms-auto mt-2 mt-lg-0">
                            <li class="nav-item">
                                <a class="nav-link" href="#">{{Auth::user()->nombre}} {{Auth::user()->primer_apellido}}
                                    {{Auth::user()->segundo_apellido}}</a>
                            </li>
                        </ul>
                    </div>
                </div>
            </nav>

            <div class="container-fluid">
                @yield('content')
            </div>

            <footer class="footer mt-auto py-3 bg-light">
                <div class="container text-center">
                    <span class="text-muted">Copyright&copy; {{ date('Y')}} Sistema Integral de Aplicaciones •
                        Tecnologías de información</span>
                </div>
            </footer>
        </div>
        <!-- /#page-content-wrapper -->
    </div>
    <!-- /#wrapper -->

    <script>
        // Sincronizar filtro de sucursal desde la sesión
        document.addEventListener('DOMContentLoaded', function () {
            const sucursalSelect = document.getElementById('sucursal_id');
            if (sucursalSelect) {
                const sessionSucursalId = @json(session('sucursal_id', ''));
                if (sessionSucursalId !== null && sessionSucursalId !== '') {
                    const hasOption = Array.from(sucursalSelect.options).some(opt => opt.value == sessionSucursalId);
                    if (hasOption) {
                        sucursalSelect.value = sessionSucursalId;
                    } else if (sessionSucursalId === 'todas') {
                        const emptyOpt = Array.from(sucursalSelect.options).find(opt => opt.value === '');
                        if (emptyOpt) sucursalSelect.value = '';
                    }
                }
                if (sucursalSelect.selectedIndex < 0 && sucursalSelect.options.length > 0) {
                    sucursalSelect.selectedIndex = 0;
                }
            }
        });
    </script>

    <!-- Bootstrap JS -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>

    @yield('scripts')

    <script>
        document.getElementById("menu-toggle").addEventListener("click", function (e) {
            e.preventDefault();
            document.getElementById("wrapper").classList.toggle("toggled");
        });
    </script>
</body>

</html>