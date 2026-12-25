<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>AURA IVF — Reproductive Medicine & Assisted Conception System</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=JetBrains+Mono:wght@400;500;600&family=Plus+Jakarta+Sans:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <style>
        :root {
            --accent: #0f6b66;
            --accent-hover: #0b5450;
            --accent-soft: #e6f2f1;
            --bg-page: #f5f7f8;
            --bg-sidebar: #ffffff;
            --bg-card: #ffffff;
            --bg-hover: #f1f5f5;
            --text-primary: #16232b;
            --text-secondary: #44545e;
            --text-muted: #62717b;
            --border-light: #e6ebed;
            --border-strong: #d3dbdf;
            --radius: 12px;
            --shadow: 0 1px 2px rgba(22, 35, 43, 0.05), 0 2px 8px rgba(22, 35, 43, 0.04);
            --sidebar-width: 264px;
            --font-sans: 'Plus Jakarta Sans', -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif;
            --font-mono: 'JetBrains Mono', ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, monospace;
        }

        * {
            box-sizing: border-box;
            margin: 0;
            padding: 0;
        }

        body {
            background: var(--bg-page);
            color: var(--text-primary);
            font-family: var(--font-sans);
            font-size: 14px;
            line-height: 1.5;
            -webkit-font-smoothing: antialiased;
            display: flex;
            min-height: 100vh;
        }

        a {
            color: inherit;
            text-decoration: none;
        }

        :focus-visible {
            outline: 2px solid var(--accent);
            outline-offset: 2px;
        }

        /* SIDEBAR */
        .sidebar {
            width: var(--sidebar-width);
            background: var(--bg-sidebar);
            border-right: 1px solid var(--border-light);
            height: 100vh;
            position: sticky;
            top: 0;
            display: flex;
            flex-direction: column;
            flex-shrink: 0;
            overflow-y: auto;
            z-index: 40;
        }

        .sidebar-header {
            padding: 1.1rem 1.25rem;
            display: flex;
            align-items: center;
            gap: 0.75rem;
        }

        .brand-logo {
            width: 36px;
            height: 36px;
            background: var(--accent);
            color: #ffffff;
            border-radius: 10px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-weight: 700;
            font-size: 17px;
            flex-shrink: 0;
        }

        .brand-title {
            font-size: 16px;
            font-weight: 700;
            line-height: 1.2;
        }

        .brand-badge {
            font-size: 11px;
            color: var(--text-muted);
        }

        .sidebar-menu {
            padding: 0.25rem 0.75rem 1rem;
            display: flex;
            flex-direction: column;
            gap: 2px;
            flex: 1;
        }

        .menu-category {
            font-size: 11px;
            font-weight: 600;
            color: var(--text-muted);
            padding: 1rem 0.75rem 0.35rem;
        }

        .menu-item {
            display: flex;
            align-items: center;
            justify-content: space-between;
            padding: 0.55rem 0.75rem;
            font-size: 13.5px;
            font-weight: 500;
            color: var(--text-secondary);
            border-radius: 8px;
            transition: background 0.15s ease, color 0.15s ease;
        }

        .menu-item-left {
            display: flex;
            align-items: center;
            gap: 0.7rem;
        }

        .menu-icon {
            display: flex;
            align-items: center;
            justify-content: center;
            width: 20px;
            height: 20px;
            flex-shrink: 0;
        }

        .menu-item:hover {
            color: var(--text-primary);
            background: var(--bg-hover);
        }

        .menu-item.active {
            background: var(--accent-soft);
            color: var(--accent);
            font-weight: 600;
        }

        .sidebar-footer {
            padding: 0.9rem 1.25rem;
            border-top: 1px solid var(--border-light);
            font-size: 11px;
            color: var(--text-muted);
        }

        .status-pill {
            display: inline-flex;
            align-items: center;
            gap: 6px;
        }

        .status-dot {
            width: 7px;
            height: 7px;
            background: #1f9d6b;
            border-radius: 50%;
        }

        .sidebar-backdrop,
        .menu-toggle {
            display: none;
        }

        /* MAIN AREA */
        .main-wrapper {
            flex: 1;
            display: flex;
            flex-direction: column;
            min-width: 0;
        }

        .top-bar {
            min-height: 62px;
            border-bottom: 1px solid var(--border-light);
            background: #ffffff;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 1rem;
            padding: 0.5rem 2rem;
            position: sticky;
            top: 0;
            z-index: 30;
        }

        .top-bar-title {
            font-size: 17px;
            font-weight: 700;
            display: flex;
            align-items: center;
            gap: 0.6rem;
        }

        .top-bar-meta {
            display: flex;
            align-items: center;
            gap: 1.25rem;
            font-size: 12px;
            color: var(--text-secondary);
        }

        .content-area {
            padding: 1.75rem 2rem;
            max-width: 1600px;
            width: 100%;
        }

        /* METRICS */
        .metrics-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(140px, 1fr));
            gap: 14px;
            margin-bottom: 1.5rem;
        }

        .metric-card {
            background: var(--bg-card);
            border: 1px solid var(--border-light);
            border-radius: var(--radius);
            padding: 1rem 1.15rem;
            display: flex;
            flex-direction: column;
        }

        .metrics-grid .metric-card {
            min-width: 0;
            box-shadow: var(--shadow);
        }

        .metric-label {
            font-size: 12.5px;
            font-weight: 500;
            color: var(--text-secondary);
        }

        .metric-value {
            font-size: 28px;
            font-weight: 700;
            letter-spacing: -0.5px;
            line-height: 1.3;
            font-variant-numeric: tabular-nums;
        }

        .metric-sub {
            font-size: 12px;
            color: var(--text-muted);
        }

        .metric-bar {
            height: 5px;
            border-radius: 3px;
            background: var(--border-light);
            margin: 0.35rem 0 0.5rem;
            overflow: hidden;
        }

        .metric-bar span {
            display: block;
            height: 100%;
            background: var(--accent);
            border-radius: 3px;
        }

        .overview-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(min(100%, 460px), 1fr));
            gap: 1.5rem;
        }

        /* PANELS */
        .panel {
            background: var(--bg-card);
            border: 1px solid var(--border-light);
            border-radius: var(--radius);
            box-shadow: var(--shadow);
            margin-bottom: 1.5rem;
            overflow: hidden;
        }

        .panel-header {
            padding: 1rem 1.35rem;
            border-bottom: 1px solid var(--border-light);
            display: flex;
            align-items: center;
            justify-content: space-between;
            flex-wrap: wrap;
            gap: 0.75rem;
        }

        .panel-title {
            font-size: 15px;
            font-weight: 700;
            display: flex;
            align-items: center;
            gap: 0.75rem;
        }

        .panel-desc {
            font-size: 12.5px;
            color: var(--text-muted);
            margin-top: 2px;
        }

        .panel-actions {
            display: flex;
            align-items: center;
            flex-wrap: wrap;
            gap: 0.6rem;
        }

        /* BUTTONS */
        .btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 0.4rem;
            padding: 0.55rem 1rem;
            font-size: 13px;
            font-weight: 600;
            font-family: var(--font-sans);
            cursor: pointer;
            border-radius: 8px;
            border: 1px solid transparent;
            white-space: nowrap;
            transition: background 0.15s ease, border-color 0.15s ease;
        }

        .btn:disabled {
            opacity: 0.55;
            cursor: not-allowed;
        }

        .btn-black {
            background: var(--accent);
            color: #ffffff;
        }

        .btn-black:hover:not(:disabled) {
            background: var(--accent-hover);
        }

        .btn-outline {
            background: #ffffff;
            color: var(--text-primary);
            border-color: var(--border-strong);
        }

        .btn-outline:hover:not(:disabled) {
            background: var(--bg-hover);
        }

        .btn-danger {
            background: transparent;
            color: #b3372c;
        }

        .btn-danger:hover:not(:disabled) {
            background: #fdeeec;
        }

        .btn-sm {
            padding: 0.35rem 0.7rem;
            font-size: 12px;
        }

        /* TABLES */
        .table-responsive {
            width: 100%;
            overflow-x: auto;
        }

        table.clinical-table {
            width: 100%;
            border-collapse: collapse;
            text-align: left;
            font-size: 13px;
        }

        table.clinical-table th {
            padding: 0.65rem 1rem;
            background: #f9fbfb;
            font-size: 12px;
            font-weight: 600;
            color: var(--text-muted);
            border-bottom: 1px solid var(--border-light);
            white-space: nowrap;
        }

        table.clinical-table td {
            padding: 0.8rem 1rem;
            border-bottom: 1px solid var(--border-light);
            vertical-align: middle;
        }

        table.clinical-table tr:last-child td {
            border-bottom: none;
        }

        table.clinical-table tbody tr:hover td {
            background: #f9fbfb;
        }

        table.clinical-table td:first-child.mono {
            white-space: nowrap;
        }

        /* Row actions stay reachable while a wide table scrolls sideways */
        table.clinical-table td.text-right:last-child,
        table.clinical-table th.text-right:last-child {
            position: sticky;
            right: 0;
            text-align: right;
            white-space: nowrap;
            box-shadow: -8px 0 8px -8px rgba(22, 35, 43, 0.15);
        }

        table.clinical-table td.text-right:last-child {
            background: #ffffff;
        }

        /* TAGS */
        .tag {
            display: inline-block;
            font-size: 11.5px;
            font-weight: 600;
            padding: 2px 9px;
            border-radius: 20px;
            white-space: nowrap;
            background: #eef2f4;
            color: var(--text-secondary);
        }

        .tag-black,
        .tag-info {
            background: var(--accent-soft);
            color: var(--accent);
        }

        .tag-success {
            background: #e4f5ec;
            color: #16704a;
        }

        .tag-warn {
            background: #fdf2dc;
            color: #85540a;
        }

        .tag-danger {
            background: #fdeae8;
            color: #a32e24;
        }

        /* FORMS */
        .form-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(min(100%, 220px), 1fr));
            gap: 1.1rem;
            padding: 1.5rem;
        }

        .form-group {
            display: flex;
            flex-direction: column;
            gap: 0.35rem;
            min-width: 0;
        }

        .form-label {
            font-size: 12.5px;
            font-weight: 600;
            color: var(--text-secondary);
        }

        .form-control {
            width: 100%;
            padding: 0.6rem 0.75rem;
            font-size: 14px;
            border: 1px solid var(--border-strong);
            border-radius: 8px;
            background: #ffffff;
            color: var(--text-primary);
            font-family: var(--font-sans);
            transition: border-color 0.15s ease, box-shadow 0.15s ease;
        }

        .form-control:focus {
            outline: none;
            border-color: var(--accent);
            box-shadow: 0 0 0 3px rgba(15, 107, 102, 0.16);
        }

        textarea.form-control {
            min-height: 76px;
            resize: vertical;
        }

        /* MESSAGES */
        .alert-box {
            border-radius: 10px;
            padding: 0.85rem 1.15rem;
            margin-bottom: 1.25rem;
            font-size: 13.5px;
            background: var(--accent-soft);
        }

        .alert-danger {
            background: #fdeae8;
            color: #8c271e;
        }

        .alert-box ul {
            margin: 0.25rem 0 0 1.25rem;
        }

        .toast {
            position: fixed;
            right: 1.5rem;
            bottom: 1.5rem;
            max-width: min(420px, calc(100vw - 3rem));
            background: #16332f;
            color: #ffffff;
            padding: 0.85rem 1.15rem;
            border-radius: 10px;
            box-shadow: 0 10px 30px rgba(22, 35, 43, 0.25);
            font-size: 13.5px;
            z-index: 1100;
            animation: rise 0.25s ease;
            transition: opacity 0.3s ease, visibility 0.3s;
        }

        .toast.hide {
            opacity: 0;
            visibility: hidden;
        }

        /* MODALS */
        .modal-overlay {
            position: fixed;
            inset: 0;
            background: rgba(22, 35, 43, 0.45);
            display: none;
            align-items: center;
            justify-content: center;
            z-index: 1000;
            padding: 1.5rem;
        }

        .modal-overlay.active {
            display: flex;
            animation: fade 0.15s ease;
        }

        .modal-overlay.active .modal-dialog {
            animation: rise 0.2s ease;
        }

        .modal-dialog {
            background: #ffffff;
            border-radius: 14px;
            box-shadow: 0 20px 50px rgba(22, 35, 43, 0.25);
            width: 100%;
            max-width: 700px;
            max-height: 90vh;
            overflow-y: auto;
            text-align: left;
            white-space: normal;
        }

        .modal-header {
            padding: 1rem 1.5rem;
            border-bottom: 1px solid var(--border-light);
            display: flex;
            align-items: center;
            justify-content: space-between;
            background: #ffffff;
            position: sticky;
            top: 0;
            z-index: 1;
        }

        .modal-title {
            font-size: 16px;
            font-weight: 700;
        }

        .modal-close {
            background: none;
            border: none;
            border-radius: 6px;
            color: var(--text-muted);
            font-size: 22px;
            cursor: pointer;
            width: 32px;
            height: 32px;
            line-height: 1;
        }

        .modal-close:hover {
            background: var(--bg-hover);
        }

        .modal-body {
            padding: 1.5rem;
            display: flex;
            flex-direction: column;
            gap: 1.1rem;
        }

        .modal-footer {
            padding: 0.9rem 1.5rem;
            border-top: 1px solid var(--border-light);
            background: #ffffff;
            display: flex;
            align-items: center;
            justify-content: flex-end;
            flex-wrap: wrap;
            gap: 0.75rem;
            position: sticky;
            bottom: 0;
        }

        @keyframes fade {
            from { opacity: 0; }
        }

        @keyframes rise {
            from { opacity: 0; transform: translateY(10px); }
        }

        /* UTILITY */
        .mono {
            font-variant-numeric: tabular-nums;
        }

        .text-muted {
            color: var(--text-muted);
        }

        .text-right {
            text-align: right;
        }

        .font-bold {
            font-weight: 600;
        }

        .mb-2 { margin-bottom: 0.5rem; }

        @media (max-width: 960px) {
            .sidebar {
                position: fixed;
                left: 0;
                transform: translateX(-100%);
                visibility: hidden;
                transition: transform 0.2s ease, visibility 0.2s;
            }

            .sidebar-open .sidebar {
                transform: none;
                visibility: visible;
            }

            .sidebar-open .sidebar-backdrop {
                display: block;
                position: fixed;
                inset: 0;
                background: rgba(22, 35, 43, 0.45);
                z-index: 35;
            }

            table.clinical-table .text-right:last-child {
                position: static !important;
                box-shadow: none !important;
            }

            .menu-toggle {
                display: block;
                background: none;
                border: none;
                font-size: 20px;
                color: inherit;
                cursor: pointer;
                width: 40px;
                height: 40px;
            }

            .top-bar {
                padding: 0.5rem 1rem;
            }

            .top-bar-date {
                display: none;
            }

            .content-area {
                padding: 1rem;
            }

            [style*="grid-template-columns: 1fr 1fr"] {
                grid-template-columns: 1fr !important;
            }
        }

        @media (max-width: 600px) {
            .top-bar-user {
                display: none;
            }

            .metrics-grid {
                grid-template-columns: 1fr 1fr;
            }

            .modal-overlay {
                padding: 0.5rem;
            }
        }

        @media (prefers-reduced-motion: reduce) {
            * {
                animation: none !important;
                transition: none !important;
            }
        }

        /* Printing from an open dialog (e.g. the consent form) prints only that dialog */
        @media print {
            .sidebar,
            .top-bar,
            .toast,
            .modal-header,
            .modal-footer,
            .no-print,
            body:has(.modal-overlay.active) .clinical-table,
            body:has(.modal-overlay.active) .panel-header {
                display: none !important;
            }

            body,
            .main-wrapper,
            .modal-overlay.active,
            .modal-overlay.active .modal-dialog,
            .modal-overlay.active .modal-body {
                display: block;
            }

            .content-area,
            .modal-overlay.active {
                position: static;
                padding: 0;
                background: none;
                animation: none;
            }

            .panel {
                border: none;
                box-shadow: none;
                overflow: visible;
            }

            .modal-overlay.active .modal-dialog {
                max-width: none !important;
                max-height: none;
                overflow: visible;
                box-shadow: none;
                animation: none;
            }

            .table-responsive {
                overflow: visible;
            }
        }
    </style>
</head>
<body>

    <!-- LEFT SIDEBAR WITH ICONS & BADGE COUNTS -->
    <div class="sidebar-backdrop" onclick="toggleSidebar(false)"></div>
    <aside class="sidebar" id="sidebar">
        <div class="sidebar-header">
            <div class="brand-logo">A</div>
            <div>
                <div class="brand-title">AURA IVF</div>
                <div class="brand-badge">CLINICAL OS</div>
            </div>
        </div>

        @php
            $u = Auth::user();
            $showMain = !$u || $u->canAccessTab('overview') || $u->canAccessTab('leads') || $u->canAccessTab('couples');
            $showTreatment = !$u || $u->canAccessTab('cycles') || $u->canAccessTab('laboratory') || $u->canAccessTab('transfers') || $u->canAccessTab('failures');
            $showMaternity = !$u || $u->canAccessTab('antenatal') || $u->canAccessTab('deliveries') || $u->canAccessTab('pediatrics') || $u->canAccessTab('cryobank');
            $showAdmin = !$u || $u->canAccessTab('settings');
        @endphp

        <nav class="sidebar-menu">
            @if($showMain)
            <div class="menu-category">MAIN SYSTEM</div>
            
            @if(!$u || $u->canAccessTab('overview'))
            <!-- 1. Overview & Metrics -->
            <a href="{{ route('ivf.home', ['tab' => 'overview']) }}" class="menu-item {{ $activeTab === 'overview' ? 'active' : '' }}">
                <div class="menu-item-left">
                    <span class="menu-icon">
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75">
                            <rect x="3" y="3" width="7" height="7"></rect>
                            <rect x="14" y="3" width="7" height="7"></rect>
                            <rect x="14" y="14" width="7" height="7"></rect>
                            <rect x="3" y="14" width="7" height="7"></rect>
                        </svg>
                    </span>
                    <span>Overview & Metrics</span>
                </div>
            </a>
            @endif

            @if(!$u || $u->canAccessTab('leads'))
            <!-- Enquiries & CRM -->
            <a href="{{ route('ivf.home', ['tab' => 'leads']) }}" class="menu-item {{ $activeTab === 'leads' ? 'active' : '' }}">
                <div class="menu-item-left">
                    <span class="menu-icon">
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75">
                            <path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"></path>
                        </svg>
                    </span>
                    <span>Enquiries & CRM</span>
                </div>
            </a>
            @endif

            @if(!$u || $u->canAccessTab('couples'))
            <!-- Couples & Workup -->
            <a href="{{ route('ivf.home', ['tab' => 'couples']) }}" class="menu-item {{ $activeTab === 'couples' ? 'active' : '' }}">
                <div class="menu-item-left">
                    <span class="menu-icon">
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75">
                            <path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"></path>
                            <circle cx="9" cy="7" r="4"></circle>
                            <path d="M23 21v-2a4 4 0 0 0-3-3.87"></path>
                            <path d="M16 3.13a4 4 0 0 1 0 7.75"></path>
                        </svg>
                    </span>
                    <span>Couples & Workup</span>
                </div>
            </a>
            @endif
            @endif

            @if($showTreatment)
            <div class="menu-category">TREATMENT & LAB</div>

            @if(!$u || $u->canAccessTab('cycles'))
            <!-- Stimulation & Folliculometry -->
            <a href="{{ route('ivf.home', ['tab' => 'cycles']) }}" class="menu-item {{ $activeTab === 'cycles' ? 'active' : '' }}">
                <div class="menu-item-left">
                    <span class="menu-icon">
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75">
                            <polyline points="22 12 18 12 15 21 9 3 6 12 2 12"></polyline>
                        </svg>
                    </span>
                    <span>Stimulation & Folliculometry</span>
                </div>
            </a>
            @endif

            @if(!$u || $u->canAccessTab('laboratory'))
            <!-- OPU & Embryology Lab -->
            <a href="{{ route('ivf.home', ['tab' => 'laboratory']) }}" class="menu-item {{ $activeTab === 'laboratory' ? 'active' : '' }}">
                <div class="menu-item-left">
                    <span class="menu-icon">
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75">
                            <circle cx="12" cy="12" r="10"></circle>
                            <circle cx="12" cy="12" r="4"></circle>
                            <line x1="4.93" y1="4.93" x2="9.17" y2="9.17"></line>
                            <line x1="14.83" y1="14.83" x2="19.07" y2="19.07"></line>
                        </svg>
                    </span>
                    <span>OPU & Embryology Lab</span>
                </div>
            </a>
            @endif

            @if(!$u || $u->canAccessTab('transfers'))
            <!-- Embryo Transfers & Beta-hCG -->
            <a href="{{ route('ivf.home', ['tab' => 'transfers']) }}" class="menu-item {{ $activeTab === 'transfers' ? 'active' : '' }}">
                <div class="menu-item-left">
                    <span class="menu-icon">
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75">
                            <path d="M12 2.69l5.66 5.66a8 8 0 1 1-11.31 0z"></path>
                        </svg>
                    </span>
                    <span>Embryo Transfers</span>
                </div>
            </a>
            @endif

            @if(!$u || $u->canAccessTab('failures'))
            <!-- Failure RCA & Re-attempts -->
            <a href="{{ route('ivf.home', ['tab' => 'failures']) }}" class="menu-item {{ $activeTab === 'failures' ? 'active' : '' }}">
                <div class="menu-item-left">
                    <span class="menu-icon">
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75">
                            <polyline points="1 4 1 10 7 10"></polyline>
                            <polyline points="23 20 23 14 17 14"></polyline>
                            <path d="M20.49 9A9 9 0 0 0 5.64 5.64L1 10m22 4l-4.64 4.36A9 9 0 0 1 3.51 15"></path>
                        </svg>
                    </span>
                    <span>Failure RCA & Re-attempts</span>
                </div>
            </a>
            @endif
            @endif

            @if($showMaternity)
            <div class="menu-category">MATERNITY & BIO-BANK</div>

            @if(!$u || $u->canAccessTab('antenatal'))
            <!-- Antenatal Care (ANC) -->
            <a href="{{ route('ivf.home', ['tab' => 'antenatal']) }}" class="menu-item {{ $activeTab === 'antenatal' ? 'active' : '' }}">
                <div class="menu-item-left">
                    <span class="menu-icon">
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75">
                            <path d="M20.84 4.61a5.5 5.5 0 0 0-7.78 0L12 5.67l-1.06-1.06a5.5 5.5 0 0 0-7.78 7.78l1.06 1.06L12 21.23l7.78-7.78 1.06-1.06a5.5 5.5 0 0 0 0-7.78z"></path>
                        </svg>
                    </span>
                    <span>Antenatal Care (ANC)</span>
                </div>
            </a>
            @endif

            @if(!$u || $u->canAccessTab('deliveries'))
            <!-- Labor & Delivery -->
            <a href="{{ route('ivf.home', ['tab' => 'deliveries']) }}" class="menu-item {{ $activeTab === 'deliveries' ? 'active' : '' }}">
                <div class="menu-item-left">
                    <span class="menu-icon">
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75">
                            <rect x="2" y="4" width="20" height="16" rx="2"></rect>
                            <path d="M7 15h10"></path>
                            <path d="M12 9v6"></path>
                        </svg>
                    </span>
                    <span>Labor & Delivery</span>
                </div>
            </a>
            @endif

            @if(!$u || $u->canAccessTab('pediatrics'))
            <!-- Pediatrics & Vaccinations -->
            <a href="{{ route('ivf.home', ['tab' => 'pediatrics']) }}" class="menu-item {{ $activeTab === 'pediatrics' ? 'active' : '' }}">
                <div class="menu-item-left">
                    <span class="menu-icon">
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75">
                            <path d="M18 2l4 4"></path>
                            <path d="M17 7l3-3"></path>
                            <path d="M19 9l-8.5 8.5a2.12 2.12 0 0 1-3 0l-2-2a2.12 2.12 0 0 1 0-3L14 5"></path>
                            <path d="M5 19l-3 3"></path>
                            <path d="M14 10l-4 4"></path>
                        </svg>
                    </span>
                    <span>Pediatrics & Vaccinations</span>
                </div>
            </a>
            @endif

            @if(!$u || $u->canAccessTab('cryobank'))
            <!-- Cryobank & Bio-Repository -->
            <a href="{{ route('ivf.home', ['tab' => 'cryobank']) }}" class="menu-item {{ $activeTab === 'cryobank' ? 'active' : '' }}">
                <div class="menu-item-left">
                    <span class="menu-icon">
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75">
                            <line x1="12" y1="2" x2="12" y2="22"></line>
                            <line x1="2" y1="12" x2="22" y2="12"></line>
                            <line x1="4.93" y1="4.93" x2="19.07" y2="19.07"></line>
                            <line x1="19.07" y1="4.93" x2="4.93" y2="19.07"></line>
                            <circle cx="12" cy="12" r="3"></circle>
                        </svg>
                    </span>
                    <span>Cryobank &amp; Bio-Repository</span>
                </div>
            </a>
            @endif
            @endif

            @if($showAdmin)
            <div class="menu-category">ADMINISTRATION</div>

            @if(!$u || $u->canAccessTab('settings'))
            <!-- Settings & Access Control -->
            <a href="{{ route('ivf.home', ['tab' => 'settings']) }}" class="menu-item {{ $activeTab === 'settings' ? 'active' : '' }}">
                <div class="menu-item-left">
                    <span class="menu-icon">
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75">
                            <circle cx="12" cy="12" r="3"></circle>
                            <path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 0 1 0 2.83 2 2 0 0 1-2.83 0l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 0 1-2 2 2 2 0 0 1-2-2v-.09A1.65 1.65 0 0 0 9 19.4a1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 0 1-2.83 0 2 2 0 0 1 0-2.83l.06-.06a1.65 1.65 0 0 0 .33-1.82 1.65 1.65 0 0 0-1.51-1H3a2 2 0 0 1-2-2 2 2 0 0 1 2-2h.09A1.65 1.65 0 0 0 4.6 9a1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 0 1 0-2.83 2 2 0 0 1 2.83 0l.06.06a1.65 1.65 0 0 0 1.82.33H9a1.65 1.65 0 0 0 1-1.51V3a2 2 0 0 1 2-2 2 2 0 0 1 2 2v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 0 1 2.83 0 2 2 0 0 1 0 2.83l-.06.06a1.65 1.65 0 0 0-.33 1.82V9a1.65 1.65 0 0 0 1.51 1H21a2 2 0 0 1 2 2 2 2 0 0 1-2 2h-.09a1.65 1.65 0 0 0-1.51 1z"></path>
                        </svg>
                    </span>
                    <span>Settings &amp; Access Control</span>
                </div>
            </a>
            @endif
            @endif
        </nav>

        <div class="sidebar-footer">
            <div class="status-pill">
                <span class="status-dot"></span>
                <span>AURA REPRODUCTIVE MEDICINE</span>
            </div>
        </div>
    </aside>

    <!-- RIGHT MAIN WORKSPACE -->
    <div class="main-wrapper">
        <header class="top-bar">
            <div class="top-bar-title">
                <button type="button" class="menu-toggle" onclick="toggleSidebar(true)" aria-label="Open menu">&#9776;</button>
                <span>{{ ucfirst($activeTab) }}</span>
            </div>

            <div class="top-bar-meta" style="display: flex; align-items: center; gap: 14px;">
                <span class="top-bar-date">{{ date('l, d F Y') }}</span>
                <div style="display: flex; align-items: center; gap: 10px;">
                    <div class="top-bar-user" style="text-align: right; line-height: 1.25;">
                        <div style="font-weight: 700; font-size: 12.5px;">
                            {{ Auth::user()->name ?? 'Dr. Elena Vance, MD' }}
                        </div>
                        <div class="text-muted mono" style="font-size: 10px;">
                            {{ Auth::user()->role ?? 'Super Admin / Medical Director' }}
                        </div>
                    </div>
                    <button type="button" class="btn btn-outline btn-sm" onclick="openModal('passwordModal')">Password</button>
                    <form action="{{ route('logout') }}" method="POST" style="display: inline;">
                        @csrf
                        <button type="submit" class="btn btn-outline btn-sm" title="Sign out of workstation">
                            Sign Out &rarr;
                        </button>
                    </form>
                </div>
            </div>
        </header>

        <main class="content-area">
            @if(session('success'))
                <div class="toast" role="status" id="successToast">{{ session('success') }}</div>
            @endif

            @if(session('error'))
                <div class="alert-box alert-danger" role="alert">{{ session('error') }}</div>
            @endif

            @if($errors->any())
                <div class="alert-box alert-danger" role="alert">
                    <div>
                        <strong>Not saved. Please check:</strong>
                        <ul>
                            @foreach($errors->all() as $error)
                                <li>{{ $error }}</li>
                            @endforeach
                        </ul>
                    </div>
                </div>
            @endif

            @yield('content')
        </main>
    </div>

    <div class="modal-overlay" id="passwordModal">
        <div class="modal-dialog" style="max-width: 440px;">
            <div class="modal-header">
                <div class="modal-title">Change your password</div>
                <button type="button" class="modal-close" onclick="closeModal('passwordModal')" aria-label="Close">&times;</button>
            </div>
            <form action="{{ route('ivf.users.password') }}" method="POST">
                @csrf
                <div class="modal-body">
                    <div class="form-group">
                        <label class="form-label" for="pw_current">Current password</label>
                        <input type="password" id="pw_current" name="current_password" class="form-control" required autocomplete="current-password">
                    </div>
                    <div class="form-group">
                        <label class="form-label" for="pw_new">New password (min 8 characters)</label>
                        <input type="password" id="pw_new" name="new_password" class="form-control" required minlength="8" autocomplete="new-password">
                    </div>
                    <div class="form-group">
                        <label class="form-label" for="pw_confirm">Repeat new password</label>
                        <input type="password" id="pw_confirm" name="new_password_confirmation" class="form-control" required minlength="8" autocomplete="new-password">
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline" onclick="closeModal('passwordModal')">Cancel</button>
                    <button type="submit" class="btn btn-black">Change password</button>
                </div>
            </form>
        </div>
    </div>

    <!-- NATIVE VANILLA JAVASCRIPT MODAL & SEARCH HELPERS  -->
    <script>
        function openModal(id) {
            const el = document.getElementById(id);
            if (el) {
                el.classList.add('active');
            }
        }

        function closeModal(id) {
            const el = document.getElementById(id);
            if (el) {
                el.classList.remove('active');
            }
        }

        // Live instant filter for select options with search
        function filterSelectOptions(selectId, query) {
            const select = document.getElementById(selectId);
            if (!select) return;
            const q = query.toLowerCase().trim();
            let matchCount = 0;
            
            const options = select.querySelectorAll('option');
            options.forEach(opt => {
                const searchData = (opt.getAttribute('data-search') || opt.textContent).toLowerCase();
                if (!q || searchData.includes(q)) {
                    opt.style.display = '';
                    opt.disabled = false;
                    matchCount++;
                } else {
                    opt.style.display = 'none';
                    opt.disabled = true;
                }
            });

            // Auto-select first visible option if current selection is hidden
            const selectedOpt = select.options[select.selectedIndex];
            if (!selectedOpt || selectedOpt.style.display === 'none') {
                for (let i = 0; i < select.options.length; i++) {
                    if (select.options[i].style.display !== 'none' && !select.options[i].disabled) {
                        select.selectedIndex = i;
                        break;
                    }
                }
            }

            const countEl = document.getElementById(selectId + '_count');
            if (countEl) countEl.textContent = matchCount;
        }

        // Live table row search filter
        function filterTable(tbodyId, query) {
            const tbody = document.getElementById(tbodyId);
            if (!tbody) return;
            const q = query.toLowerCase().trim();
            const rows = tbody.querySelectorAll('tr');
            rows.forEach(tr => {
                const text = tr.innerText.toLowerCase();
                tr.style.display = (!q || text.includes(q)) ? '' : 'none';
            });
        }

        function toggleSidebar(open) {
            document.body.classList.toggle('sidebar-open', open);
        }

        // Confirm deletions, and stop a double click from saving a record twice
        document.addEventListener('submit', function(e) {
            const form = e.target;
            if (form.dataset.confirm && !confirm(form.dataset.confirm)) {
                e.preventDefault();
                return;
            }
            const modal = form.closest('.modal-overlay');
            if (modal && !form.elements._modal) {
                const marker = document.createElement('input');
                marker.type = 'hidden';
                marker.name = '_modal';
                marker.value = modal.id;
                form.appendChild(marker);
            }
            form.querySelectorAll('button[type="submit"]').forEach(button => button.disabled = true);
        });

        // Browser "back" can restore a page with its buttons still disabled
        window.addEventListener('pageshow', function(e) {
            if (e.persisted) {
                document.querySelectorAll('button[type="submit"]').forEach(button => button.disabled = false);
            }
        });

        // After a validation error, reopen the form with what the user had typed
        @if($errors->any() && old('_modal'))
            (function(values) {
                const modal = document.getElementById(values._modal);
                if (!modal) return;
                modal.querySelectorAll('[name]').forEach(field => {
                    const value = values[field.name];
                    if (field.name !== '_token' && !['password', 'file'].includes(field.type) && (value === null || ['string', 'number'].includes(typeof value))) {
                        field.value = value ?? '';
                    }
                });
                openModal(modal.id);
            })(@json(old()));
        @endif

        const successToast = document.getElementById('successToast');
        if (successToast) {
            setTimeout(() => successToast.classList.add('hide'), 5000);
        }

        // Close on escape key
        document.addEventListener('keydown', function(e) {
            if (e.key === 'Escape') {
                document.querySelectorAll('.modal-overlay.active').forEach(modal => {
                    modal.classList.remove('active');
                });
            }
        });
    </script>
</body>
</html>
