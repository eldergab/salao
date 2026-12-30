@extends('layouts.app')

@section('title', $salon->name)

@section('content')
<p>
    <a href="{{ route('public.salons.index') }}">
        ← Voltar para os salões
    </a>
</p>

<section class="card">
    <h1>{{ $salon->name }}</h1>

    @if($salon->address)
        <p>{{ $salon->address }}</p>
    @endif

    @if($salon->phone)
        <p>
            Telefone:
            <a href="tel:{{ preg_replace('/[^0-9+]/', '', $salon->phone) }}">
                {{ $salon->phone }}
            </a>
        </p>

        <p>
            <a class="btn" target="_blank" rel="noopener"
               href="https://wa.me/{{ preg_replace('/[^0-9]/', '', $salon->phone) }}">
                Conversar pelo WhatsApp
            </a>
        </p>
    @endif

    @if($salon->email)
        <p>
            E-mail:
            <a href="mailto:{{ $salon->email }}">{{ $salon->email }}</a>
        </p>
    @endif
</section>

<section class="card">
    <h2>Serviços e preços</h2>

    @forelse($salon->services as $service)
        <div style="padding:12px 0;border-bottom:1px solid #eee">
            <strong>{{ $service->name }}</strong>

            @if($service->description)
                <p>{{ $service->description }}</p>
            @endif

            <p class="muted">
                @if($service->duration_minutes)
                    {{ $service->duration_minutes }} minutos ·
                @endif
                R$ {{ $service->price }}
            </p>
        </div>
    @empty
        <p class="muted">Este salão ainda não publicou serviços.</p>
    @endforelse
</section>

<section class="card">
    <h2>Profissionais</h2>

    @forelse($salon->professionals as $professional)
        <div style="padding:12px 0;border-bottom:1px solid #eee">
            <strong>{{ $professional->name }}</strong>

            @if($professional->specialties)
                <p class="muted">
                    {{ implode(', ', $professional->specialties) }}
                </p>
            @endif
        </div>
    @empty
        <p class="muted">Nenhum profissional disponível para exibição.</p>
    @endforelse
</section>
@endsection
