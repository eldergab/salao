@extends('layouts.app')

@section('title', 'SaaS + | Gestão e descoberta de salões')

@section('content')
<section class="card">
    <h1>Gestão inteligente para salões de beleza</h1>

    <p>
        Agenda, equipe, clientes e estoque em um ambiente
        separado para cada salão.
    </p>

    <p>
        <a class="btn" href="{{ route('public.salons.index') }}">
            Encontrar um salão
        </a>

        <a class="btn" href="{{ route('register') }}">
            Cadastrar meu salão
        </a>

        <a class="btn" href="{{ route('login') }}">
            Entrar
        </a>
    </p>
</section>
@endsection
