<!doctype html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title', 'SaaS +')</title>

    <style>
        body {
            font: 16px system-ui;
            margin: 0;
            background: #f2f6fc;
            color: #202b3c;
        }

        header {
            background: #123b70;
            color: white;
            padding: 18px 4%;
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 12px;
        }

        a {
            color: #1769aa;
        }

        header a {
            color: white;
            margin: 0 8px;
            text-decoration: none;
        }

        header a:hover {
            text-decoration: underline;
        }

        .wrap {
            max-width: 1100px;
            margin: 28px auto;
            padding: 0 18px;
        }

        .card {
            background: white;
            border: 1px solid #dce6f2;
            border-radius: 12px;
            padding: 20px;
            margin: 16px 0;
        }

        .grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(170px, 1fr));
            gap: 14px;
        }

        .stat {
            font-size: 28px;
            font-weight: bold;
            color: #1769aa;
        }

        input, select, textarea {
            display: block;
            width: 100%;
            padding: 10px;
            margin: 6px 0 14px;
            border: 1px solid #cbd5e1;
            border-radius: 7px;
            box-sizing: border-box;
        }

        button, .btn {
            background: #1769aa;
            color: white;
            padding: 10px 14px;
            border: 0;
            border-radius: 7px;
            text-decoration: none;
            cursor: pointer;
        }

        button:hover, .btn:hover {
            background: #10548c;
        }

        table {
            width: 100%;
            border-collapse: collapse;
        }

        td, th {
            text-align: left;
            padding: 9px;
            border-bottom: 1px solid #eee;
        }

        .success {
            background: #e5f6eb;
            padding: 12px;
        }

        .muted {
            color: #777;
        }

        nav {
            display: flex;
            align-items: center;
            flex-wrap: wrap;
            gap: 6px;
        }

        nav form {
            margin: 0;
        }

        @media (max-width: 700px) {
            header {
                flex-direction: column;
                align-items: flex-start;
            }

            nav {
                gap: 10px;
            }

            header a {
                margin: 0;
            }
        }
    </style>
</head>

<body>
    <header>
        <b>SaaS +</b>

        <nav>
            @auth
                @php
                    $user = auth()->user();
                    $currentSalonId = (int) session('current_salon_id');

                    $canAccessSalonPanel = !$user->isPlatformAdmin()
                        && $currentSalonId > 0
                        && $user->salons()
                            ->where('salons.id', $currentSalonId)
                            ->wherePivot('role', 'salon_owner')
                            ->wherePivot('is_active', true)
                            ->where('salons.status', 'active')
                            ->exists();
                @endphp

                @if($user->isPlatformAdmin())
                    <a href="{{ route('platform.dashboard') }}">Plataforma</a>
                @elseif($canAccessSalonPanel)
                    <a href="{{ route('panel.dashboard') }}">Painel</a>
                    <a href="{{ route('panel.profissionais.index') }}">Profissionais</a>
                    <a href="{{ route('panel.servicos.index') }}">Serviços</a>
                    <a href="{{ route('panel.clientes.index') }}">Clientes</a>
                    <a href="{{ route('panel.produtos.index') }}">Estoque</a>
                    <a href="{{ route('panel.agendamentos.index') }}">Agenda</a>
                    <a href="{{ route('panel.finance.index') }}">Financeiro</a>
                @else
                    <a href="{{ route('public.salons.index') }}">Salões</a>
                @endif

                <form style="display:inline" method="post" action="{{ route('logout') }}">
                    @csrf
                    <button type="submit">Sair</button>
                </form>
            @else
                <a href="{{ route('public.salons.index') }}">Salões</a>
                <a href="{{ route('login') }}">Entrar</a>
                <a href="{{ route('register') }}">Cadastrar salão</a>
            @endauth
        </nav>
    </header>

    <main class="wrap">
        @if(session('success'))
            <p class="success">{{ session('success') }}</p>
        @endif

        @if($errors->any())
            <div class="card">
                @foreach($errors->all() as $e)
                    <p style="color:#a22">{{ $e }}</p>
                @endforeach
            </div>
        @endif

        @yield('content')
    </main>
</body>
</html>
