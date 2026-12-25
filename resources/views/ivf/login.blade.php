<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Sign In — AURA IVF Reproductive Medicine Clinical OS</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=JetBrains+Mono:wght@400;500;600&family=Plus+Jakarta+Sans:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <style>
        :root {
            --accent: #0f6b66;
            --accent-hover: #0b5450;
            --text-primary: #16232b;
            --text-muted: #62717b;
            --border: #d3dbdf;
            --font-sans: 'Plus Jakarta Sans', -apple-system, BlinkMacSystemFont, "Segoe UI", sans-serif;
        }

        * {
            box-sizing: border-box;
            margin: 0;
            padding: 0;
        }

        body {
            font-family: var(--font-sans);
            background: #eaf1f1;
            color: var(--text-primary);
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 20px;
        }

        .auth-container {
            width: 100%;
            max-width: 420px;
            padding: 2.25rem 2rem;
            background: #ffffff;
            border-radius: 16px;
            box-shadow: 0 12px 40px rgba(22, 35, 43, 0.1);
        }

        .auth-brand {
            margin-bottom: 1.75rem;
        }

        .brand-logo {
            width: 44px;
            height: 44px;
            background: var(--accent);
            color: #ffffff;
            border-radius: 12px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-weight: 700;
            font-size: 20px;
            margin-bottom: 1rem;
        }

        .brand-title {
            font-size: 24px;
            font-weight: 700;
        }

        .brand-sub {
            font-size: 13.5px;
            color: var(--text-muted);
        }

        .form-group {
            margin-bottom: 1.1rem;
        }

        .form-label {
            display: block;
            font-size: 13px;
            font-weight: 600;
            margin-bottom: 6px;
        }

        .form-control {
            width: 100%;
            padding: 11px 12px;
            font-family: var(--font-sans);
            font-size: 15px;
            border: 1px solid var(--border);
            border-radius: 8px;
            color: var(--text-primary);
            transition: border-color 0.15s ease, box-shadow 0.15s ease;
        }

        .form-control:focus {
            outline: none;
            border-color: var(--accent);
            box-shadow: 0 0 0 3px rgba(15, 107, 102, 0.16);
        }

        input[type="checkbox"] {
            accent-color: var(--accent);
            width: 16px;
            height: 16px;
        }

        .btn-submit {
            width: 100%;
            padding: 12px 16px;
            background: var(--accent);
            color: #ffffff;
            border: none;
            border-radius: 8px;
            font-family: var(--font-sans);
            font-size: 15px;
            font-weight: 600;
            cursor: pointer;
            transition: background 0.15s ease;
        }

        .btn-submit:hover {
            background: var(--accent-hover);
        }

        .btn-submit:focus-visible,
        .quick-btn:focus-visible {
            outline: 2px solid var(--accent);
            outline-offset: 2px;
        }

        .alert-box {
            border-radius: 8px;
            padding: 10px 14px;
            margin-bottom: 1.25rem;
            font-size: 13px;
            background: #eef3f3;
        }

        .quick-accounts {
            margin-top: 1.75rem;
            padding-top: 1.25rem;
            border-top: 1px solid #e6ebed;
        }

        .quick-accounts-title {
            font-size: 12.5px;
            font-weight: 600;
            margin-bottom: 8px;
            color: var(--text-muted);
        }

        .quick-btn {
            display: block;
            width: 100%;
            text-align: left;
            padding: 8px 12px;
            margin-bottom: 6px;
            background: #ffffff;
            border: 1px solid #e6ebed;
            border-radius: 8px;
            font-family: var(--font-sans);
            font-size: 12px;
            color: var(--text-muted);
            cursor: pointer;
            transition: background 0.15s ease;
        }

        .quick-btn:hover {
            background: #f1f5f5;
        }

        .quick-btn strong {
            display: block;
            font-size: 13px;
            color: var(--text-primary);
        }
    </style>
</head>
<body>
    <div class="auth-container">
        <div class="auth-brand">
            <div class="brand-logo">A</div>
            <div class="brand-title">AURA IVF</div>
            <div class="brand-sub">Reproductive Medicine &amp; Assisted Conception</div>
        </div>

        @if(session('success'))
            <div class="alert-box">
                {{ session('success') }}
            </div>
        @endif

        @if($errors->any())
            <div class="alert-box">
                <strong>Could not sign in</strong>
                <ul style="margin-left: 1rem; margin-top: 4px;">
                    @foreach($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        <form action="{{ route('login.post') }}" method="POST">
            @csrf
            <div class="form-group">
                <label class="form-label" for="email">Staff Email / Username</label>
                <input type="email" id="email" name="email" class="form-control" value="{{ old('email') }}" required autofocus autocomplete="username">
            </div>

            <div class="form-group">
                <label class="form-label" for="password">Password</label>
                <input type="password" id="password" name="password" class="form-control" required autocomplete="current-password">
            </div>

            <div class="form-group" style="display: flex; align-items: center; gap: 8px;">
                <input type="checkbox" id="remember" name="remember" value="1">
                <label for="remember" style="font-size: 12px; cursor: pointer; user-select: none;">Keep me signed in on this workstation</label>
            </div>

            <button type="submit" class="btn-submit">Sign In to AURA IVF &rarr;</button>
        </form>

        @env('local')
        <div class="quick-accounts">
            <div class="quick-accounts-title">Demo accounts (local only)</div>
            <button type="button" class="quick-btn" onclick="fillLogin('admin@aura-ivf.com', 'admin123')">
                <strong>Dr. Elena Vance, MD</strong> Super Admin / Medical Director
            </button>
            <button type="button" class="quick-btn" onclick="fillLogin('embryo@aura-ivf.com', 'admin123')">
                <strong>Dr. Sarah Chen, PhD</strong> Chief Embryologist
            </button>
            <button type="button" class="quick-btn" onclick="fillLogin('obgyn@aura-ivf.com', 'admin123')">
                <strong>Dr. Rachel Morgan</strong> Consultant Obstetrician
            </button>
            <button type="button" class="quick-btn" onclick="fillLogin('nurse@aura-ivf.com', 'admin123')">
                <strong>Claire Dupont, RN</strong> Senior Clinical Nurse
            </button>
        </div>
        @endenv
    </div>

    <script>
        function fillLogin(email, pass) {
            document.getElementById('email').value = email;
            document.getElementById('password').value = pass;
        }
    </script>
</body>
</html>

