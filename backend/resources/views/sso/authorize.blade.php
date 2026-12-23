<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Autorizar Aplicação — OmniDesk</title>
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
            --surface-subtle: #fafafa;
            --border: rgba(228, 228, 231, 0.85);
            --border-strong: #e4e4e7;
            --text: #18181b;
            --text-secondary: #3f3f46;
            --text-muted: #52525b;
            --btn-bg: #18181b;
            --btn-hover: #27272a;
            --btn-text: #ffffff;
            --deny-bg: #ffffff;
            --deny-hover: #f4f4f5;
            --toggle-bg: rgba(255, 255, 255, 0.95);
            --toggle-hover: #f4f4f5;
            --toggle-text: #52525b;
            --toggle-text-hover: #18181b;
            color-scheme: light;
        }
        html.dark {
            --bg: #09090B;
            --surface: #18181b;
            --surface-subtle: #09090B;
            --border: #27272a;
            --border-strong: #27272a;
            --text: #f4f4f5;
            --text-secondary: #d4d4d8;
            --text-muted: #a1a1aa;
            --btn-bg: #f4f4f5;
            --btn-hover: #e4e4e7;
            --btn-text: #18181b;
            --deny-bg: #18181b;
            --deny-hover: #27272a;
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
            max-width: 420px;
            display: flex;
            flex-direction: column;
            gap: 1.25rem;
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
        }
        .card {
            width: 100%;
            background: var(--surface);
            border: 1px solid var(--border);
            border-radius: 8px;
            padding: 1.5rem;
        }
        p {
            color: var(--text-muted);
            font-size: 0.8125rem;
            line-height: 1.5;
            margin-bottom: 1.25rem;
        }
        p strong {
            color: var(--text);
            font-weight: 500;
        }
        ul {
            list-style: none;
            margin-bottom: 1.5rem;
            border: 1px solid var(--border);
            border-radius: 6px;
            background: var(--surface-subtle);
            overflow: hidden;
        }
        li {
            padding: 0.625rem 0.75rem;
            font-size: 0.75rem;
            color: var(--text-muted);
            display: flex;
            flex-direction: column;
            gap: 0.125rem;
        }
        li + li {
            border-top: 1px solid var(--border);
        }
        .scope-id {
            font-family: "JetBrains Mono", ui-monospace, SFMono-Regular, Menlo, monospace;
            font-size: 0.75rem;
            font-weight: 500;
            color: var(--text);
        }
        .actions {
            display: flex;
            gap: 0.5rem;
        }
        .actions button {
            width: 100%;
            height: 38px;
            padding: 0 1rem;
            border-radius: 6px;
            font-family: inherit;
            font-size: 0.8125rem;
            font-weight: 500;
            cursor: pointer;
            transition: background-color 150ms ease, border-color 150ms ease;
        }
        .approve {
            background: var(--btn-bg);
            color: var(--btn-text);
            border: 1px solid var(--btn-bg);
        }
        .approve:hover { background: var(--btn-hover); }
        .deny {
            background: var(--deny-bg);
            color: var(--text-secondary);
            border: 1px solid var(--border-strong);
        }
        .deny:hover {
            background: var(--deny-hover);
            color: var(--text);
        }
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
            <h1>Autorizar {{ $client->name }}</h1>
        </div>

        <div class="card">
            <p>A aplicação está solicitando permissão para acessar sua conta <strong>{{ $user->email }}</strong>:</p>

            @if (count($scopes) > 0)
                <ul>
                    @foreach ($scopes as $scope)
                        <li>
                            <span class="scope-id">{{ $scope->id }}</span>
                            <span>{{ $scope->description }}</span>
                        </li>
                    @endforeach
                </ul>
            @endif

            <div class="actions">
                <form method="POST" action="{{ route('passport.authorizations.deny') }}" style="flex:1">
                    @csrf
                    @method('DELETE')
                    <input type="hidden" name="state" value="{{ $request->state }}">
                    <input type="hidden" name="client_id" value="{{ $client->getKey() }}">
                    <input type="hidden" name="auth_token" value="{{ $authToken }}">
                    <button type="submit" class="deny">Recusar</button>
                </form>

                <form method="POST" action="{{ route('passport.authorizations.approve') }}" style="flex:1">
                    @csrf
                    <input type="hidden" name="state" value="{{ $request->state }}">
                    <input type="hidden" name="client_id" value="{{ $client->getKey() }}">
                    <input type="hidden" name="auth_token" value="{{ $authToken }}">
                    <button type="submit" class="approve">Autorizar</button>
                </form>
            </div>
        </div>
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
