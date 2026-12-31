@extends('employees.layouts.main')

@section('title', 'MySonda - Resumen de Operaciones y Detalle')

@section('styles')
<style>
    .mysonda-card {
        border: 0;
        border-radius: 0.75rem;
        box-shadow: 0 0.125rem 0.5rem rgba(0, 0, 0, 0.06);
        transition: transform 0.15s ease, box-shadow 0.15s ease;
    }
    .mysonda-card.clickable { cursor: pointer; }
    .mysonda-card.clickable:hover {
        transform: translateY(-3px);
        box-shadow: 0 0.5rem 1.25rem rgba(102, 126, 234, 0.18);
    }
    .mysonda-section-title {
        font-size: 0.8rem;
        font-weight: 700;
        letter-spacing: 0.04em;
        text-transform: uppercase;
        border-bottom: 2px solid #667eea;
        padding-bottom: 0.35rem;
        margin-bottom: 0.75rem;
        color: #343a40;
        display: flex;
        justify-content: space-between;
        align-items: center;
    }
    .kv-row {
        display: flex;
        justify-content: space-between;
        font-size: 0.88rem;
        padding: 0.18rem 0;
    }
    .kv-row.total-row {
        border-top: 1px solid #dee2e6;
        margin-top: 0.35rem;
        padding-top: 0.4rem;
        font-weight: 700;
        font-size: 0.95rem;
    }
    .kv-label { color: #6c757d; }
    .kv-val { font-variant-numeric: tabular-nums; font-weight: 600; color: #212529; }
    .table-detail th {
        font-size: 0.78rem;
        text-transform: uppercase;
        white-space: nowrap;
        background-color: #f8f9fa;
        position: sticky;
        top: 0;
        z-index: 2;
    }
    .table-detail td {
        font-size: 0.84rem;
        vertical-align: middle;
    }
    .table-scroll {
        max-height: 560px;
        overflow-y: auto;
    }
    .num { text-align: right; font-variant-numeric: tabular-nums; white-space: nowrap; }
    #mysonda-loading {
        position: fixed;
        inset: 0;
        background: rgba(255,255,255,0.78);
        z-index: 9999;
        display: flex;
        flex-direction: column;
        align-items: center;
        justify-content: center;
    }
    .nav-pills-mysonda .nav-link {
        color: #495057 !important;
        font-size: 0.85rem;
        padding: 0.45rem 0.85rem;
        border-radius: 0.5rem;
    }
    .nav-pills-mysonda .nav-link.active {
        background: linear-gradient(135deg, #667eea 0%, #764ba2 100%) !important;
        color: #ffffff !important;
    }
</style>
@endsection

@section('content')
<div id="mysonda-loading">
    <div class="spinner-border text-primary mb-2" role="status"></div>
    <div class="fw-semibold text-muted">Consultando sucursales MySonda en tiempo real...</div>
</div>

<div class="container-fluid py-3">
    <!-- Encabezado -->
    <div class="d-flex flex-wrap justify-content-between align-items-center mb-3 gap-2">
        <div>
            <h4 class="fw-bold text-dark mb-0">
                <i class="bi bi-diagram-3-fill text-primary me-2"></i>MySonda — Resumen de Operaciones y Detalle
            </h4>
            <small class="text-muted">Módulo independiente Fase 1 • Datos replicados en tiempo real desde sucursales MySonda</small>
        </div>
        <div class="d-flex gap-2">
            <button type="button" class="btn btn-outline-secondary btn-sm" onclick="setQuickRange('hoy')">Hoy</button>
            <button type="button" class="btn btn-outline-secondary btn-sm" onclick="setQuickRange('ayer')">Ayer</button>
            <button type="button" class="btn btn-outline-secondary btn-sm" onclick="setQuickRange('mes')">Mes actual</button>
            <button type="button" class="btn btn-primary btn-sm" onclick="downloadDepositariaExcel()">
                <i class="bi bi-box-arrow-down me-1"></i>Descargar Depositaría
            </button>
            <button type="button" class="btn btn-outline-primary btn-sm" onclick="downloadVitrinaExcel()">
                <i class="bi bi-shop me-1"></i>Descargar Vitrina
            </button>
            <div class="btn-group btn-group-sm">
                <button type="button" class="btn btn-success" onclick="exportToExcel(true)">
                    <i class="bi bi-file-earmark-excel me-1"></i>Exportar Excel
                </button>
                <button type="button" class="btn btn-success dropdown-toggle dropdown-toggle-split" data-bs-toggle="dropdown" aria-expanded="false">
                    <span class="visually-hidden">Opciones Excel</span>
                </button>
                <ul class="dropdown-menu dropdown-menu-end">
                    <li><a class="dropdown-item" href="#" onclick="event.preventDefault(); exportToExcel(true);"><i class="bi bi-journals me-2 text-success"></i>Reporte completo (Resumen + todas las hojas)</a></li>
                    <li><a class="dropdown-item" href="#" onclick="event.preventDefault(); exportToExcel(false);"><i class="bi bi-funnel me-2 text-primary"></i>Solo Resumen + pestaña actual (filtrada)</a></li>
                </ul>
            </div>
        </div>
    </div>

    <!-- Filtros -->
    <div class="card mysonda-card mb-4">
        <div class="card-body">
            <form id="mysonda-filter-form" class="row g-3 align-items-end">
                @if(auth()->check() && auth()->user()->getPbiRoleType() === 'super_admin')
                <div class="col-md-2">
                    <label class="form-label fw-semibold small mb-1">Regional</label>
                    <select name="regional_user_id" id="regional_user_id" class="form-select form-select-sm"
                        onchange="const u=new URL(window.location.href); if(this.value){u.searchParams.set('regional_user_id',this.value);}else{u.searchParams.delete('regional_user_id');} u.searchParams.delete('sucursal_id'); window.location.href=u.toString();">
                        <option value="">-- Todos --</option>
                        @foreach($regionales ?? [] as $reg)
                            <option value="{{ $reg->id }}" {{ (isset($regionalUserId) && $regionalUserId == $reg->id) ? 'selected' : '' }}>
                                {{ $reg->nombre_completo }}
                            </option>
                        @endforeach
                    </select>
                </div>
                @endif

                <div class="col-md-3">
                    <label class="form-label fw-semibold small mb-1">Sucursal MySonda</label>
                    <select name="sucursal_id" id="mysonda_sucursal_id" class="form-select form-select-sm">
                        <option value="">-- Todas las Sucursales MySonda ({{ count($sucursales) }}) --</option>
                        @foreach($sucursales as $suc)
                            <option value="{{ $suc->id_valora_mas }}" {{ request('sucursal_id') == $suc->id_valora_mas ? 'selected' : '' }}>
                                {{ trim($suc->nombre) }} (BD #{{ $suc->id_valora_mas }})
                            </option>
                        @endforeach
                    </select>
                </div>

                <div class="col-md-2">
                    <label class="form-label fw-semibold small mb-1">Fecha Desde</label>
                    <input type="date" name="fecha_inicio" id="fecha_inicio" value="{{ $fechaInicio }}" class="form-control form-control-sm">
                </div>

                <div class="col-md-2">
                    <label class="form-label fw-semibold small mb-1">Fecha Hasta</label>
                    <input type="date" name="fecha_fin" id="fecha_fin" value="{{ $fechaFin }}" class="form-control form-control-sm">
                </div>

                <div class="col-md-3 d-flex gap-2">
                    <button type="submit" class="btn btn-primary btn-sm flex-grow-1">
                        <i class="bi bi-search me-1"></i>Consultar
                    </button>
                </div>
            </form>
        </div>
    </div>

    <!-- Alertas de error si alguna BD falla -->
    <div id="mysonda-errors" class="d-none mb-3"></div>

    <!-- BLOQUE 1: RESUMEN DE OPERACIONES (Espejo del reporte oficial MySonda) -->
    <div class="row g-3 mb-4" id="resumen-grid">
        <!-- EMPEÑOS -->
        <div class="col-lg-4 col-md-6">
            <div class="card mysonda-card clickable h-100" onclick="activateTab('tab-empenos')">
                <div class="card-body">
                    <div class="mysonda-section-title">
                        <span><i class="bi bi-bag-plus text-primary me-1"></i>Empeños</span>
                        <span class="badge bg-primary" id="badge-emp-cnt">0</span>
                    </div>
                    <div class="kv-row"><span class="kv-label">Contratos:</span><span class="kv-val" id="emp-contratos">0</span></div>
                    <div class="kv-row"><span class="kv-label">Prendas:</span><span class="kv-val" id="emp-prendas">0</span></div>
                    <div class="kv-row"><span class="kv-label">Avalúo:</span><span class="kv-val" id="emp-avaluo">$0.00</span></div>
                    <div class="kv-row total-row"><span class="kv-label">Préstamo:</span><span class="kv-val text-primary" id="emp-prestamo">$0.00</span></div>
                </div>
            </div>
        </div>

        <!-- REFRENDOS -->
        <div class="col-lg-4 col-md-6">
            <div class="card mysonda-card clickable h-100" onclick="activateTab('tab-refrendos')">
                <div class="card-body">
                    <div class="mysonda-section-title">
                        <span><i class="bi bi-arrow-repeat text-info me-1"></i>Refrendos</span>
                        <span class="badge bg-info text-dark" id="badge-ref-cnt">0</span>
                    </div>
                    <div class="kv-row"><span class="kv-label">Contratos / Prendas:</span><span class="kv-val" id="ref-contratos">0 / 0</span></div>
                    <div class="kv-row"><span class="kv-label">Préstamo:</span><span class="kv-val" id="ref-prestamo">$0.00</span></div>
                    <div class="kv-row"><span class="kv-label">Pago a Cuenta:</span><span class="kv-val" id="ref-pago">$0.00</span></div>
                    <div class="kv-row"><span class="kv-label">Intereses / Descuentos:</span><span class="kv-val" id="ref-int-desc">$0.00 / $0.00</span></div>
                    <div class="kv-row"><span class="kv-label">IVA:</span><span class="kv-val" id="ref-iva">$0.00</span></div>
                    <div class="kv-row total-row"><span class="kv-label">Total Cobrado:</span><span class="kv-val text-info" id="ref-total">$0.00</span></div>
                </div>
            </div>
        </div>

        <!-- DESEMPEÑOS -->
        <div class="col-lg-4 col-md-6">
            <div class="card mysonda-card clickable h-100" onclick="activateTab('tab-desempenos')">
                <div class="card-body">
                    <div class="mysonda-section-title">
                        <span><i class="bi bi-check2-circle text-success me-1"></i>Desempeños</span>
                        <span class="badge bg-success" id="badge-des-cnt">0</span>
                    </div>
                    <div class="kv-row"><span class="kv-label">Contratos / Prendas:</span><span class="kv-val" id="des-contratos">0 / 0</span></div>
                    <div class="kv-row"><span class="kv-label">Préstamo:</span><span class="kv-val" id="des-prestamo">$0.00</span></div>
                    <div class="kv-row"><span class="kv-label">Intereses (Int + Alm + Otros):</span><span class="kv-val" id="des-intereses">$0.00</span></div>
                    <div class="kv-row"><span class="kv-label">Descuentos:</span><span class="kv-val" id="des-descuentos">$0.00</span></div>
                    <div class="kv-row"><span class="kv-label">IVA:</span><span class="kv-val" id="des-iva">$0.00</span></div>
                    <div class="kv-row total-row"><span class="kv-label">Total Cobrado:</span><span class="kv-val text-success" id="des-total">$0.00</span></div>
                </div>
            </div>
        </div>

        <!-- VENTA PRENDAS -->
        <div class="col-lg-4 col-md-6">
            <div class="card mysonda-card clickable h-100" onclick="activateTab('tab-ventas')">
                <div class="card-body">
                    <div class="mysonda-section-title">
                        <span><i class="bi bi-cart-check text-warning me-1"></i>Venta Prendas</span>
                        <span class="badge bg-warning text-dark" id="badge-vta-cnt">0</span>
                    </div>
                    <div class="kv-row"><span class="kv-label">Prendas / Peso (g):</span><span class="kv-val" id="vta-prendas">0 / 0.00</span></div>
                    <div class="kv-row"><span class="kv-label">Préstamo (Costo):</span><span class="kv-val" id="vta-prestamo">$0.00</span></div>
                    <div class="kv-row"><span class="kv-label">Avalúo / Precio Vitrina:</span><span class="kv-val" id="vta-avaluo">$0.00</span></div>
                    <div class="kv-row"><span class="kv-label">Ventas:</span><span class="kv-val text-dark" id="vta-total">$0.00</span></div>
                    <div class="kv-row total-row"><span class="kv-label">Utilidad de Venta:</span><span class="kv-val text-success" id="vta-utilidad">$0.00</span></div>
                </div>
            </div>
        </div>

        <!-- APARTADOS LIQUIDADOS -->
        <div class="col-lg-4 col-md-6">
            <div class="card mysonda-card clickable h-100" onclick="activateTab('tab-apliq')">
                <div class="card-body">
                    <div class="mysonda-section-title">
                        <span><i class="bi bi-bookmark-check text-secondary me-1"></i>Apartados Liquidados</span>
                        <span class="badge bg-secondary" id="badge-apliq-cnt">0</span>
                    </div>
                    <div class="kv-row"><span class="kv-label">Prendas / Peso (g):</span><span class="kv-val" id="apliq-prendas">0 / 0.00</span></div>
                    <div class="kv-row"><span class="kv-label">Préstamo:</span><span class="kv-val" id="apliq-prestamo">$0.00</span></div>
                    <div class="kv-row"><span class="kv-label">Precio:</span><span class="kv-val" id="apliq-precio">$0.00</span></div>
                    <div class="kv-row total-row"><span class="kv-label">Abonado:</span><span class="kv-val" id="apliq-abonado">$0.00</span></div>
                </div>
            </div>
        </div>

        <!-- ABONOS / APARTADOS -->
        <div class="col-lg-4 col-md-6">
            <div class="card mysonda-card clickable h-100" onclick="activateTab('tab-abonos')">
                <div class="card-body">
                    <div class="mysonda-section-title">
                        <span><i class="bi bi-cash-coin text-primary me-1"></i>Abonos / Apartados</span>
                        <span class="badge bg-secondary" id="badge-abo-cnt">0</span>
                    </div>
                    <div class="kv-row"><span class="kv-label">Prendas / Peso (g):</span><span class="kv-val" id="abo-prendas">0 / 0.00</span></div>
                    <div class="kv-row"><span class="kv-label">Préstamo:</span><span class="kv-val" id="abo-prestamo">$0.00</span></div>
                    <div class="kv-row"><span class="kv-label">Precio:</span><span class="kv-val" id="abo-precio">$0.00</span></div>
                    <div class="kv-row total-row"><span class="kv-label">Total Abonos:</span><span class="kv-val text-primary" id="abo-total">$0.00</span></div>
                </div>
            </div>
        </div>

        <!-- ENTRADAS VS SALIDAS (CAJA / BÓVEDA) -->
        <div class="col-lg-6">
            <div class="card mysonda-card clickable h-100" onclick="activateTab('tab-auxiliar')">
                <div class="card-body">
                    <div class="mysonda-section-title">
                        <span><i class="bi bi-safe2 text-dark me-1"></i>Entradas vs Salidas (Caja y Bóveda)</span>
                        <span class="small text-muted">Ver Libro Auxiliar →</span>
                    </div>
                    <div class="row">
                        <div class="col-sm-6">
                            <div class="kv-row"><span class="kv-label">Saldo Inicial Bóveda:</span><span class="kv-val" id="flu-ini-bov">$0.00</span></div>
                            <div class="kv-row"><span class="kv-label">Aportación Bóveda:</span><span class="kv-val" id="flu-apo-bov">$0.00</span></div>
                            <div class="kv-row"><span class="kv-label">Retiros Bóveda:</span><span class="kv-val" id="flu-ret-bov">$0.00</span></div>
                            <div class="kv-row"><span class="kv-label">Dotación a Caja:</span><span class="kv-val" id="flu-dot-caja">$0.00</span></div>
                            <div class="kv-row"><span class="kv-label">Retiros de Caja:</span><span class="kv-val" id="flu-ret-caja">$0.00</span></div>
                            <div class="kv-row"><span class="kv-label">Cobros Tarjeta:</span><span class="kv-val" id="flu-tarj">$0.00</span></div>
                        </div>
                        <div class="col-sm-6">
                            <div class="kv-row"><span class="kv-label">Demasías:</span><span class="kv-val" id="flu-dem">$0.00</span></div>
                            <div class="kv-row"><span class="kv-label">Entradas (Caja):</span><span class="kv-val text-success" id="flu-entradas">$0.00</span></div>
                            <div class="kv-row"><span class="kv-label">Salidas (Caja):</span><span class="kv-val text-danger" id="flu-salidas">$0.00</span></div>
                            <div class="kv-row total-row"><span class="kv-label">Efectivo Caja:</span><span class="kv-val text-primary" id="flu-ef-caja">$0.00</span></div>
                            <div class="kv-row"><span class="kv-label">Efectivo Bóveda:</span><span class="kv-val" id="flu-ef-bov">$0.00</span></div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- OTROS + SNAPSHOT CARTERA E INVENTARIO -->
        <div class="col-lg-6">
            <div class="card mysonda-card h-100">
                <div class="card-body">
                    <div class="mysonda-section-title">
                        <span><i class="bi bi-pie-chart text-primary me-1"></i>Otros Conceptos + Cartera e Inventario Actual</span>
                    </div>
                    <div class="row">
                        <div class="col-sm-6">
                            <div class="kv-row"><span class="kv-label">Reimpresiones:</span><span class="kv-val" id="otr-reimp">$0.00</span></div>
                            <div class="kv-row"><span class="kv-label">Comisión Tarjetas:</span><span class="kv-val" id="otr-comtarj">$0.00</span></div>
                            <div class="kv-row"><span class="kv-label">Gastos del periodo:</span><span class="kv-val text-danger" id="otr-gastos">$0.00</span></div>
                            <hr class="my-2">
                            <div class="kv-row"><span class="kv-label">Empeños Oro / Plata:</span><span class="kv-val" id="fam-emp-op">$0.00 / $0.00</span></div>
                            <div class="kv-row"><span class="kv-label">Empeños Varios / Autos:</span><span class="kv-val" id="fam-emp-va">$0.00 / $0.00</span></div>
                        </div>
                        <div class="col-sm-6">
                            <div class="kv-row"><span class="kv-label">Cartera Vigente:</span><span class="kv-val text-success" id="car-vigente">$0.00</span></div>
                            <div class="kv-row"><span class="kv-label">Cartera Vencida:</span><span class="kv-val text-danger" id="car-vencida">$0.00</span></div>
                            <hr class="my-2">
                            <div class="kv-row"><span class="kv-label">Inv. Piso (Piezas):</span><span class="kv-val" id="inv-piezas">0</span></div>
                            <div class="kv-row"><span class="kv-label">Inv. Piso (Préstamo):</span><span class="kv-val" id="inv-costo">$0.00</span></div>
                            <div class="kv-row"><span class="kv-label">Inv. Piso (Precio Venta):</span><span class="kv-val text-primary" id="inv-precio">$0.00</span></div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- BLOQUE 2: RESUMEN POR SUCURSAL -->
    <div class="card mysonda-card mb-4">
        <div class="card-body">
            <div class="mysonda-section-title">
                <span><i class="bi bi-building text-primary me-1"></i>Comparativo por Sucursal MySonda</span>
            </div>
            <div class="table-responsive">
                <table class="table table-sm table-hover table-detail mb-0">
                    <thead>
                        <tr>
                            <th>Sucursal</th>
                            <th class="num">Empeños ($)</th>
                            <th class="num">Refrendos ($)</th>
                            <th class="num">Refrendo (Préstamo + Intereses)</th>
                            <th class="num">Desempeños ($)</th>
                            <th class="num">Ventas ($)</th>
                            <th class="num">Abonos Ap. ($)</th>
                            <th class="num">Gastos ($)</th>
                            <th class="num">Entradas Caja</th>
                            <th class="num">Salidas Caja</th>
                            <th class="num">Efectivo Caja</th>
                            <th class="num">Cartera Activa</th>
                        </tr>
                    </thead>
                    <tbody id="tbody-sucursales">
                        <tr><td colspan="12" class="text-center text-muted py-3">Sin datos</td></tr>
                    </tbody>
                    <tfoot id="tfoot-sucursales" class="table-light fw-bold border-top border-2"></tfoot>
                </table>
            </div>
        </div>
    </div>

    <!-- BLOQUE 3: DETALLE DE TODOS LOS MOVIMIENTOS -->
    <div class="card mysonda-card">
        <div class="card-body">
            <div class="d-flex flex-wrap justify-content-between align-items-center mb-3 gap-2">
                <h5 class="fw-bold mb-0">
                    <i class="bi bi-list-ul text-primary me-2"></i>Detalle de Todos los Movimientos
                </h5>
                <div class="d-flex gap-2 align-items-center">
                    <div class="input-group input-group-sm" style="width: 280px;">
                        <span class="input-group-text bg-white"><i class="bi bi-search"></i></span>
                        <input type="text" id="detail-search" class="form-control" placeholder="Buscar folio, cliente, artículo, cuenta...">
                    </div>
                </div>
            </div>

            <ul class="nav nav-pills nav-pills-mysonda flex-wrap gap-1 mb-3" id="detail-tabs" role="tablist">
                <li class="nav-item"><button class="nav-link active" data-tab="tab-unificado" type="button">Todos (<span id="cnt-unificado">0</span>)</button></li>
                <li class="nav-item"><button class="nav-link" data-tab="tab-empenos" type="button">Empeños (<span id="cnt-empenos">0</span>)</button></li>
                <li class="nav-item"><button class="nav-link" data-tab="tab-refrendos" type="button">Refrendos (<span id="cnt-refrendos">0</span>)</button></li>
                <li class="nav-item"><button class="nav-link" data-tab="tab-desempenos" type="button">Desempeños (<span id="cnt-desempenos">0</span>)</button></li>
                <li class="nav-item"><button class="nav-link" data-tab="tab-ventas" type="button">Venta Prendas (<span id="cnt-ventas">0</span>)</button></li>
                <li class="nav-item"><button class="nav-link" data-tab="tab-apliq" type="button">Ap. Liquidados (<span id="cnt-apliq">0</span>)</button></li>
                <li class="nav-item"><button class="nav-link" data-tab="tab-abonos" type="button">Abonos/Apartados (<span id="cnt-abonos">0</span>)</button></li>
                <li class="nav-item"><button class="nav-link" data-tab="tab-otros" type="button">Gastos / Tarjetas / Reimp. (<span id="cnt-otros">0</span>)</button></li>
                <li class="nav-item"><button class="nav-link" data-tab="tab-auxiliar" type="button">Libro Auxiliar (<span id="cnt-auxiliar">0</span>)</button></li>
            </ul>

            <datalist id="ventas-articulos-datalist"></datalist>
            <div class="table-responsive table-scroll border rounded">
                <table class="table table-sm table-striped table-hover table-detail mb-0" id="detail-table">
                    <thead id="detail-thead"></thead>
                    <tbody id="detail-tbody"></tbody>
                    <tfoot id="detail-tfoot" class="table-light fw-bold"></tfoot>
                </table>
            </div>
        </div>
    </div>
</div>
@endsection

@section('scripts')
<script src="https://cdn.jsdelivr.net/npm/exceljs@4.4.0/dist/exceljs.min.js"></script>
<script>
let currentPayload = null;
let activeTabKey = 'tab-unificado';
let ventasFilterArticulo = '';
let ventasFilterFamilia = '';

const fmtMoney = (n) => '$' + Number(n || 0).toLocaleString('es-MX', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
const fmtNum = (n, dec = 0) => Number(n || 0).toLocaleString('es-MX', { minimumFractionDigits: dec, maximumFractionDigits: dec });

function calcRefrendoPrestamoIntereses(sr) {
    return Number(sr.refrendos.intereses || 0)
        + Number(sr.refrendos.iva || 0)
        - Number(sr.refrendos.descuentos || 0)
        + Number(sr.desempenos.intereses || 0)
        + Number(sr.desempenos.iva || 0)
        - Number(sr.desempenos.descuentos || 0);
}

function escHtml(v) {
    return String(v ?? '')
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;')
        .replace(/'/g, '&#39;');
}

function setQuickRange(preset) {
    const today = new Date();
    const toIso = (d) => d.getFullYear() + '-' + String(d.getMonth() + 1).padStart(2, '0') + '-' + String(d.getDate()).padStart(2, '0');
    let d1 = new Date(today), d2 = new Date(today);
    if (preset === 'ayer') {
        d1.setDate(today.getDate() - 1);
        d2.setDate(today.getDate() - 1);
    } else if (preset === 'mes') {
        d1 = new Date(today.getFullYear(), today.getMonth(), 1);
    }
    document.getElementById('fecha_inicio').value = toIso(d1);
    document.getElementById('fecha_fin').value = toIso(d2);
    loadMysondaData();
}

function activateTab(tabKey) {
    activeTabKey = tabKey;
    document.querySelectorAll('#detail-tabs .nav-link').forEach(btn => {
        btn.classList.toggle('active', btn.dataset.tab === tabKey);
    });
    renderActiveDetailTable();
    document.getElementById('detail-tabs').scrollIntoView({ behavior: 'smooth', block: 'nearest' });
}

async function loadMysondaData() {
    const overlay = document.getElementById('mysonda-loading');
    overlay.style.display = 'flex';

    const params = new URLSearchParams();
    const suc = document.getElementById('mysonda_sucursal_id').value;
    const f1 = document.getElementById('fecha_inicio').value;
    const f2 = document.getElementById('fecha_fin').value;
    const regEl = document.getElementById('regional_user_id');

    if (suc) params.set('sucursal_id', suc);
    if (f1) params.set('fecha_inicio', f1);
    if (f2) params.set('fecha_fin', f2);
    if (regEl && regEl.value) params.set('regional_user_id', regEl.value);

    try {
        const res = await fetch(`{{ route('mysonda.data') }}?${params.toString()}`, {
            headers: { 'Accept': 'application/json' }
        });
        if (!res.ok) throw new Error('HTTP ' + res.status);
        currentPayload = await res.json();
        renderDashboard(currentPayload);
    } catch (err) {
        const errBox = document.getElementById('mysonda-errors');
        errBox.className = 'alert alert-danger';
        errBox.textContent = 'Error cargando datos de MySonda: ' + err.message;
    } finally {
        overlay.style.display = 'none';
    }
}

function renderDashboard(data) {
    const errBox = document.getElementById('mysonda-errors');
    if (data.errores && data.errores.length > 0) {
        errBox.className = 'alert alert-warning';
        errBox.innerHTML = '<strong>Avisos:</strong> ' + data.errores.map(e => `${escHtml(e.sucursal)} (${escHtml(e.db)}): ${escHtml(e.error)}`).join(' | ');
    } else {
        errBox.className = 'd-none';
        errBox.innerHTML = '';
    }

    const r = data.resumen;
    if (!r) return;

    // Empeños
    document.getElementById('badge-emp-cnt').textContent = fmtNum(r.empenos.contratos);
    document.getElementById('emp-contratos').textContent = fmtNum(r.empenos.contratos);
    document.getElementById('emp-prendas').textContent = fmtNum(r.empenos.prendas);
    document.getElementById('emp-avaluo').textContent = fmtMoney(r.empenos.avaluo);
    document.getElementById('emp-prestamo').textContent = fmtMoney(r.empenos.prestamo);

    // Refrendos
    document.getElementById('badge-ref-cnt').textContent = fmtNum(r.refrendos.contratos);
    document.getElementById('ref-contratos').textContent = `${fmtNum(r.refrendos.contratos)} / ${fmtNum(r.refrendos.prendas)}`;
    document.getElementById('ref-prestamo').textContent = fmtMoney(r.refrendos.prestamo);
    document.getElementById('ref-pago').textContent = fmtMoney(r.refrendos.pago_cuenta);
    document.getElementById('ref-int-desc').textContent = `${fmtMoney(r.refrendos.intereses)} / ${fmtMoney(r.refrendos.descuentos)}`;
    document.getElementById('ref-iva').textContent = fmtMoney(r.refrendos.iva);
    document.getElementById('ref-total').textContent = fmtMoney(r.refrendos.total_cobrado);

    // Desempeños
    document.getElementById('badge-des-cnt').textContent = fmtNum(r.desempenos.contratos);
    document.getElementById('des-contratos').textContent = `${fmtNum(r.desempenos.contratos)} / ${fmtNum(r.desempenos.prendas)}`;
    document.getElementById('des-prestamo').textContent = fmtMoney(r.desempenos.prestamo);
    document.getElementById('des-intereses').textContent = fmtMoney(r.desempenos.intereses);
    document.getElementById('des-descuentos').textContent = fmtMoney(r.desempenos.descuentos);
    document.getElementById('des-iva').textContent = fmtMoney(r.desempenos.iva);
    document.getElementById('des-total').textContent = fmtMoney(r.desempenos.total_cobrado);

    // Venta Prendas
    document.getElementById('badge-vta-cnt').textContent = fmtNum(r.venta_prendas.prendas);
    document.getElementById('vta-prendas').textContent = `${fmtNum(r.venta_prendas.prendas)} / ${fmtNum(r.venta_prendas.peso, 2)}`;
    document.getElementById('vta-prestamo').textContent = fmtMoney(r.venta_prendas.prestamo);
    document.getElementById('vta-avaluo').textContent = fmtMoney(r.venta_prendas.avaluo);
    document.getElementById('vta-utilidad').textContent = fmtMoney(r.venta_prendas.utilidad);
    document.getElementById('vta-total').textContent = fmtMoney(r.venta_prendas.ventas);

    // Apartados Liquidados
    document.getElementById('badge-apliq-cnt').textContent = fmtNum(r.apartados_liquidados.prendas);
    document.getElementById('apliq-prendas').textContent = `${fmtNum(r.apartados_liquidados.prendas)} / ${fmtNum(r.apartados_liquidados.peso, 2)}`;
    document.getElementById('apliq-prestamo').textContent = fmtMoney(r.apartados_liquidados.prestamo);
    document.getElementById('apliq-precio').textContent = fmtMoney(r.apartados_liquidados.precio);
    document.getElementById('apliq-abonado').textContent = fmtMoney(r.apartados_liquidados.abonado);

    // Abonos / Apartados
    document.getElementById('badge-abo-cnt').textContent = fmtNum(r.abonos_apartados.prendas);
    document.getElementById('abo-prendas').textContent = `${fmtNum(r.abonos_apartados.prendas)} / ${fmtNum(r.abonos_apartados.peso, 2)}`;
    document.getElementById('abo-prestamo').textContent = fmtMoney(r.abonos_apartados.prestamo);
    document.getElementById('abo-precio').textContent = fmtMoney(r.abonos_apartados.precio);
    document.getElementById('abo-total').textContent = fmtMoney(r.abonos_apartados.total);

    // Flujo Caja y Bóveda
    document.getElementById('flu-ini-bov').textContent = fmtMoney(r.flujo.saldo_inicial_boveda);
    document.getElementById('flu-apo-bov').textContent = fmtMoney(r.flujo.aportacion_boveda);
    document.getElementById('flu-ret-bov').textContent = fmtMoney(r.flujo.retiros_boveda);
    document.getElementById('flu-dot-caja').textContent = fmtMoney(r.flujo.dotacion_caja);
    document.getElementById('flu-ret-caja').textContent = fmtMoney(r.flujo.retiros_caja);
    document.getElementById('flu-tarj').textContent = fmtMoney(r.flujo.cobros_tarjeta);
    document.getElementById('flu-dem').textContent = fmtMoney(r.flujo.demasias);
    document.getElementById('flu-entradas').textContent = fmtMoney(r.flujo.entradas);
    document.getElementById('flu-salidas').textContent = fmtMoney(r.flujo.salidas);
    document.getElementById('flu-ef-caja').textContent = fmtMoney(r.flujo.efectivo_caja);
    document.getElementById('flu-ef-bov').textContent = fmtMoney(r.flujo.efectivo_boveda);

    // Otros + Cartera + Inventario
    document.getElementById('otr-reimp').textContent = `${fmtNum(r.reimpresiones.cantidad)} (${fmtMoney(r.reimpresiones.total)})`;
    document.getElementById('otr-comtarj').textContent = `${fmtNum(r.comision_tarjetas.cantidad)} (${fmtMoney(r.comision_tarjetas.total)})`;
    document.getElementById('otr-gastos').textContent = `${fmtNum(r.gastos.cantidad)} (${fmtMoney(r.gastos.importe)})`;
    document.getElementById('fam-emp-op').textContent = `${fmtMoney(r.familias_empenos.Oro)} / ${fmtMoney(r.familias_empenos.Plata)}`;
    document.getElementById('fam-emp-va').textContent = `${fmtMoney(r.familias_empenos.Varios)} / ${fmtMoney(r.familias_empenos.Autos)}`;

    document.getElementById('car-vigente').textContent = `${fmtMoney(r.cartera.vigente)} (${fmtNum(r.cartera.contratos_vigentes)})`;
    document.getElementById('car-vencida').textContent = `${fmtMoney(r.cartera.vencida)} (${fmtNum(r.cartera.contratos_vencidos)})`;
    document.getElementById('inv-piezas').textContent = fmtNum(r.inventario_piso.piezas);
    document.getElementById('inv-costo').textContent = fmtMoney(r.inventario_piso.costo);
    document.getElementById('inv-precio').textContent = fmtMoney(r.inventario_piso.precio_venta);

    // Comparativo por sucursal
    const tbodySuc = document.getElementById('tbody-sucursales');
    const tfootSuc = document.getElementById('tfoot-sucursales');
    if (!data.por_sucursal || data.por_sucursal.length === 0) {
        tbodySuc.innerHTML = '<tr><td colspan="12" class="text-center text-muted py-3">Sin sucursales</td></tr>';
        tfootSuc.innerHTML = '';
    } else {
        const tot = {
            empMonto: 0, empCnt: 0,
            refMonto: 0, refCnt: 0,
            refPrestInt: 0,
            desMonto: 0, desCnt: 0,
            vtaMonto: 0, vtaCnt: 0,
            abonos: 0, gastos: 0,
            entradas: 0, salidas: 0,
            efCaja: 0, cartera: 0
        };

        tbodySuc.innerHTML = data.por_sucursal.map(s => {
            const sr = s.resumen;
            const carteraTotal = (sr.cartera.vigente || 0) + (sr.cartera.vencida || 0);
            const refPrestInt = calcRefrendoPrestamoIntereses(sr);

            tot.empMonto += Number(sr.empenos.prestamo || 0);
            tot.empCnt += Number(sr.empenos.contratos || 0);
            tot.refMonto += Number(sr.refrendos.prestamo || 0);
            tot.refCnt += Number(sr.refrendos.contratos || 0);
            tot.refPrestInt += refPrestInt;
            tot.desMonto += Number(sr.desempenos.total_cobrado || 0);
            tot.desCnt += Number(sr.desempenos.contratos || 0);
            tot.vtaMonto += Number(sr.venta_prendas.ventas || 0);
            tot.vtaCnt += Number(sr.venta_prendas.prendas || 0);
            tot.abonos += Number(sr.abonos_apartados.total || 0);
            tot.gastos += Number(sr.gastos.importe || 0);
            tot.entradas += Number(sr.flujo.entradas || 0);
            tot.salidas += Number(sr.flujo.salidas || 0);
            tot.efCaja += Number(sr.flujo.efectivo_caja || 0);
            tot.cartera += carteraTotal;

            return `<tr>
                <td class="fw-semibold">${escHtml(s.nombre)} <small class="text-muted">(#${s.id_valora_mas})</small></td>
                <td class="num">${fmtMoney(sr.empenos.prestamo)} <small class="text-muted">(${sr.empenos.contratos})</small></td>
                <td class="num">${fmtMoney(sr.refrendos.prestamo)} <small class="text-muted">(${sr.refrendos.contratos})</small></td>
                <td class="num fw-semibold text-info">${fmtMoney(refPrestInt)}</td>
                <td class="num">${fmtMoney(sr.desempenos.total_cobrado)} <small class="text-muted">(${sr.desempenos.contratos})</small></td>
                <td class="num">${fmtMoney(sr.venta_prendas.ventas)} <small class="text-muted">(${sr.venta_prendas.prendas})</small></td>
                <td class="num">${fmtMoney(sr.abonos_apartados.total)}</td>
                <td class="num text-danger">${fmtMoney(sr.gastos.importe)}</td>
                <td class="num text-success">${fmtMoney(sr.flujo.entradas)}</td>
                <td class="num text-danger">${fmtMoney(sr.flujo.salidas)}</td>
                <td class="num fw-bold text-primary">${fmtMoney(sr.flujo.efectivo_caja)}</td>
                <td class="num">${fmtMoney(carteraTotal)}</td>
            </tr>`;
        }).join('');

        tfootSuc.innerHTML = `<tr>
            <td>TOTAL (${data.por_sucursal.length} ${data.por_sucursal.length === 1 ? 'sucursal' : 'sucursales'})</td>
            <td class="num">${fmtMoney(tot.empMonto)} <small class="text-muted">(${tot.empCnt})</small></td>
            <td class="num">${fmtMoney(tot.refMonto)} <small class="text-muted">(${tot.refCnt})</small></td>
            <td class="num text-info">${fmtMoney(tot.refPrestInt)}</td>
            <td class="num">${fmtMoney(tot.desMonto)} <small class="text-muted">(${tot.desCnt})</small></td>
            <td class="num">${fmtMoney(tot.vtaMonto)} <small class="text-muted">(${tot.vtaCnt})</small></td>
            <td class="num">${fmtMoney(tot.abonos)}</td>
            <td class="num text-danger">${fmtMoney(tot.gastos)}</td>
            <td class="num text-success">${fmtMoney(tot.entradas)}</td>
            <td class="num text-danger">${fmtMoney(tot.salidas)}</td>
            <td class="num text-primary">${fmtMoney(tot.efCaja)}</td>
            <td class="num">${fmtMoney(tot.cartera)}</td>
        </tr>`;
    }

    // Contadores de pestañas
    const d = data.detalles || {};
    document.getElementById('cnt-unificado').textContent = (d.unificado || []).length;
    document.getElementById('cnt-empenos').textContent = (d.empenos || []).length;
    document.getElementById('cnt-refrendos').textContent = (d.refrendos || []).length;
    document.getElementById('cnt-desempenos').textContent = (d.desempenos || []).length;
    document.getElementById('cnt-ventas').textContent = (d.ventas || []).length;
    document.getElementById('cnt-apliq').textContent = (d.apartados_liquidados || []).length;
    document.getElementById('cnt-abonos').textContent = (d.abonos || []).length;
    document.getElementById('cnt-otros').textContent = (d.otros || []).length;
    document.getElementById('cnt-auxiliar').textContent = (d.auxiliar || []).length;

    // Poblar sugerencias de artículos de Venta Prendas y reiniciar filtros de columna
    ventasFilterArticulo = '';
    ventasFilterFamilia = '';
    const artList = [...new Set((d.ventas || []).map(v => (v.articulo || '').trim()).filter(Boolean))].sort();
    document.getElementById('ventas-articulos-datalist').innerHTML = artList
        .map(a => `<option value="${escHtml(a)}"></option>`)
        .join('');

    renderActiveDetailTable(true);
}

function getTabConfig(tabKey) {
    const d = (currentPayload && currentPayload.detalles) || {};
    switch (tabKey) {
        case 'tab-empenos':
            return {
                rows: d.empenos || [],
                headers: ['Fecha', 'Sucursal', 'Contrato', 'Folio', 'Cliente', 'Familia', 'Prendas', 'Artículos', 'Peso', 'Avalúo', 'Préstamo', 'Valuador'],
                rowHtml: r => `<tr>
                    <td class="text-nowrap">${escHtml(r.fecha)}</td>
                    <td>${escHtml(r.sucursal)}</td>
                    <td>${escHtml(r.contrato)}</td>
                    <td>${escHtml(r.folio)}</td>
                    <td>${escHtml(r.cliente)}</td>
                    <td><span class="badge bg-light text-dark border">${escHtml(r.familia)}</span></td>
                    <td class="num">${fmtNum(r.prendas)}</td>
                    <td>${escHtml(r.articulos)}</td>
                    <td class="num">${fmtNum(r.peso, 2)}</td>
                    <td class="num">${fmtMoney(r.avaluo)}</td>
                    <td class="num fw-bold text-primary">${fmtMoney(r.prestamo)}</td>
                    <td>${escHtml(r.valuador)}</td>
                </tr>`,
                csvRow: r => [r.fecha, r.sucursal, r.contrato, r.folio, r.cliente, r.familia, r.prendas, r.articulos, r.peso, r.avaluo, r.prestamo, r.valuador],
                totals: rows => `<tr><td colspan="6">TOTAL (${rows.length} empeños)</td><td class="num">${fmtNum(sum(rows,'prendas'))}</td><td></td><td class="num">${fmtNum(sum(rows,'peso'),2)}</td><td class="num">${fmtMoney(sum(rows,'avaluo'))}</td><td class="num text-primary">${fmtMoney(sum(rows,'prestamo'))}</td><td></td></tr>`
            };

        case 'tab-refrendos':
            return {
                rows: d.refrendos || [],
                headers: ['Fecha', 'Sucursal', 'Contrato', 'Folio', 'Cliente', 'Familia', 'Prendas', 'Préstamo', 'Pago Cuenta', 'Intereses', 'Descuento', 'IVA', 'Total Cobrado'],
                rowHtml: r => `<tr>
                    <td class="text-nowrap">${escHtml(r.fecha)}</td>
                    <td>${escHtml(r.sucursal)}</td>
                    <td>${escHtml(r.contrato)}</td>
                    <td>${escHtml(r.folio)}</td>
                    <td>${escHtml(r.cliente)}</td>
                    <td><span class="badge bg-light text-dark border">${escHtml(r.familia)}</span></td>
                    <td class="num">${fmtNum(r.prendas)}</td>
                    <td class="num">${fmtMoney(r.prestamo)}</td>
                    <td class="num">${fmtMoney(r.pago_cuenta)}</td>
                    <td class="num">${fmtMoney(r.intereses)}</td>
                    <td class="num">${fmtMoney(r.descuento)}</td>
                    <td class="num">${fmtMoney(r.iva)}</td>
                    <td class="num fw-bold text-info">${fmtMoney(r.total)}</td>
                </tr>`,
                csvRow: r => [r.fecha, r.sucursal, r.contrato, r.folio, r.cliente, r.familia, r.prendas, r.prestamo, r.pago_cuenta, r.intereses, r.descuento, r.iva, r.total],
                totals: rows => `<tr><td colspan="6">TOTAL (${rows.length} refrendos)</td><td class="num">${fmtNum(sum(rows,'prendas'))}</td><td class="num">${fmtMoney(sum(rows,'prestamo'))}</td><td class="num">${fmtMoney(sum(rows,'pago_cuenta'))}</td><td class="num">${fmtMoney(sum(rows,'intereses'))}</td><td class="num">${fmtMoney(sum(rows,'descuento'))}</td><td class="num">${fmtMoney(sum(rows,'iva'))}</td><td class="num text-info">${fmtMoney(sum(rows,'total'))}</td></tr>`
            };

        case 'tab-desempenos':
            return {
                rows: d.desempenos || [],
                headers: ['Fecha', 'Sucursal', 'Contrato', 'Folio', 'Cliente', 'Familia', 'Prendas', 'Préstamo', 'Intereses', 'Descuento', 'IVA', 'Total Cobrado'],
                rowHtml: r => `<tr>
                    <td class="text-nowrap">${escHtml(r.fecha)}</td>
                    <td>${escHtml(r.sucursal)}</td>
                    <td>${escHtml(r.contrato)}</td>
                    <td>${escHtml(r.folio)}</td>
                    <td>${escHtml(r.cliente)}</td>
                    <td><span class="badge bg-light text-dark border">${escHtml(r.familia)}</span></td>
                    <td class="num">${fmtNum(r.prendas)}</td>
                    <td class="num">${fmtMoney(r.prestamo)}</td>
                    <td class="num">${fmtMoney(r.intereses)}</td>
                    <td class="num">${fmtMoney(r.descuento)}</td>
                    <td class="num">${fmtMoney(r.iva)}</td>
                    <td class="num fw-bold text-success">${fmtMoney(r.total)}</td>
                </tr>`,
                csvRow: r => [r.fecha, r.sucursal, r.contrato, r.folio, r.cliente, r.familia, r.prendas, r.prestamo, r.intereses, r.descuento, r.iva, r.total],
                totals: rows => `<tr><td colspan="6">TOTAL (${rows.length} desempeños)</td><td class="num">${fmtNum(sum(rows,'prendas'))}</td><td class="num">${fmtMoney(sum(rows,'prestamo'))}</td><td class="num">${fmtMoney(sum(rows,'intereses'))}</td><td class="num">${fmtMoney(sum(rows,'descuento'))}</td><td class="num">${fmtMoney(sum(rows,'iva'))}</td><td class="num text-success">${fmtMoney(sum(rows,'total'))}</td></tr>`
            };

        case 'tab-ventas':
            return {
                rows: d.ventas || [],
                headers: ['Fecha', 'Sucursal', 'Folio', 'Cliente', 'Código', 'Artículo', 'Familia', 'Peso', 'Préstamo', 'Avalúo', 'Desc.', 'Venta', 'Utilidad'],
                rowHtml: r => `<tr>
                    <td class="text-nowrap">${escHtml(r.fecha)}</td>
                    <td>${escHtml(r.sucursal)}</td>
                    <td>${escHtml(r.folio)}</td>
                    <td>${escHtml(r.cliente)}</td>
                    <td><code>${escHtml(r.codigo)}</code></td>
                    <td>${escHtml(r.articulo)}</td>
                    <td><span class="badge bg-light text-dark border">${escHtml(r.familia)}</span></td>
                    <td class="num">${fmtNum(r.peso, 2)}</td>
                    <td class="num">${fmtMoney(r.prestamo)}</td>
                    <td class="num">${fmtMoney(r.avaluo)}</td>
                    <td class="num">${fmtMoney(r.descuento)}</td>
                    <td class="num fw-bold">${fmtMoney(r.venta)}</td>
                    <td class="num text-success">${fmtMoney(r.utilidad)}</td>
                </tr>`,
                csvRow: r => [r.fecha, r.sucursal, r.folio, r.cliente, r.codigo, r.articulo, r.familia, r.peso, r.prestamo, r.avaluo, r.descuento, r.venta, r.utilidad],
                totals: rows => `<tr><td colspan="7">TOTAL (${rows.length} prendas vendidas)</td><td class="num">${fmtNum(sum(rows,'peso'),2)}</td><td class="num">${fmtMoney(sum(rows,'prestamo'))}</td><td class="num">${fmtMoney(sum(rows,'avaluo'))}</td><td class="num">${fmtMoney(sum(rows,'descuento'))}</td><td class="num">${fmtMoney(sum(rows,'venta'))}</td><td class="num text-success">${fmtMoney(sum(rows,'utilidad'))}</td></tr>`
            };

        case 'tab-apliq':
            return {
                rows: d.apartados_liquidados || [],
                headers: ['Fecha Liquidación', 'Fecha Alta', 'Sucursal', 'Folio', 'Cliente', 'Prendas', 'Artículos', 'Préstamo', 'Precio', 'Abonado'],
                rowHtml: r => `<tr>
                    <td class="text-nowrap">${escHtml(r.fecha)}</td>
                    <td class="text-nowrap">${escHtml(r.fecha_alta)}</td>
                    <td>${escHtml(r.sucursal)}</td>
                    <td>${escHtml(r.folio)}</td>
                    <td>${escHtml(r.cliente)}</td>
                    <td class="num">${fmtNum(r.prendas)}</td>
                    <td>${escHtml(r.articulos)}</td>
                    <td class="num">${fmtMoney(r.prestamo)}</td>
                    <td class="num">${fmtMoney(r.precio)}</td>
                    <td class="num fw-bold">${fmtMoney(r.abonado)}</td>
                </tr>`,
                csvRow: r => [r.fecha, r.fecha_alta, r.sucursal, r.folio, r.cliente, r.prendas, r.articulos, r.prestamo, r.precio, r.abonado],
                totals: rows => `<tr><td colspan="5">TOTAL (${rows.length} apartados liquidados)</td><td class="num">${fmtNum(sum(rows,'prendas'))}</td><td></td><td class="num">${fmtMoney(sum(rows,'prestamo'))}</td><td class="num">${fmtMoney(sum(rows,'precio'))}</td><td class="num">${fmtMoney(sum(rows,'abonado'))}</td></tr>`
            };

        case 'tab-abonos':
            return {
                rows: d.abonos || [],
                headers: ['Fecha', 'Sucursal', 'Folio Abono', 'Folio Ap.', 'Cliente', 'Artículos', 'Préstamo', 'Precio', 'Abono', 'Efectivo', 'Tarjeta', 'Saldo'],
                rowHtml: r => `<tr>
                    <td class="text-nowrap">${escHtml(r.fecha)}</td>
                    <td>${escHtml(r.sucursal)}</td>
                    <td>${escHtml(r.folio_abono)}</td>
                    <td>${escHtml(r.folio_venta)}</td>
                    <td>${escHtml(r.cliente)}</td>
                    <td>${escHtml(r.articulos)}</td>
                    <td class="num">${fmtMoney(r.prestamo)}</td>
                    <td class="num">${fmtMoney(r.precio)}</td>
                    <td class="num fw-bold text-primary">${fmtMoney(r.importe)}</td>
                    <td class="num">${fmtMoney(r.efectivo)}</td>
                    <td class="num">${fmtMoney(r.tarjeta)}</td>
                    <td class="num">${fmtMoney(r.saldo)}</td>
                </tr>`,
                csvRow: r => [r.fecha, r.sucursal, r.folio_abono, r.folio_venta, r.cliente, r.articulos, r.prestamo, r.precio, r.importe, r.efectivo, r.tarjeta, r.saldo],
                totals: rows => `<tr><td colspan="6">TOTAL (${rows.length} abonos)</td><td class="num">${fmtMoney(sum(rows,'prestamo'))}</td><td class="num">${fmtMoney(sum(rows,'precio'))}</td><td class="num text-primary">${fmtMoney(sum(rows,'importe'))}</td><td class="num">${fmtMoney(sum(rows,'efectivo'))}</td><td class="num">${fmtMoney(sum(rows,'tarjeta'))}</td><td></td></tr>`
            };

        case 'tab-otros':
            return {
                rows: d.otros || [],
                headers: ['Fecha', 'Sucursal', 'Categoría', 'Folio', 'Concepto', 'Importe', 'IVA', 'Total'],
                rowHtml: r => `<tr>
                    <td class="text-nowrap">${escHtml(r.fecha)}</td>
                    <td>${escHtml(r.sucursal)}</td>
                    <td><span class="badge bg-secondary">${escHtml(r.categoria)}</span></td>
                    <td>${escHtml(r.folio)}</td>
                    <td>${escHtml(r.concepto)}</td>
                    <td class="num">${fmtMoney(r.importe)}</td>
                    <td class="num">${fmtMoney(r.iva)}</td>
                    <td class="num fw-bold">${fmtMoney(r.total)}</td>
                </tr>`,
                csvRow: r => [r.fecha, r.sucursal, r.categoria, r.folio, r.concepto, r.importe, r.iva, r.total],
                totals: rows => `<tr><td colspan="5">TOTAL (${rows.length} registros)</td><td class="num">${fmtMoney(sum(rows,'importe'))}</td><td class="num">${fmtMoney(sum(rows,'iva'))}</td><td class="num">${fmtMoney(sum(rows,'total'))}</td></tr>`
            };

        case 'tab-auxiliar':
            return {
                rows: d.auxiliar || [],
                headers: ['Fecha / Hora', 'Sucursal', 'Mov.', 'Folio', 'Ini.', 'Concepto', 'Cuenta', 'Descripción Cuenta', 'Tipo', 'Importe'],
                rowHtml: r => `<tr>
                    <td class="text-nowrap">${escHtml(r.fecha)}</td>
                    <td>${escHtml(r.sucursal)}</td>
                    <td>${escHtml(r.movimiento)}</td>
                    <td>${escHtml(r.folio)}</td>
                    <td>${escHtml(r.iniciales)}</td>
                    <td>${escHtml(r.concepto)}</td>
                    <td><code>${escHtml(r.cuenta)}</code></td>
                    <td>${escHtml(r.cuenta_desc)}</td>
                    <td><span class="badge ${r.tipo === 'CARGO' ? 'bg-success' : 'bg-danger'}">${escHtml(r.tipo)}</span></td>
                    <td class="num fw-bold">${fmtMoney(r.importe)}</td>
                </tr>`,
                csvRow: r => [r.fecha, r.sucursal, r.movimiento, r.folio, r.iniciales, r.concepto, r.cuenta, r.cuenta_desc, r.tipo, r.importe],
                totals: rows => `<tr><td colspan="9">TOTAL ASIENTOS (${rows.length})</td><td class="num">${fmtMoney(sum(rows,'importe'))}</td></tr>`
            };

        default: // tab-unificado
            return {
                rows: d.unificado || [],
                headers: ['Fecha / Hora', 'Sucursal', 'Operación', 'Folio', 'Cliente / Concepto', 'Detalle', 'Flujo', 'Préstamo', 'Intereses', 'IVA', 'Importe', 'Método'],
                rowHtml: r => `<tr>
                    <td class="text-nowrap">${escHtml(r.fecha)}</td>
                    <td>${escHtml(r.sucursal)}</td>
                    <td><span class="badge bg-${escHtml(r.badge)}">${escHtml(r.tipo)}</span></td>
                    <td class="text-nowrap">${escHtml(r.folio)}</td>
                    <td>${escHtml(r.cliente_concepto)}</td>
                    <td>${escHtml(r.detalle)}</td>
                    <td><span class="badge ${r.flujo === 'ENTRADA' ? 'bg-success-subtle text-success' : 'bg-danger-subtle text-danger'}">${escHtml(r.flujo)}</span></td>
                    <td class="num">${fmtMoney(r.prestamo)}</td>
                    <td class="num">${fmtMoney(r.intereses)}</td>
                    <td class="num">${fmtMoney(r.iva)}</td>
                    <td class="num fw-bold ${r.flujo === 'ENTRADA' ? 'text-success' : 'text-danger'}">${fmtMoney(r.importe)}</td>
                    <td>${escHtml(r.metodo)}</td>
                </tr>`,
                csvRow: r => [r.fecha, r.sucursal, r.tipo, r.folio, r.cliente_concepto, r.detalle, r.flujo, r.prestamo, r.intereses, r.iva, r.importe, r.metodo],
                totals: rows => {
                    const ent = rows.filter(x => x.flujo === 'ENTRADA').reduce((a, b) => a + Number(b.importe || 0), 0);
                    const sal = rows.filter(x => x.flujo === 'SALIDA').reduce((a, b) => a + Number(b.importe || 0), 0);
                    return `<tr><td colspan="7">TOTAL (${rows.length} movimientos) • Entradas: ${fmtMoney(ent)} | Salidas: ${fmtMoney(sal)}</td><td class="num">${fmtMoney(sum(rows,'prestamo'))}</td><td class="num">${fmtMoney(sum(rows,'intereses'))}</td><td class="num">${fmtMoney(sum(rows,'iva'))}</td><td class="num">${fmtMoney(ent - sal)}</td><td>Neto</td></tr>`;
                }
            };
    }
}

function sum(rows, field) {
    return rows.reduce((acc, r) => acc + Number(r[field] || 0), 0);
}

function getFilteredRows(cfg) {
    let rows = cfg.rows || [];

    if (activeTabKey === 'tab-ventas') {
        const artQ = (ventasFilterArticulo || '').trim().toLowerCase();
        const famQ = (ventasFilterFamilia || '').trim().toLowerCase();
        if (artQ) {
            rows = rows.filter(r => String(r.articulo || '').toLowerCase().includes(artQ));
        }
        if (famQ) {
            rows = rows.filter(r => String(r.familia || '').toLowerCase() === famQ);
        }
    }

    const q = (document.getElementById('detail-search').value || '').trim().toLowerCase();
    if (q) {
        rows = rows.filter(r => JSON.stringify(r).toLowerCase().includes(q));
    }
    return rows;
}

function renderActiveDetailTable(rebuildHeader = true) {
    const cfg = getTabConfig(activeTabKey);
    const rows = getFilteredRows(cfg);

    if (rebuildHeader) {
        let theadHtml = '<tr>' + cfg.headers.map(h => `<th>${escHtml(h)}</th>`).join('') + '</tr>';

        if (activeTabKey === 'tab-ventas') {
            const allVentas = (currentPayload && currentPayload.detalles && currentPayload.detalles.ventas) || [];
            const famCounts = {};
            allVentas.forEach(v => {
                const f = (v.familia || 'Varios').trim();
                famCounts[f] = (famCounts[f] || 0) + 1;
            });
            const familias = Object.keys(famCounts).sort();
            const famOptions = ['<option value="">Todas</option>']
                .concat(familias.map(f => `<option value="${escHtml(f)}" ${ventasFilterFamilia === f ? 'selected' : ''}>${escHtml(f)} (${famCounts[f]})</option>`))
                .join('');

            // Columnas de tab-ventas (13): Fecha(0), Sucursal(1), Folio(2), Cliente(3), Código(4), Artículo(5), Familia(6), Peso(7)...Utilidad(12)
            theadHtml += `<tr class="table-light">
                <th colspan="5" class="text-muted fw-normal small align-middle">
                    <i class="bi bi-funnel me-1"></i>Filtros de columna:
                </th>
                <th style="min-width: 170px;">
                    <input type="search" id="filter-ventas-articulo" list="ventas-articulos-datalist"
                           class="form-control form-control-sm fw-normal"
                           placeholder="Filtrar artículo..."
                           value="${escHtml(ventasFilterArticulo)}">
                </th>
                <th style="min-width: 130px;">
                    <select id="filter-ventas-familia" class="form-select form-select-sm fw-normal">
                        ${famOptions}
                    </select>
                </th>
                <th colspan="5"></th>
                <th class="text-end align-middle">
                    <button type="button" id="btn-clear-ventas-filters" class="btn btn-outline-secondary btn-sm py-0 px-2" title="Limpiar filtros de artículo y familia">
                        Limpiar
                    </button>
                </th>
            </tr>`;
        }

        document.getElementById('detail-thead').innerHTML = theadHtml;

        if (activeTabKey === 'tab-ventas') {
            const artInput = document.getElementById('filter-ventas-articulo');
            const famSelect = document.getElementById('filter-ventas-familia');
            const clearBtn = document.getElementById('btn-clear-ventas-filters');

            if (artInput) {
                artInput.addEventListener('input', (e) => {
                    ventasFilterArticulo = e.target.value;
                    renderActiveDetailTable(false);
                });
            }
            if (famSelect) {
                famSelect.addEventListener('change', (e) => {
                    ventasFilterFamilia = e.target.value;
                    renderActiveDetailTable(false);
                });
            }
            if (clearBtn) {
                clearBtn.addEventListener('click', () => {
                    ventasFilterArticulo = '';
                    ventasFilterFamilia = '';
                    if (artInput) artInput.value = '';
                    if (famSelect) famSelect.value = '';
                    renderActiveDetailTable(false);
                });
            }
        }
    }

    const tbody = document.getElementById('detail-tbody');
    const tfoot = document.getElementById('detail-tfoot');

    if (rows.length === 0) {
        tbody.innerHTML = `<tr><td colspan="${cfg.headers.length}" class="text-center text-muted py-4">Sin movimientos en este rango / filtro.</td></tr>`;
        tfoot.innerHTML = '';
        return;
    }

    tbody.innerHTML = rows.map(cfg.rowHtml).join('');
    tfoot.innerHTML = cfg.totals(rows);
}

const EXCEL_THEME = {
    purpleDark: 'FF370E4D',
    purpleMid: 'FF4E1A6B',
    cream: 'FFF2EEDB',
    zebra: 'FFFAF7EE',
    white: 'FFFFFFFF',
    greenSoft: 'FFD4EDDA',
    cyanSoft: 'FFCFF4FC',
    blueSoft: 'FFEDF4FF',
    borderSoft: 'FFD8D2BF',
    borderTable: 'FFE2DDD0',
    textDark: 'FF212529',
    textLabel: 'FF2C1A35',
    textBlue: 'FF0070C0',
    textGreen: 'FF0F5132',
    textRed: 'FFC0392B',
    fmtMoney: '$#,##0.00',
    fmtInt: '#,##0',
    fmtDec: '#,##0.00',
};

const EXCEL_THIN_BORDER = {
    top: { style: 'thin', color: { argb: EXCEL_THEME.borderSoft } },
    left: { style: 'thin', color: { argb: EXCEL_THEME.borderSoft } },
    bottom: { style: 'thin', color: { argb: EXCEL_THEME.borderSoft } },
    right: { style: 'thin', color: { argb: EXCEL_THEME.borderSoft } },
};

function styleExcelCell(cell, opts = {}) {
    if (opts.fill) {
        cell.fill = { type: 'pattern', pattern: 'solid', fgColor: { argb: opts.fill } };
    }
    cell.font = {
        name: 'Calibri',
        size: opts.size || 10,
        bold: !!opts.bold,
        color: { argb: opts.color || EXCEL_THEME.textDark },
    };
    if (opts.align || opts.wrapText) {
        cell.alignment = {
            horizontal: opts.align || 'left',
            vertical: 'middle',
            wrapText: !!opts.wrapText,
        };
    } else {
        cell.alignment = { vertical: 'middle' };
    }
    if (opts.border) {
        cell.border = opts.border;
    }
    if (opts.numFmt) {
        cell.numFmt = opts.numFmt;
    }
}

function getDetailColFormat(header) {
    const h = String(header || '').trim().toLowerCase();
    if (h === 'prendas') return EXCEL_THEME.fmtInt;
    if (h === 'peso' || h.includes('peso')) return EXCEL_THEME.fmtDec;
    if (
        h.includes('avalúo') || h.includes('préstamo') || h.includes('pago cuenta') ||
        h.includes('intereses') || h.includes('descuento') || h === 'desc.' ||
        h === 'iva' || h.includes('total') || h === 'venta' || h === 'utilidad' ||
        h === 'precio' || h === 'abonado' || h === 'abono' || h === 'efectivo' ||
        h === 'tarjeta' || h === 'saldo' || h === 'importe'
    ) {
        return EXCEL_THEME.fmtMoney;
    }
    return null;
}

function buildAutoFitSheet(wb, sheetName, headers, dataRows, totalRow = null) {
    const ws = wb.addWorksheet(sheetName, {
        views: [{ state: 'frozen', ySplit: 1, showGridLines: true }],
    });

    const aoa = [headers, ...dataRows];
    if (totalRow) {
        aoa.push(totalRow);
    }

    const colFormats = headers.map(getDetailColFormat);

    // Fila 1: Encabezados con color morado MySonda
    const headerRow = ws.addRow(headers);
    headerRow.height = 26;
    headerRow.eachCell((cell) => {
        styleExcelCell(cell, {
            fill: EXCEL_THEME.purpleDark,
            color: EXCEL_THEME.white,
            bold: true,
            size: 10,
            align: 'center',
            wrapText: true,
            border: {
                top: { style: 'thin', color: { argb: EXCEL_THEME.purpleDark } },
                bottom: { style: 'medium', color: { argb: EXCEL_THEME.purpleDark } },
                left: { style: 'thin', color: { argb: EXCEL_THEME.purpleMid } },
                right: { style: 'thin', color: { argb: EXCEL_THEME.purpleMid } },
            },
        });
    });

    // Filas de datos (mismas filas y valores exactos, con zebra y formato)
    dataRows.forEach((rowVals, idx) => {
        const normalized = rowVals.map((val, cIdx) => {
            if (colFormats[cIdx] && val !== '' && val !== null && val !== undefined && !isNaN(Number(val))) {
                return Number(val);
            }
            return val;
        });
        const row = ws.addRow(normalized);
        row.height = 20;
        const rowFill = idx % 2 === 1 ? EXCEL_THEME.zebra : EXCEL_THEME.white;
        for (let c = 1; c <= headers.length; c++) {
            const cell = row.getCell(c);
            const fmt = colFormats[c - 1];
            const val = cell.value;
            let textColor = EXCEL_THEME.textDark;
            let isBold = false;
            const hLower = String(headers[c - 1] || '').trim().toLowerCase();
            if (hLower === 'flujo') {
                if (val === 'ENTRADA') { textColor = EXCEL_THEME.textGreen; isBold = true; }
                else if (val === 'SALIDA') { textColor = EXCEL_THEME.textRed; isBold = true; }
            } else if (hLower === 'tipo' && (val === 'CARGO' || val === 'ABONO')) {
                textColor = val === 'CARGO' ? EXCEL_THEME.textGreen : EXCEL_THEME.textRed;
                isBold = true;
            } else if (hLower === 'utilidad' && typeof val === 'number') {
                textColor = val >= 0 ? EXCEL_THEME.textGreen : EXCEL_THEME.textRed;
                isBold = true;
            }
            styleExcelCell(cell, {
                fill: rowFill,
                color: textColor,
                bold: isBold,
                align: fmt ? 'right' : 'left',
                numFmt: typeof val === 'number' ? fmt : null,
                border: {
                    top: { style: 'thin', color: { argb: EXCEL_THEME.borderTable } },
                    bottom: { style: 'thin', color: { argb: EXCEL_THEME.borderTable } },
                    left: { style: 'thin', color: { argb: EXCEL_THEME.borderTable } },
                    right: { style: 'thin', color: { argb: EXCEL_THEME.borderTable } },
                },
            });
        }
    });

    // Fila de totales (misma fila exacta con diseño crema y borde superior morado)
    if (totalRow) {
        const normalizedTot = totalRow.map((val, cIdx) => {
            if (colFormats[cIdx] && val !== '' && val !== null && val !== undefined && !isNaN(Number(val))) {
                return Number(val);
            }
            return val;
        });
        const tRow = ws.addRow(normalizedTot);
        tRow.height = 23;
        for (let c = 1; c <= headers.length; c++) {
            const cell = tRow.getCell(c);
            const fmt = colFormats[c - 1];
            styleExcelCell(cell, {
                fill: EXCEL_THEME.cream,
                color: EXCEL_THEME.purpleDark,
                bold: true,
                size: 10,
                align: fmt ? 'right' : 'left',
                numFmt: typeof cell.value === 'number' ? fmt : null,
                border: {
                    top: { style: 'medium', color: { argb: EXCEL_THEME.purpleDark } },
                    bottom: { style: 'medium', color: { argb: EXCEL_THEME.purpleDark } },
                    left: { style: 'thin', color: { argb: EXCEL_THEME.borderSoft } },
                    right: { style: 'thin', color: { argb: EXCEL_THEME.borderSoft } },
                },
            });
        }
    }

    // Autofiltro en encabezados
    if (headers.length > 0) {
        ws.autoFilter = {
            from: { row: 1, column: 1 },
            to: { row: Math.max(1, dataRows.length + 1), column: headers.length },
        };
    }

    // Autoajuste de anchos de columna
    headers.forEach((h, colIdx) => {
        let maxLen = String(h || '').length;
        for (let i = 0; i < Math.min(aoa.length, 500); i++) {
            const val = aoa[i][colIdx];
            const len = val === null || val === undefined ? 0 : String(val).length;
            if (len > maxLen) maxLen = len;
        }
        ws.getColumn(colIdx + 1).width = Math.min(Math.max(maxLen + 4, 12), 45);
    });

    return ws;
}

function buildResumenDashboardSheet(wb, data) {
    const r = data.resumen;
    const sucSelect = document.getElementById('mysonda_sucursal_id');
    const sucLabel = sucSelect && sucSelect.selectedOptions.length > 0
        ? sucSelect.selectedOptions[0].textContent.trim()
        : 'Todas las Sucursales MySonda';

    const aoa = [];
    // Encabezado general (Fila 1)
    aoa.push(['MYSONDA — RESUMEN DE OPERACIONES', '', '', 'Sucursal:', sucLabel, '', 'Periodo:', `${data.rango.fecha_inicio} a ${data.rango.fecha_fin}`]);
    aoa.push([]);

    // BLOQUE 1 (Filas 3-11): EMPEÑOS | REFRENDOS | DESEMPEÑOS
    aoa.push(['EMPEÑOS', '', '', 'REFRENDOS', '', '', 'DESEMPEÑOS', '']);
    aoa.push(['Contratos:', Number(r.empenos.contratos || 0), '', 'Contratos:', Number(r.refrendos.contratos || 0), '', 'Contratos:', Number(r.desempenos.contratos || 0)]);
    aoa.push(['Prendas:', Number(r.empenos.prendas || 0), '', 'Prendas:', Number(r.refrendos.prendas || 0), '', 'Prendas:', Number(r.desempenos.prendas || 0)]);
    aoa.push(['Avalúo:', Number(r.empenos.avaluo || 0), '', 'Préstamo:', Number(r.refrendos.prestamo || 0), '', 'Préstamo:', Number(r.desempenos.prestamo || 0)]);
    aoa.push(['Préstamo:', Number(r.empenos.prestamo || 0), '', 'Pago a Cuenta:', Number(r.refrendos.pago_cuenta || 0), '', 'Intereses (Int+Alm+Otros):', Number(r.desempenos.intereses || 0)]);
    aoa.push(['', '', '', 'Intereses:', Number(r.refrendos.intereses || 0), '', 'Descuentos:', Number(r.desempenos.descuentos || 0)]);
    aoa.push(['', '', '', 'Descuentos:', Number(r.refrendos.descuentos || 0), '', 'IVA:', Number(r.desempenos.iva || 0)]);
    aoa.push(['', '', '', 'IVA:', Number(r.refrendos.iva || 0), '', 'TOTAL COBRADO:', Number(r.desempenos.total_cobrado || 0)]);
    aoa.push(['', '', '', 'TOTAL COBRADO:', Number(r.refrendos.total_cobrado || 0), '', '', '']);
    aoa.push([]);

    // BLOQUE 2 (Filas 13-19): VENTA PRENDAS | APARTADOS LIQUIDADOS | ABONOS / APARTADOS
    aoa.push(['VENTA PRENDAS', '', '', 'APARTADOS LIQUIDADOS', '', '', 'ABONOS / APARTADOS', '']);
    aoa.push(['Prendas:', Number(r.venta_prendas.prendas || 0), '', 'Prendas:', Number(r.apartados_liquidados.prendas || 0), '', 'Prendas:', Number(r.abonos_apartados.prendas || 0)]);
    aoa.push(['Peso (g):', Number(r.venta_prendas.peso || 0), '', 'Peso (g):', Number(r.apartados_liquidados.peso || 0), '', 'Peso (g):', Number(r.abonos_apartados.peso || 0)]);
    aoa.push(['Préstamo (Costo):', Number(r.venta_prendas.prestamo || 0), '', 'Préstamo:', Number(r.apartados_liquidados.prestamo || 0), '', 'Préstamo:', Number(r.abonos_apartados.prestamo || 0)]);
    aoa.push(['Avalúo / Precio Vitrina:', Number(r.venta_prendas.avaluo || 0), '', 'Precio:', Number(r.apartados_liquidados.precio || 0), '', 'Precio:', Number(r.abonos_apartados.precio || 0)]);
    aoa.push(['Ventas:', Number(r.venta_prendas.ventas || 0), '', 'ABONADO:', Number(r.apartados_liquidados.abonado || 0), '', 'TOTAL ABONOS:', Number(r.abonos_apartados.total || 0)]);
    aoa.push(['UTILIDAD DE VENTA:', Number(r.venta_prendas.utilidad || 0), '', '', '', '', '', '']);
    aoa.push([]);

    // BLOQUE 3 (Filas 21-27): ENTRADAS VS SALIDAS (CAJA Y BÓVEDA) | OTROS + CARTERA E INVENTARIO
    aoa.push(['ENTRADAS VS SALIDAS (CAJA Y BÓVEDA)', '', '', '', '', 'OTROS CONCEPTOS + CARTERA E INVENTARIO ACTUAL', '', '', '']);
    aoa.push(['Saldo Inicial Bóveda:', Number(r.flujo.saldo_inicial_boveda || 0), 'Demasías:', Number(r.flujo.demasias || 0), '', 'Reimpresiones:', Number(r.reimpresiones.total || 0), 'Cartera Vigente:', Number(r.cartera.vigente || 0)]);
    aoa.push(['Aportación Bóveda:', Number(r.flujo.aportacion_boveda || 0), 'Entradas (Caja):', Number(r.flujo.entradas || 0), '', 'Comisión Tarjetas:', Number(r.comision_tarjetas.total || 0), 'Cartera Vencida:', Number(r.cartera.vencida || 0)]);
    aoa.push(['Retiros Bóveda:', Number(r.flujo.retiros_boveda || 0), 'Salidas (Caja):', Number(r.flujo.salidas || 0), '', 'Gastos del periodo:', Number(r.gastos.importe || 0), 'Inv. Piso (Piezas):', Number(r.inventario_piso.piezas || 0)]);
    aoa.push(['Dotación a Caja:', Number(r.flujo.dotacion_caja || 0), 'EFECTIVO CAJA:', Number(r.flujo.efectivo_caja || 0), '', 'Empeños Oro:', Number(r.familias_empenos.Oro || 0), 'Inv. Piso (Préstamo):', Number(r.inventario_piso.costo || 0)]);
    aoa.push(['Retiros de Caja:', Number(r.flujo.retiros_caja || 0), 'Efectivo Bóveda:', Number(r.flujo.efectivo_boveda || 0), '', 'Empeños Plata:', Number(r.familias_empenos.Plata || 0), 'Inv. Piso (Precio Venta):', Number(r.inventario_piso.precio_venta || 0)]);
    aoa.push(['Cobros Tarjeta:', Number(r.flujo.cobros_tarjeta || 0), '', '', '', 'Empeños Varios / Autos:', `${fmtMoney(r.familias_empenos.Varios)} / ${fmtMoney(r.familias_empenos.Autos)}`, 'Contratos Vig. / Venc.:', `${r.cartera.contratos_vigentes} / ${r.cartera.contratos_vencidos}`]);
    aoa.push([]);

    // BLOQUE 4 (Filas 29+): COMPARATIVO POR SUCURSAL MYSONDA (en la misma primera hoja)
    const compTitleRowIdx = aoa.length + 1; // 29
    aoa.push(['COMPARATIVO POR SUCURSAL MYSONDA']);
    const compHeaderRowIdx = aoa.length + 1; // 30
    aoa.push([
        'SUCURSAL', 'EMPEÑOS ($)', 'EMPEÑOS (#)', 'REFRENDOS ($)', 'REFRENDOS (#)',
        'REFRENDO (PRÉSTAMO + INTERESES)', 'DESEMPEÑOS ($)', 'DESEMPEÑOS (#)', 'VENTAS ($)', 'VENTAS (#)',
        'ABONOS AP. ($)', 'GASTOS ($)', 'ENTRADAS CAJA', 'SALIDAS CAJA', 'EFECTIVO CAJA', 'CARTERA ACTIVA'
    ]);

    const tot = Array(15).fill(0);
    const compDataStartIdx = aoa.length + 1; // 31
    (data.por_sucursal || []).forEach(s => {
        const sr = s.resumen;
        const cartera = Number(sr.cartera.vigente || 0) + Number(sr.cartera.vencida || 0);
        const refPrestInt = Math.round(calcRefrendoPrestamoIntereses(sr) * 100) / 100;
        const vals = [
            Number(sr.empenos.prestamo || 0), Number(sr.empenos.contratos || 0),
            Number(sr.refrendos.prestamo || 0), Number(sr.refrendos.contratos || 0),
            refPrestInt,
            Number(sr.desempenos.total_cobrado || 0), Number(sr.desempenos.contratos || 0),
            Number(sr.venta_prendas.ventas || 0), Number(sr.venta_prendas.prendas || 0),
            Number(sr.abonos_apartados.total || 0), Number(sr.gastos.importe || 0),
            Number(sr.flujo.entradas || 0), Number(sr.flujo.salidas || 0),
            Number(sr.flujo.efectivo_caja || 0), cartera
        ];
        vals.forEach((v, i) => tot[i] += Number(v || 0));
        aoa.push([`${s.nombre} (#${s.id_valora_mas})`, ...vals]);
    });

    let compTotalRowIdx = null;
    if ((data.por_sucursal || []).length > 0) {
        const cntSuc = data.por_sucursal.length;
        compTotalRowIdx = aoa.length + 1;
        aoa.push([`TOTAL (${cntSuc} ${cntSuc === 1 ? 'sucursal' : 'sucursales'})`, ...tot.map(v => Math.round(v * 100) / 100)]);
    }

    const ws = wb.addWorksheet('Resumen Operaciones', {
        views: [{ showGridLines: true }],
    });
    aoa.forEach(rowVals => ws.addRow(rowVals));

    // Helpers de diseño estilo MySonda (encabezado morado #370E4D, etiquetas crema #F2EEDB, destacados)
    const styleSectionHeader = (rowNum, startCol, endCol) => {
        ws.mergeCells(rowNum, startCol, rowNum, endCol);
        ws.getRow(rowNum).height = 24;
        for (let c = startCol; c <= endCol; c++) {
            styleExcelCell(ws.getCell(rowNum, c), {
                fill: EXCEL_THEME.purpleDark,
                color: EXCEL_THEME.white,
                bold: true,
                size: 11,
                align: 'left',
                border: {
                    top: { style: 'thin', color: { argb: EXCEL_THEME.purpleDark } },
                    bottom: { style: 'medium', color: { argb: EXCEL_THEME.purpleDark } },
                    left: { style: 'thin', color: { argb: EXCEL_THEME.purpleDark } },
                    right: { style: 'thin', color: { argb: EXCEL_THEME.purpleDark } },
                },
            });
        }
    };

    const styleKvPair = (rowNum, labelCol, valCol, opts = {}) => {
        const lblCell = ws.getCell(rowNum, labelCol);
        const valCell = ws.getCell(rowNum, valCol);
        ws.getRow(rowNum).height = Math.max(ws.getRow(rowNum).height || 0, 20);
        styleExcelCell(lblCell, {
            fill: opts.labelFill || EXCEL_THEME.cream,
            color: opts.labelColor || EXCEL_THEME.textLabel,
            bold: true,
            size: 10,
            align: 'left',
            border: EXCEL_THIN_BORDER,
        });
        styleExcelCell(valCell, {
            fill: opts.valFill || EXCEL_THEME.white,
            color: opts.valColor || EXCEL_THEME.textDark,
            bold: !!opts.valBold,
            size: 10,
            align: 'right',
            numFmt: typeof valCell.value === 'number' ? (opts.numFmt || EXCEL_THEME.fmtMoney) : null,
            border: EXCEL_THIN_BORDER,
        });
    };

    // Fila 1: Banner principal
    ws.getRow(1).height = 28;
    ws.mergeCells(1, 1, 1, 3);
    for (let c = 1; c <= 8; c++) {
        const isMetaLabel = (c === 4 || c === 7);
        const isMetaVal = (c === 5 || c === 8);
        styleExcelCell(ws.getCell(1, c), {
            fill: c <= 3 ? EXCEL_THEME.purpleDark : (isMetaLabel ? EXCEL_THEME.cream : (isMetaVal ? EXCEL_THEME.white : EXCEL_THEME.white)),
            color: c <= 3 ? EXCEL_THEME.white : (isMetaLabel ? EXCEL_THEME.purpleDark : EXCEL_THEME.textDark),
            bold: c <= 3 || isMetaLabel || isMetaVal,
            size: c <= 3 ? 12 : 10,
            align: isMetaLabel ? 'right' : 'left',
            border: c === 6 ? null : EXCEL_THIN_BORDER,
        });
    }

    // BLOQUE 1: EMPEÑOS (A-B) | REFRENDOS (D-E) | DESEMPEÑOS (G-H)
    styleSectionHeader(3, 1, 2);
    styleSectionHeader(3, 4, 5);
    styleSectionHeader(3, 7, 8);

    // Empeños filas 4-7
    styleKvPair(4, 1, 2, { numFmt: EXCEL_THEME.fmtInt });
    styleKvPair(5, 1, 2, { numFmt: EXCEL_THEME.fmtInt });
    styleKvPair(6, 1, 2, { numFmt: EXCEL_THEME.fmtMoney });
    styleKvPair(7, 1, 2, { numFmt: EXCEL_THEME.fmtMoney, valColor: EXCEL_THEME.textBlue, valBold: true });

    // Refrendos filas 4-11
    styleKvPair(4, 4, 5, { numFmt: EXCEL_THEME.fmtInt });
    styleKvPair(5, 4, 5, { numFmt: EXCEL_THEME.fmtInt });
    styleKvPair(6, 4, 5, { numFmt: EXCEL_THEME.fmtMoney });
    styleKvPair(7, 4, 5, { numFmt: EXCEL_THEME.fmtMoney });
    styleKvPair(8, 4, 5, { numFmt: EXCEL_THEME.fmtMoney });
    styleKvPair(9, 4, 5, { numFmt: EXCEL_THEME.fmtMoney });
    styleKvPair(10, 4, 5, { numFmt: EXCEL_THEME.fmtMoney });
    styleKvPair(11, 4, 5, { numFmt: EXCEL_THEME.fmtMoney, valColor: EXCEL_THEME.textBlue, valBold: true, valFill: EXCEL_THEME.blueSoft });

    // Desempeños filas 4-10
    styleKvPair(4, 7, 8, { numFmt: EXCEL_THEME.fmtInt });
    styleKvPair(5, 7, 8, { numFmt: EXCEL_THEME.fmtInt });
    styleKvPair(6, 7, 8, { numFmt: EXCEL_THEME.fmtMoney });
    styleKvPair(7, 7, 8, { numFmt: EXCEL_THEME.fmtMoney });
    styleKvPair(8, 7, 8, { numFmt: EXCEL_THEME.fmtMoney });
    styleKvPair(9, 7, 8, { numFmt: EXCEL_THEME.fmtMoney });
    styleKvPair(10, 7, 8, { numFmt: EXCEL_THEME.fmtMoney, valColor: EXCEL_THEME.textBlue, valBold: true, valFill: EXCEL_THEME.greenSoft, labelFill: EXCEL_THEME.greenSoft, labelColor: EXCEL_THEME.textGreen });

    // BLOQUE 2: VENTA PRENDAS (A-B) | APARTADOS LIQUIDADOS (D-E) | ABONOS / APARTADOS (G-H)
    styleSectionHeader(13, 1, 2);
    styleSectionHeader(13, 4, 5);
    styleSectionHeader(13, 7, 8);

    // Venta Prendas filas 14-19
    styleKvPair(14, 1, 2, { numFmt: EXCEL_THEME.fmtInt });
    styleKvPair(15, 1, 2, { numFmt: EXCEL_THEME.fmtDec });
    styleKvPair(16, 1, 2, { numFmt: EXCEL_THEME.fmtMoney });
    styleKvPair(17, 1, 2, { numFmt: EXCEL_THEME.fmtMoney, valColor: EXCEL_THEME.textBlue, valBold: true });
    styleKvPair(18, 1, 2, { numFmt: EXCEL_THEME.fmtMoney, labelFill: EXCEL_THEME.greenSoft, labelColor: EXCEL_THEME.textGreen, valFill: EXCEL_THEME.greenSoft, valColor: EXCEL_THEME.textGreen, valBold: true });
    styleKvPair(19, 1, 2, { numFmt: EXCEL_THEME.fmtMoney, labelFill: EXCEL_THEME.cyanSoft, labelColor: EXCEL_THEME.textBlue, valFill: EXCEL_THEME.cyanSoft, valColor: EXCEL_THEME.textBlue, valBold: true });

    // Apartados Liquidados filas 14-18
    styleKvPair(14, 4, 5, { numFmt: EXCEL_THEME.fmtInt });
    styleKvPair(15, 4, 5, { numFmt: EXCEL_THEME.fmtDec });
    styleKvPair(16, 4, 5, { numFmt: EXCEL_THEME.fmtMoney });
    styleKvPair(17, 4, 5, { numFmt: EXCEL_THEME.fmtMoney, valColor: EXCEL_THEME.textBlue, valBold: true });
    styleKvPair(18, 4, 5, { numFmt: EXCEL_THEME.fmtMoney, labelFill: EXCEL_THEME.greenSoft, labelColor: EXCEL_THEME.textGreen, valFill: EXCEL_THEME.greenSoft, valColor: EXCEL_THEME.textGreen, valBold: true });

    // Abonos / Apartados filas 14-18
    styleKvPair(14, 7, 8, { numFmt: EXCEL_THEME.fmtInt });
    styleKvPair(15, 7, 8, { numFmt: EXCEL_THEME.fmtDec });
    styleKvPair(16, 7, 8, { numFmt: EXCEL_THEME.fmtMoney });
    styleKvPair(17, 7, 8, { numFmt: EXCEL_THEME.fmtMoney });
    styleKvPair(18, 7, 8, { numFmt: EXCEL_THEME.fmtMoney, valColor: EXCEL_THEME.textBlue, valBold: true, valFill: EXCEL_THEME.blueSoft });

    // BLOQUE 3: ENTRADAS VS SALIDAS (A-D) | OTROS CONCEPTOS + CARTERA E INVENTARIO (F-I)
    styleSectionHeader(21, 1, 4);
    styleSectionHeader(21, 6, 9);

    // Entradas vs Salidas (A-B y C-D, filas 22-27)
    for (let rowNum = 22; rowNum <= 27; rowNum++) {
        styleKvPair(rowNum, 1, 2, { numFmt: EXCEL_THEME.fmtMoney });
    }
    styleKvPair(22, 3, 4, { numFmt: EXCEL_THEME.fmtMoney });
    styleKvPair(23, 3, 4, { numFmt: EXCEL_THEME.fmtMoney, valColor: EXCEL_THEME.textBlue, valBold: true });
    styleKvPair(24, 3, 4, { numFmt: EXCEL_THEME.fmtMoney, valColor: EXCEL_THEME.textRed, valBold: true });
    styleKvPair(25, 3, 4, { numFmt: EXCEL_THEME.fmtMoney, valColor: EXCEL_THEME.textBlue, valBold: true, valFill: EXCEL_THEME.blueSoft });
    styleKvPair(26, 3, 4, { numFmt: EXCEL_THEME.fmtMoney, valColor: EXCEL_THEME.textBlue, valBold: true });

    // Otros Conceptos + Cartera e Inventario (F-G y H-I, filas 22-27)
    for (let rowNum = 22; rowNum <= 27; rowNum++) {
        styleKvPair(rowNum, 6, 7, { numFmt: EXCEL_THEME.fmtMoney });
        styleKvPair(rowNum, 8, 9, {
            numFmt: rowNum === 24 ? EXCEL_THEME.fmtInt : EXCEL_THEME.fmtMoney,
            valColor: rowNum === 23 ? EXCEL_THEME.textRed : (rowNum === 22 ? EXCEL_THEME.textGreen : EXCEL_THEME.textDark),
            valBold: rowNum === 22 || rowNum === 23,
        });
    }

    // BLOQUE 4: COMPARATIVO POR SUCURSAL MYSONDA (mismas 16 columnas A-P)
    styleSectionHeader(compTitleRowIdx, 1, 16);

    const compHeaderRow = ws.getRow(compHeaderRowIdx);
    compHeaderRow.height = 30;
    for (let c = 1; c <= 16; c++) {
        styleExcelCell(compHeaderRow.getCell(c), {
            fill: EXCEL_THEME.purpleMid,
            color: EXCEL_THEME.white,
            bold: true,
            size: 9.5,
            align: 'center',
            wrapText: true,
            border: {
                top: { style: 'thin', color: { argb: EXCEL_THEME.purpleDark } },
                bottom: { style: 'medium', color: { argb: EXCEL_THEME.purpleDark } },
                left: { style: 'thin', color: { argb: EXCEL_THEME.purpleDark } },
                right: { style: 'thin', color: { argb: EXCEL_THEME.purpleDark } },
            },
        });
    }

    const intCompCols = new Set([3, 5, 8, 10]); // EMPEÑOS (#), REFRENDOS (#), DESEMPEÑOS (#), VENTAS (#)
    const sucCount = (data.por_sucursal || []).length;
    for (let i = 0; i < sucCount; i++) {
        const rowNum = compDataStartIdx + i;
        const row = ws.getRow(rowNum);
        row.height = 21;
        const bg = i % 2 === 1 ? EXCEL_THEME.zebra : EXCEL_THEME.white;
        for (let c = 1; c <= 16; c++) {
            let color = EXCEL_THEME.textDark;
            let bold = (c === 1 || c === 15);
            if (c === 12 || c === 14) color = EXCEL_THEME.textRed;
            else if (c === 13) color = EXCEL_THEME.textGreen;
            else if (c === 15 || c === 6) color = EXCEL_THEME.textBlue;
            styleExcelCell(row.getCell(c), {
                fill: bg,
                color,
                bold,
                align: c === 1 ? 'left' : 'right',
                numFmt: c === 1 ? null : (intCompCols.has(c) ? EXCEL_THEME.fmtInt : EXCEL_THEME.fmtMoney),
                border: EXCEL_THIN_BORDER,
            });
        }
    }

    if (compTotalRowIdx) {
        const tRow = ws.getRow(compTotalRowIdx);
        tRow.height = 24;
        for (let c = 1; c <= 16; c++) {
            styleExcelCell(tRow.getCell(c), {
                fill: EXCEL_THEME.cream,
                color: EXCEL_THEME.purpleDark,
                bold: true,
                size: 10,
                align: c === 1 ? 'left' : 'right',
                numFmt: c === 1 ? null : (intCompCols.has(c) ? EXCEL_THEME.fmtInt : EXCEL_THEME.fmtMoney),
                border: {
                    top: { style: 'medium', color: { argb: EXCEL_THEME.purpleDark } },
                    bottom: { style: 'medium', color: { argb: EXCEL_THEME.purpleDark } },
                    left: { style: 'thin', color: { argb: EXCEL_THEME.borderSoft } },
                    right: { style: 'thin', color: { argb: EXCEL_THEME.borderSoft } },
                },
            });
        }
    }

    // Mismos anchos de columna originales (ligeramente ajustados para evitar ### con formato $)
    const widths = [25, 18, 20, 26, 20, 30, 26, 26, 20, 16, 16, 15, 18, 18, 18, 20];
    widths.forEach((w, idx) => {
        ws.getColumn(idx + 1).width = w;
    });

    return ws;
}

function buildDetailTotalRow(tabKey, rows) {
    if (!rows || rows.length === 0) return null;
    const round2 = (n) => Math.round(n * 100) / 100;
    switch (tabKey) {
        case 'tab-empenos':
            return [`TOTAL (${rows.length})`, '', '', '', '', '', sum(rows, 'prendas'), '', round2(sum(rows, 'peso')), round2(sum(rows, 'avaluo')), round2(sum(rows, 'prestamo')), ''];
        case 'tab-refrendos':
            return [`TOTAL (${rows.length})`, '', '', '', '', '', sum(rows, 'prendas'), round2(sum(rows, 'prestamo')), round2(sum(rows, 'pago_cuenta')), round2(sum(rows, 'intereses')), round2(sum(rows, 'descuento')), round2(sum(rows, 'iva')), round2(sum(rows, 'total'))];
        case 'tab-desempenos':
            return [`TOTAL (${rows.length})`, '', '', '', '', '', sum(rows, 'prendas'), round2(sum(rows, 'prestamo')), round2(sum(rows, 'intereses')), round2(sum(rows, 'descuento')), round2(sum(rows, 'iva')), round2(sum(rows, 'total'))];
        case 'tab-ventas':
            return [`TOTAL (${rows.length})`, '', '', '', '', '', '', round2(sum(rows, 'peso')), round2(sum(rows, 'prestamo')), round2(sum(rows, 'avaluo')), round2(sum(rows, 'descuento')), round2(sum(rows, 'venta')), round2(sum(rows, 'utilidad'))];
        case 'tab-apliq':
            return [`TOTAL (${rows.length})`, '', '', '', '', sum(rows, 'prendas'), '', round2(sum(rows, 'prestamo')), round2(sum(rows, 'precio')), round2(sum(rows, 'abonado'))];
        case 'tab-abonos':
            return [`TOTAL (${rows.length})`, '', '', '', '', '', round2(sum(rows, 'prestamo')), round2(sum(rows, 'precio')), round2(sum(rows, 'importe')), round2(sum(rows, 'efectivo')), round2(sum(rows, 'tarjeta')), ''];
        case 'tab-otros':
            return [`TOTAL (${rows.length})`, '', '', '', '', round2(sum(rows, 'importe')), round2(sum(rows, 'iva')), round2(sum(rows, 'total'))];
        case 'tab-auxiliar':
            return [`TOTAL (${rows.length})`, '', '', '', '', '', '', '', '', round2(sum(rows, 'importe'))];
        default: // tab-unificado
            return [`TOTAL (${rows.length})`, '', '', '', '', '', '', round2(sum(rows, 'prestamo')), round2(sum(rows, 'intereses')), round2(sum(rows, 'iva')), round2(sum(rows, 'importe')), ''];
    }
}

function getRowsForExcelTab(tabKey, applyActiveFilters) {
    const cfg = getTabConfig(tabKey);
    let rows = cfg.rows || [];
    if (applyActiveFilters && tabKey === 'tab-ventas') {
        const artQ = (ventasFilterArticulo || '').trim().toLowerCase();
        const famQ = (ventasFilterFamilia || '').trim().toLowerCase();
        if (artQ) rows = rows.filter(r => String(r.articulo || '').toLowerCase().includes(artQ));
        if (famQ) rows = rows.filter(r => String(r.familia || '').toLowerCase() === famQ);
    }
    if (applyActiveFilters && tabKey === activeTabKey) {
        const q = (document.getElementById('detail-search').value || '').trim().toLowerCase();
        if (q) rows = rows.filter(r => JSON.stringify(r).toLowerCase().includes(q));
    }
    return { cfg, rows };
}

async function exportToExcel(exportAllTabs = true) {
    if (!currentPayload || !currentPayload.resumen) return;
    if (typeof ExcelJS === 'undefined') {
        alert('La librería de Excel aún se está cargando. Intenta de nuevo en un momento.');
        return;
    }

    const wb = new ExcelJS.Workbook();
    wb.creator = 'Valora Más Power BI - MySonda';
    wb.created = new Date();

    const tabSheets = [
        ['tab-unificado', 'Todos'],
        ['tab-empenos', 'Empeños'],
        ['tab-refrendos', 'Refrendos'],
        ['tab-desempenos', 'Desempeños'],
        ['tab-ventas', 'Venta Prendas'],
        ['tab-apliq', 'Ap. Liquidados'],
        ['tab-abonos', 'Abonos Apartados'],
        ['tab-otros', 'Gastos Tarjetas Reimp'],
        ['tab-auxiliar', 'Libro Auxiliar']
    ];

    // PRIMERA HOJA: Resumen de Operaciones completo + Comparativo por Sucursal (exactamente igual, con diseño MySonda)
    buildResumenDashboardSheet(wb, currentPayload);

    if (exportAllTabs) {
        tabSheets.forEach(([key, name]) => {
            const { cfg, rows } = getRowsForExcelTab(key, true);
            buildAutoFitSheet(wb, name, cfg.headers, rows.map(cfg.csvRow), buildDetailTotalRow(key, rows));
        });
    } else {
        const pair = tabSheets.find(([k]) => k === activeTabKey) || ['tab-unificado', 'Todos'];
        const { cfg, rows } = getRowsForExcelTab(pair[0], true);
        buildAutoFitSheet(wb, pair[1], cfg.headers, rows.map(cfg.csvRow), buildDetailTotalRow(pair[0], rows));
    }

    const f1 = document.getElementById('fecha_inicio').value;
    const f2 = document.getElementById('fecha_fin').value;
    const suffix = exportAllTabs ? 'operaciones_completo' : activeTabKey.replace('tab-', '');

    const buffer = await wb.xlsx.writeBuffer();
    const blob = new Blob([buffer], {
        type: 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
    });
    const url = URL.createObjectURL(blob);
    const a = document.createElement('a');
    a.href = url;
    a.download = `mysonda_${suffix}_${f1}_a_${f2}.xlsx`;
    document.body.appendChild(a);
    a.click();
    a.remove();
    setTimeout(() => URL.revokeObjectURL(url), 1000);
}

async function downloadDepositariaExcel() {
    if (typeof ExcelJS === 'undefined') {
        alert('La librería de Excel aún se está cargando. Intenta de nuevo en un momento.');
        return;
    }

    const overlay = document.getElementById('mysonda-loading');
    const loadingText = overlay.querySelector('.fw-semibold');
    const prevText = loadingText ? loadingText.textContent : '';
    if (loadingText) loadingText.textContent = 'Generando Reporte de Depositaría en Excel...';
    overlay.style.display = 'flex';

    try {
        const params = new URLSearchParams();
        const sucEl = document.getElementById('mysonda_sucursal_id');
        const regEl = document.getElementById('regional_user_id');
        if (sucEl && sucEl.value) params.set('sucursal_id', sucEl.value);
        if (regEl && regEl.value) params.set('regional_user_id', regEl.value);

        const res = await fetch(`{{ route('mysonda.depositaria') }}?${params.toString()}`, {
            headers: { 'Accept': 'application/json' }
        });
        if (!res.ok) throw new Error('HTTP ' + res.status);
        const data = await res.json();

        if (!data.items || data.items.length === 0) {
            alert('No se encontraron prendas en depositaría para la selección actual.');
            return;
        }

        const wb = new ExcelJS.Workbook();
        wb.creator = 'Valora Más Power BI - MySonda';
        wb.created = new Date();

        // Hoja 1: Resumen Depositaría por sucursal
        const resHeaders = ['Sucursal', 'Contratos', 'Prendas', 'Vigentes', 'Vencidos', 'Peso T. (g)', 'Peso Neto (g)', 'Préstamo', 'Avalúo'];
        const resRows = (data.por_sucursal || []).map(s => [
            `${s.nombre} (#${s.id_valora_mas})`,
            s.contratos,
            s.prendas,
            s.vigentes,
            s.vencidos,
            s.peso_total,
            s.peso_neto,
            s.prestamo,
            s.avaluo
        ]);
        const r2 = (n) => Math.round(n * 100) / 100;
        const r3 = (n) => Math.round(n * 1000) / 1000;
        const resTot = [
            `TOTAL (${resRows.length})`,
            sum(data.por_sucursal, 'contratos'),
            sum(data.por_sucursal, 'prendas'),
            sum(data.por_sucursal, 'vigentes'),
            sum(data.por_sucursal, 'vencidos'),
            r3(sum(data.por_sucursal, 'peso_total')),
            r3(sum(data.por_sucursal, 'peso_neto')),
            r2(sum(data.por_sucursal, 'prestamo')),
            r2(sum(data.por_sucursal, 'avaluo'))
        ];
        buildAutoFitSheet(wb, 'Resumen Depositaría', resHeaders, resRows, resTot);

        // Hoja 2: Detalle completo de Depositaría (todas las prendas en una sola hoja continua)
        const depHeaders = [
            'Sucursal', 'Contrato', 'Folio', 'Fecha', 'Vence', 'Estatus', 'Cliente',
            'Tipo Tasa', 'Familia', 'Tipo Prenda', 'Código', 'Cant.', 'Artículo',
            'Hechura', 'Marca', 'Modelo', 'No. Serie', 'Tamaño', 'Color',
            'Descripción Completa', 'Kilates', 'Peso T.', 'Peso P.', 'Peso Neto',
            'Préstamo', 'Avalúo', 'Ubicación'
        ];
        const depRows = data.items.map(it => [
            it.sucursal, it.contrato, it.folio, it.fecha, it.vence, it.estatus, it.cliente,
            it.tipo_tasa, it.familia, it.tipo_prenda, it.codigo, it.cantidad, it.articulo,
            it.hechura, it.marca, it.modelo, it.no_serie, it.tamano, it.color,
            it.descripcion, it.kilates, it.peso_total, it.peso_piedras, it.peso_neto,
            it.prestamo, it.avaluo, it.ubicacion
        ]);
        const depTot = [
            `TOTAL (${data.items.length} prendas)`, '', '', '', '', '', '',
            '', '', '', '', sum(data.items, 'cantidad'), '',
            '', '', '', '', '', '',
            '', '', r3(sum(data.items, 'peso_total')), r3(sum(data.items, 'peso_piedras')), r3(sum(data.items, 'peso_neto')),
            r2(sum(data.items, 'prestamo')), r2(sum(data.items, 'avaluo')), ''
        ];
        buildAutoFitSheet(wb, 'Depositaría', depHeaders, depRows, depTot);

        const today = new Date().toISOString().slice(0, 10);
        const sucSlug = (sucEl && sucEl.value && sucEl.selectedOptions[0])
            ? sucEl.selectedOptions[0].textContent.trim().toLowerCase().replace(/[^a-z0-9]+/g, '_').replace(/^_|_$/g, '')
            : 'todas';

        const buffer = await wb.xlsx.writeBuffer();
        const blob = new Blob([buffer], {
            type: 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        });
        const url = URL.createObjectURL(blob);
        const a = document.createElement('a');
        a.href = url;
        a.download = `mysonda_depositaria_${sucSlug}_${today}.xlsx`;
        document.body.appendChild(a);
        a.click();
        a.remove();
        setTimeout(() => URL.revokeObjectURL(url), 1000);
    } catch (err) {
        alert('Error al descargar Depositaría: ' + err.message);
    } finally {
        if (loadingText) loadingText.textContent = prevText;
        overlay.style.display = 'none';
    }
}

async function downloadVitrinaExcel() {
    if (typeof ExcelJS === 'undefined') {
        alert('La librería de Excel aún se está cargando. Intenta de nuevo en un momento.');
        return;
    }

    const overlay = document.getElementById('mysonda-loading');
    const loadingText = overlay.querySelector('.fw-semibold');
    const prevText = loadingText ? loadingText.textContent : '';
    if (loadingText) loadingText.textContent = 'Generando Reporte de Existencias Vitrina en Excel...';
    overlay.style.display = 'flex';

    try {
        const params = new URLSearchParams();
        const sucEl = document.getElementById('mysonda_sucursal_id');
        const regEl = document.getElementById('regional_user_id');
        if (sucEl && sucEl.value) params.set('sucursal_id', sucEl.value);
        if (regEl && regEl.value) params.set('regional_user_id', regEl.value);

        const res = await fetch(`{{ route('mysonda.vitrina') }}?${params.toString()}`, {
            headers: { 'Accept': 'application/json' }
        });
        if (!res.ok) throw new Error('HTTP ' + res.status);
        const data = await res.json();

        if (!data.items || data.items.length === 0) {
            alert('No se encontraron artículos en vitrina para la selección actual.');
            return;
        }

        const wb = new ExcelJS.Workbook();
        wb.creator = 'Valora Más Power BI - MySonda';
        wb.created = new Date();

        const r2 = (n) => Math.round(n * 100) / 100;
        const r3 = (n) => Math.round(n * 1000) / 1000;

        // Hoja 1: Resumen Vitrina por sucursal
        const resHeaders = [
            'Sucursal', 'Artículos', 'Existencias', 'Almoneda', 'Dotación / Traspaso', 'Compras',
            'Peso (g)', 'Costo', 'Precio', 'Total Precio V.'
        ];
        const resRows = (data.por_sucursal || []).map(s => [
            `${s.nombre} (#${s.id_valora_mas})`,
            s.articulos,
            s.existencias,
            s.almoneda,
            s.dotacion_traspaso,
            s.compras,
            s.peso_total,
            s.costo,
            s.precio,
            s.precio_vitrina_total
        ]);
        const resTot = [
            `TOTAL (${resRows.length})`,
            sum(data.por_sucursal, 'articulos'),
            sum(data.por_sucursal, 'existencias'),
            sum(data.por_sucursal, 'almoneda'),
            sum(data.por_sucursal, 'dotacion_traspaso'),
            sum(data.por_sucursal, 'compras'),
            r3(sum(data.por_sucursal, 'peso_total')),
            r2(sum(data.por_sucursal, 'costo')),
            r2(sum(data.por_sucursal, 'precio')),
            r2(sum(data.por_sucursal, 'precio_vitrina_total'))
        ];
        buildAutoFitSheet(wb, 'Resumen Vitrina', resHeaders, resRows, resTot);

        // Hoja 2: Detalle completo de Existencias Vitrina
        const vitHeaders = [
            'Sucursal', 'No. Contrato', 'Código', 'Fecha Entrada', 'Origen', 'Familia', 'Tipo',
            'Descripción', 'Marca', 'Modelo', 'Serie', 'Peso', 'Kt.', 'Exis.',
            'Costo', 'Precio', 'Precio V.', 'Total Precio V.', 'Días Inv.', 'Ubicación'
        ];
        const vitRows = data.items.map(it => [
            it.sucursal, it.contrato, it.codigo, it.fecha_entrada, it.origen, it.familia, it.tipo_prenda,
            it.descripcion, it.marca, it.modelo, it.serie, it.peso, it.kilates, it.existencia,
            it.costo, it.precio, it.precio_vitrina, it.total_precio_vitrina, it.dias_inv, it.ubicacion
        ]);
        const vitTot = [
            `TOTAL (${data.items.length} artículos)`, '', '', '', '', '', '',
            '', '', '', '', r3(sum(data.items, 'peso')), '', sum(data.items, 'existencia'),
            r2(sum(data.items, 'costo')), r2(sum(data.items, 'precio')), r2(sum(data.items, 'precio_vitrina')),
            r2(sum(data.items, 'total_precio_vitrina')), '', ''
        ];
        buildAutoFitSheet(wb, 'Existencias Vitrina', vitHeaders, vitRows, vitTot);

        const today = new Date().toISOString().slice(0, 10);
        const sucSlug = (sucEl && sucEl.value && sucEl.selectedOptions[0])
            ? sucEl.selectedOptions[0].textContent.trim().toLowerCase().replace(/[^a-z0-9]+/g, '_').replace(/^_|_$/g, '')
            : 'todas';

        const buffer = await wb.xlsx.writeBuffer();
        const blob = new Blob([buffer], {
            type: 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        });
        const url = URL.createObjectURL(blob);
        const a = document.createElement('a');
        a.href = url;
        a.download = `mysonda_vitrina_${sucSlug}_${today}.xlsx`;
        document.body.appendChild(a);
        a.click();
        a.remove();
        setTimeout(() => URL.revokeObjectURL(url), 1000);
    } catch (err) {
        alert('Error al descargar Vitrina: ' + err.message);
    } finally {
        if (loadingText) loadingText.textContent = prevText;
        overlay.style.display = 'none';
    }
}

document.addEventListener('DOMContentLoaded', () => {
    document.querySelectorAll('#detail-tabs .nav-link').forEach(btn => {
        btn.addEventListener('click', () => activateTab(btn.dataset.tab));
    });
    document.getElementById('detail-search').addEventListener('input', () => renderActiveDetailTable(false));
    document.getElementById('mysonda-filter-form').addEventListener('submit', (e) => {
        e.preventDefault();
        loadMysondaData();
    });
    loadMysondaData();
});
</script>
@endsection
