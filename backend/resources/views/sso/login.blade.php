<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>OmniDesk SSO — Autenticação Corporativa</title>
    <style>
        * { box-sizing: border-box; margin: 0; padding: 0; }
        body {
            font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, Inter, sans-serif;
            background: linear-gradient(135deg, #0f172a 0%, #1e293b 50%, #0f172a 100%);
            color: #f8fafc;
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 1.5rem;
        }
        .card {
            width: 100%;
            max-width: 420px;
            background: #1e293b;
            border: 1px solid #334155;
            border-radius: 16px;
            padding: 2rem;
            box-shadow: 0 25px 50px -12px rgba(0, 0, 0, 0.5);
        }
        .brand {
            display: flex;
            align-items: center;
            gap: 0.75rem;
            margin-bottom: 1.5rem;
        }
        .logo {
            width: 40px;
            height: 40px;
            border-radius: 10px;
            background: linear-gradient(135deg, #3b82f6, #6366f1);
            display: flex;
            align-items: center;
            justify-content: center;
            font-weight: 800;
            font-size: 1.1rem;
        }
        h1 { font-size: 1.25rem; font-weight: 700; }
        .subtitle { color: #94a3b8; font-size: 0.875rem; margin-top: 0.2rem; }
        .badge {
            display: inline-block;
            background: rgba(59, 130, 246, 0.15);
            color: #93c5fd;
            border: 1px solid rgba(59, 130, 246, 0.3);
            font-size: 0.75rem;
            padding: 0.25rem 0.6rem;
            border-radius: 999px;
            margin-bottom: 1.25rem;
        }
        .alert {
            background: rgba(239, 68, 68, 0.15);
            border: 1px solid rgba(239, 68, 68, 0.4);
            color: #fca5a5;
            padding: 0.75rem 1rem;
            border-radius: 8px;
            font-size: 0.875rem;
            margin-bottom: 1rem;
        }
        .field { margin-bottom: 1rem; }
        label { display: block; font-size: 0.85rem; color: #cbd5e1; margin-bottom: 0.4rem; font-weight: 500; }
        input[type="email"], input[type="password"] {
            width: 100%;
            padding: 0.7rem 0.9rem;
            background: #0f172a;
            border: 1px solid #334155;
            border-radius: 8px;
            color: #f8fafc;
            font-size: 0.95rem;
            outline: none;
        }
        input:focus { border-color: #3b82f6; box-shadow: 0 0 0 3px rgba(59, 130, 246, 0.2); }
        button {
            width: 100%;
            padding: 0.78rem;
            background: linear-gradient(135deg, #2563eb, #4f46e5);
            color: #fff;
            border: none;
            border-radius: 8px;
            font-size: 0.95rem;
            font-weight: 600;
            cursor: pointer;
            margin-top: 0.5rem;
        }
        button:hover { opacity: 0.95; }
        .demo {
            margin-top: 1.5rem;
            padding-top: 1rem;
            border-top: 1px solid #334155;
            font-size: 0.8rem;
            color: #94a3b8;
        }
        .demo code { color: #e2e8f0; background: #0f172a; padding: 0.1rem 0.35rem; border-radius: 4px; }
        .demo ul { list-style: none; margin-top: 0.5rem; display: grid; gap: 0.35rem; }
    </style>
</head>
<body>
    <div class="card">
        <div class="brand">
            <div class="logo">OD</div>
            <div>
                <h1>OmniDesk Identity</h1>
                <p class="subtitle">Single Sign-On Corporativo</p>
            </div>
        </div>

        <span class="badge">OAuth 2.1 + PKCE (S256) • OpenID Connect</span>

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

        @if (app()->environment('local'))
            <div class="demo">
                <strong>Contas de demonstração</strong> (senha: <code>OmniDesk@2026</code>)
                <ul>
                    <li>Admin: <code>admin@omnidesk.local</code></li>
                    <li>Agente: <code>agent@omnidesk.local</code></li>
                    <li>Usuário: <code>user@omnidesk.local</code></li>
                </ul>
            </div>
        @endif
    </div>
</body>
</html>
