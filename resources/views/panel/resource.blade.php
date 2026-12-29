@extends('layouts.app')

@section('content')
    <h1>{{ $title }}</h1>

    <div class="card">
        <form method="post">
            @csrf

            @foreach(($formFields ?? $fields) as $field => $label)
                <label for="{{ $field }}">{{ $label }}</label>

                @if(in_array($field, ['quantity', 'minimum_quantity'], true))
                    <input
                        id="{{ $field }}"
                        type="number"
                        name="{{ $field }}"
                        min="0"
                        step="0.001"
                        value="{{ old($field) }}"
                        required
                    >
                @else
                    <input
                        id="{{ $field }}"
                        type="text"
                        name="{{ $field }}"
                        value="{{ old($field) }}"
                        required
                    >
                @endif
            @endforeach

            <button type="submit">Cadastrar</button>
        </form>
    </div>

    <div class="card">
        <table>
            <thead>
                <tr>
                    @foreach($fields as $label)
                        <th>{{ $label }}</th>
                    @endforeach
                </tr>
            </thead>

            <tbody>
                @forelse($items as $item)
                    <tr>
                        @foreach($fields as $field => $label)
                            <td>{{ data_get($item, $field) }}</td>
                        @endforeach
                    </tr>
                @empty
                    <tr>
                        <td colspan="{{ count($fields) }}">Nenhum registro cadastrado.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>

        {{ $items->links() }}
    </div>
@endsection
