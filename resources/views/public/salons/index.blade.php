@extends('layouts.app')

@section('title', 'Encontrar salões')

@section('content')
<section class="card">
    <h1>Encontre seu salão</h1>
    <p class="muted">Pesquise pelo nome do salão ou pelo serviço desejado.</p>

    <form method="GET" action="{{ route('public.salons.index') }}">
        <label for="busca">Salão ou serviço</label>
        <input id="busca" type="search" name="busca"
               value="{{ $term }}"
               placeholder="Ex.: Studio Bella, corte, manicure...">
        <button type="submit">Pesquisar</button>

        @if($term !== '')
            <a class="btn" href="{{ route('public.salons.index') }}">Limpar</a>
        @endif
    </form>
</section>

@if($salons->count())
    <div class="grid">
        @foreach($salons as $salon)
            <article class="card">
                <h2>{{ $salon->name }}</h2>

                @if($salon->address)
                    <p class="muted">{{ $salon->address }}</p>
                @endif

                <p>{{ $salon->active_services_count }} serviço(s) disponível(is)</p>

                <a class="btn"
                   href="{{ route('public.salons.show', $salon->slug) }}">
                    Ver salão
                </a>
            </article>
        @endforeach
    </div>

    <div class="card">
        {{ $salons->links() }}
    </div>
@else
    <section class="card">
        <h2>Nenhum salão encontrado</h2>
        <p class="muted">Tente pesquisar por outro nome ou serviço.</p>
    </section>
@endif
@endsection
