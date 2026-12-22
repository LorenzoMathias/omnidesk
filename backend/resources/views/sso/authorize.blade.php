<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Autorizar Aplicação — OmniDesk SSO</title>
    <style>
        * { box-sizing: border-box; margin: 0; padding: 0; }
        body {
            font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, Inter, sans-serif;
            background: #0f172a;
            color: #f8fafc;
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 1.5rem;
        }
        .card {
            width: 100%;
            max-width: 440px;
            background: #1e293b;
            border: 1px solid #334155;
            border-radius: 16px;
            padding: 2rem;
        }
        h1 { font-size: 1.2rem; margin-bottom: 0.5rem; }
        p { color: #94a3b8; font-size: 0.9rem; margin-bottom: 1.25rem; }
        ul { margin: 0 0 1.5rem 1.25rem; color: #e2e8f0; font-size: 0.88rem; display: grid; gap: 0.4rem; }
        .actions { display: flex; gap: 0.75rem; }
        button {
            flex: 1;
            padding: 0.7rem 1rem;
            border: none;
            border-radius: 8px;
            font-weight: 600;
            cursor: pointer;
        }
        .approve { background: #2563eb; color: #fff; }
        .deny { background: #334155; color: #e2e8f0; }
    </style>
</head>
<body>
    <div class="card">
        <h1>Autorizar {{ $client->name }}</h1>
        <p>A aplicação está solicitando permissão para acessar sua conta <strong>{{ $user->email }}</strong>:</p>

        @if (count($scopes) > 0)
            <ul>
                @foreach ($scopes as $scope)
                    <li><strong>{{ $scope->id }}</strong> — {{ $scope->description }}</li>
                @endforeach
            </ul>
        @endif

        <div class="actions">
            <form method="POST" action="{{ route('passport.authorizations.approve') }}" style="flex:1">
                @csrf
                <input type="hidden" name="state" value="{{ $request->state }}">
                <input type="hidden" name="client_id" value="{{ $client->getKey() }}">
                <input type="hidden" name="auth_token" value="{{ $authToken }}">
                <button type="submit" class="approve">Autorizar</button>
            </form>

            <form method="POST" action="{{ route('passport.authorizations.deny') }}" style="flex:1">
                @csrf
                @method('DELETE')
                <input type="hidden" name="state" value="{{ $request->state }}">
                <input type="hidden" name="client_id" value="{{ $client->getKey() }}">
                <input type="hidden" name="auth_token" value="{{ $authToken }}">
                <button type="submit" class="deny">Recusar</button>
            </form>
        </div>
    </div>
</body>
</html>
