<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>OmniDesk — Login</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=JetBrains+Mono:wght@400;500&display=swap" rel="stylesheet">
    <script>
        (function () {
            try {
                var c = document.cookie.match(/(?:^|; )omnidesk_theme=(dark|light)/);
                var t = (c && c[1]) || localStorage.getItem('omnidesk_theme') || 'light';
                if (t === 'dark') document.documentElement.classList.add('dark');
            } catch (e) {}
        })();
    </script>
    <style>
        :root {
            --bg: #FAFAFA;
            --surface: #ffffff;
            --surface-muted: rgba(255, 255, 255, 0.7);
            --input-bg: #ffffff;
            --border: rgba(228, 228, 231, 0.85);
            --border-strong: #e4e4e7;
            --border-focus: #a1a1aa;
            --ring-focus: rgba(24, 24, 27, 0.06);
            --text: #18181b;
            --text-secondary: #3f3f46;
            --text-muted: #71717a;
            --text-subtle: #a1a1aa;
            --btn-bg: #18181b;
            --btn-hover: #27272a;
            --btn-text: #ffffff;
            --alert-bg: rgba(255, 241, 242, 0.85);
            --alert-border: rgba(254, 205, 211, 0.9);
            --alert-text: #9f1239;
            --toggle-bg: rgba(255, 255, 255, 0.95);
            --toggle-hover: #f4f4f5;
            --toggle-text: #52525b;
            --toggle-text-hover: #18181b;
            color-scheme: light;
        }
        html.dark {
            --bg: #09090B;
            --surface: #18181b;
            --surface-muted: rgba(24, 24, 27, 0.7);
            --input-bg: #09090B;
            --border: #27272a;
            --border-strong: #27272a;
            --border-focus: #52525b;
            --ring-focus: rgba(244, 244, 245, 0.1);
            --text: #f4f4f5;
            --text-secondary: #d4d4d8;
            --text-muted: #a1a1aa;
            --text-subtle: #71717a;
            --btn-bg: #f4f4f5;
            --btn-hover: #e4e4e7;
            --btn-text: #18181b;
            --alert-bg: rgba(76, 5, 25, 0.5);
            --alert-border: rgba(159, 18, 57, 0.6);
            --alert-text: #fda4af;
            --toggle-bg: rgba(24, 24, 27, 0.95);
            --toggle-hover: #27272a;
            --toggle-text: #a1a1aa;
            --toggle-text-hover: #f4f4f5;
            color-scheme: dark;
        }
        * { box-sizing: border-box; margin: 0; padding: 0; }
        html {
            font-feature-settings: "cv02", "cv03", "cv04", "cv11";
            -webkit-font-smoothing: antialiased;
            -moz-osx-font-smoothing: grayscale;
        }
        body {
            font-family: "Inter", -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif;
            background: var(--bg);
            color: var(--text);
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 1.5rem;
            transition: background-color 150ms ease, color 150ms ease;
        }
        .wrapper {
            width: 100%;
            max-width: 384px;
            display: flex;
            flex-direction: column;
            gap: 1.5rem;
        }
        .header {
            display: flex;
            flex-direction: column;
            align-items: center;
            text-align: center;
        }
        .logo {
            width: 36px;
            height: 36px;
            border-radius: 6px;
            background: var(--btn-bg);
            color: var(--btn-text);
            display: flex;
            align-items: center;
            justify-content: center;
            font-weight: 600;
            font-size: 0.75rem;
            letter-spacing: -0.025em;
            margin-bottom: 0.75rem;
        }
        h1 {
            font-size: 1.125rem;
            font-weight: 600;
            letter-spacing: -0.025em;
            color: var(--text);
            line-height: 1.3;
        }
        .card {
            width: 100%;
            background: var(--surface);
            border: 1px solid var(--border);
            border-radius: 8px;
            padding: 1.5rem;
        }
        .alert {
            background: var(--alert-bg);
            border: 1px solid var(--alert-border);
            color: var(--alert-text);
            padding: 0.625rem 0.75rem;
            border-radius: 6px;
            font-size: 0.75rem;
            line-height: 1.45;
            margin-bottom: 1rem;
        }
        .field { margin-bottom: 1rem; }
        label {
            display: block;
            font-size: 0.75rem;
            color: var(--text-secondary);
            margin-bottom: 0.375rem;
            font-weight: 500;
        }
        input[type="email"], input[type="password"] {
            width: 100%;
            height: 36px;
            padding: 0 0.75rem;
            background: var(--input-bg);
            border: 1px solid var(--border-strong);
            border-radius: 6px;
            color: var(--text);
            font-family: inherit;
            font-size: 0.875rem;
            outline: none;
            transition: border-color 150ms ease, box-shadow 150ms ease;
        }
        input::placeholder { color: var(--text-subtle); }
        input:focus {
            border-color: var(--border-focus);
            box-shadow: 0 0 0 3px var(--ring-focus);
        }
        input:-webkit-autofill,
        input:-webkit-autofill:hover,
        input:-webkit-autofill:focus {
            -webkit-box-shadow: 0 0 0 1000px var(--input-bg) inset;
            -webkit-text-fill-color: var(--text);
            transition: background-color 5000s ease-in-out 0s;
        }
        button[type="submit"] {
            width: 100%;
            height: 40px;
            padding: 0 1rem;
            background: var(--btn-bg);
            color: var(--btn-text);
            border: 1px solid var(--btn-bg);
            border-radius: 6px;
            font-family: inherit;
            font-size: 0.875rem;
            font-weight: 500;
            cursor: pointer;
            margin-top: 0.25rem;
            transition: background-color 150ms ease;
        }
        button[type="submit"]:hover { background: var(--btn-hover); }
        .demo {
            border: 1px solid var(--border);
            border-radius: 8px;
            background: var(--surface-muted);
            padding: 0.875rem 1rem;
            font-size: 0.75rem;
            color: var(--text-muted);
        }
        .demo-header {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 0.5rem;
            margin-bottom: 0.5rem;
            padding-bottom: 0.5rem;
            border-bottom: 1px solid var(--border);
        }
        .demo-title {
            font-weight: 500;
            color: var(--text-secondary);
        }
        .mono {
            font-family: "JetBrains Mono", ui-monospace, SFMono-Regular, Menlo, monospace;
            font-size: 0.6875rem;
            color: var(--text-secondary);
        }
        .demo ul {
            list-style: none;
            display: flex;
            flex-direction: column;
            gap: 0.3rem;
        }
        .demo li {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 0.5rem;
        }
        .demo-role { color: var(--text-subtle); }
        .theme-toggle {
            position: fixed;
            bottom: 20px;
            right: 20px;
            z-index: 40;
            width: 36px;
            height: 36px;
            border-radius: 6px;
            border: 1px solid var(--border);
            background: var(--toggle-bg);
            color: var(--toggle-text);
            display: inline-flex;
            align-items: center;
            justify-content: center;
            cursor: pointer;
            box-shadow: 0 1px 2px rgba(0, 0, 0, 0.05);
            transition: background-color 150ms ease, color 150ms ease, border-color 150ms ease;
        }
        .theme-toggle:hover {
            background: var(--toggle-hover);
            color: var(--toggle-text-hover);
        }
        .theme-toggle .icon-sun { display: none; }
        .theme-toggle .icon-moon { display: block; }
        html.dark .theme-toggle .icon-sun { display: block; }
        html.dark .theme-toggle .icon-moon { display: none; }
    </style>
</head>
<body>
    <div class="wrapper">
        <div class="header">
            <div class="logo">OD</div>
            <h1>OmniDesk</h1>
        </div>

        <div class="card">
            @if ($errors->any())
                <div class="alert">{{ $errors->first() }}</div>
            @endif

            <form method="POST" action="{{ route('login.submit') }}">
                @csrf
                <div class="field">
                    <label for="email">E-mail corporativo</label>
                    <input id="email" type="email" name="email" value="{{ old('email', 'admin@omnidesk.local') }}" required autofocus>
                </div>

                <div class="field">
                    <label for="password">Senha</label>
                    <input id="password" type="password" name="password" value="" placeholder="Digite sua senha" required>
                </div>

                <button type="submit">Entrar com SSO</button>
            </form>
        </div>

        @if (app()->environment('local'))
            <div class="demo">
                <div class="demo-header">
                    <span class="demo-title">Contas de demonstração</span>
                    <span class="mono">OmniDesk@2026</span>
                </div>
                <ul>
                    <li>
                        <span class="demo-role">Admin</span>
                        <span class="mono">admin@omnidesk.local</span>
                    </li>
                    <li>
                        <span class="demo-role">Agente</span>
                        <span class="mono">agent@omnidesk.local</span>
                    </li>
                    <li>
                        <span class="demo-role">Usuário</span>
                        <span class="mono">user@omnidesk.local</span>
                    </li>
                </ul>
            </div>
        @endif
    </div>

    <button id="theme-toggle" type="button" class="theme-toggle" aria-label="Alternar tema" title="Alternar modo claro/escuro">
        <svg class="icon-sun" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round">
            <circle cx="12" cy="12" r="4" />
            <path d="M12 2v2" />
            <path d="M12 20v2" />
            <path d="m4.93 4.93 1.41 1.41" />
            <path d="m17.66 17.66 1.41 1.41" />
            <path d="M2 12h2" />
            <path d="M20 12h2" />
            <path d="m6.34 17.66-1.41 1.41" />
            <path d="m19.07 4.93-1.41 1.41" />
        </svg>
        <svg class="icon-moon" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round">
            <path d="M12 3a6 6 0 0 0 9 9 9 9 0 1 1-9-9Z" />
        </svg>
    </button>

    <script>
        (function () {
            var btn = document.getElementById('theme-toggle');
            if (!btn) return;
            btn.addEventListener('click', function () {
                var isDark = document.documentElement.classList.toggle('dark');
                var mode = isDark ? 'dark' : 'light';
                try {
                    localStorage.setItem('omnidesk_theme', mode);
                    document.cookie = 'omnidesk_theme=' + mode + '; path=/; max-age=31536000; SameSite=Lax';
                } catch (e) {}
            });
        })();
    </script>
</body>
</html>
