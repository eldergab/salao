<?php

namespace App\Http\Controllers;

use App\Models\Appointment;
use App\Models\Professional;
use App\Models\Service;
use App\Models\Product;
use App\Models\User;
use App\Models\Salon;
use App\Services\BookingService;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class PanelController extends Controller
{
    public function dashboard(Request $r)
    {
        $id = $r->user()->salon_id;

        return view('panel.dashboard', [
            'salon' => $r->user()->salon,
            'today' => Appointment::where('salon_id', $id)
                ->whereDate('starts_at', today())
                ->with(['client', 'professional', 'service'])
                ->orderBy('starts_at')
                ->get(),
            'counts' => [
                Appointment::where('salon_id', $id)->count(),
                Professional::where('salon_id', $id)->count(),
                Service::where('salon_id', $id)->count(),
                Product::where('salon_id', $id)
                    ->whereColumn('quantity', '<=', 'minimum_quantity')
                    ->count(),
            ],
        ]);
    }

    public function professionals(Request $r)
    {
        $id = $r->user()->salon_id;

        if ($r->isMethod('get')) {
            return view('panel.resource', [
                'title' => 'Profissionais',
                'items' => Professional::where('salon_id', $id)->paginate(25),
                'fields' => [
                    'name' => 'Nome',
                    'email' => 'E-mail',
                    'phone' => 'Telefone',
                ],
            ]);
        }

        $d = $r->validate([
            'name' => 'required|string|max:150',
            'email' => 'nullable|email',
            'phone' => 'nullable|string|max:30',
        ]);

        Professional::create($d + ['salon_id' => $id]);

        return back()->with('success', 'Profissional cadastrado.');
    }

    public function services(Request $r)
    {
        $id = $r->user()->salon_id;

        if ($r->isMethod('get')) {
            return view('panel.resource', [
                'title' => 'Serviços',
                'items' => Service::where('salon_id', $id)->paginate(25),
                'fields' => [
                    'name' => 'Nome',
                    'duration_minutes' => 'Duração (min)',
                    'price_cents' => 'Preço (centavos)',
                ],
            ]);
        }

        $d = $r->validate([
            'name' => 'required|string|max:150',
            'duration_minutes' => 'required|integer|min:5|max:600',
            'price_cents' => 'required|integer|min:0',
        ]);

        Service::create($d + ['salon_id' => $id, 'active' => true]);

        return back()->with('success', 'Serviço cadastrado.');
    }

    public function clients(Request $r)
    {
        $id = $r->user()->salon_id;

        if ($r->isMethod('get')) {
            return view('panel.resource', [
                'title' => 'Clientes',
                'items' => User::where('salon_id', $id)
                    ->where('role', 'client')
                    ->paginate(25),
                'fields' => [
                    'name' => 'Nome',
                    'email' => 'E-mail',
                    'phone' => 'Telefone',
                ],
            ]);
        }

        $d = $r->validate([
            'name' => 'required|string|max:150',
            'email' => 'required|email|max:190',
        ]);

        User::firstOrCreate(
            [
                'salon_id' => $id,
                'email' => $d['email'],
                'role' => 'client',
            ],
            [
                'name' => $d['name'],
                'password' => Str::random(48),
                'is_active' => true,
            ]
        );

        return back()->with('success', 'Cliente cadastrado.');
    }

    public function products(Request $r)
    {
        $id = $r->user()->salon_id;

        if ($r->isMethod('get')) {
            return view('panel.resource', [
                'title' => 'Estoque',
                'items' => Product::where('salon_id', $id)->paginate(25),

                // Colunas exibidas na lista, incluindo o SKU gerado.
                'fields' => [
                    'name' => 'Produto',
                    'sku' => 'SKU',
                    'quantity' => 'Quantidade',
                ],

                // Campos do formulário: SKU não é solicitado ao usuário.
                'formFields' => [
                    'name' => 'Produto',
                    'quantity' => 'Quantidade',
                    'minimum_quantity' => 'Estoque mínimo',
                ],
            ]);
        }

        $d = $r->validate([
            'name' => 'required|string|max:150',
            'quantity' => 'required|numeric|min:0',
            'minimum_quantity' => 'required|numeric|min:0',
        ]);

        // O model gera o SKU automaticamente após a criação.
        Product::create($d + [
            'salon_id' => $id,
            'active' => true,
            'cost_cents' => 0,
        ]);

        return back()->with('success', 'Produto cadastrado com SKU automático.');
    }

    public function appointments(Request $r, BookingService $b)
    {
        $id = $r->user()->salon_id;

        if ($r->isMethod('get')) {
            return view('panel.appointments', [
                'items' => Appointment::where('salon_id', $id)
                    ->with(['client', 'professional', 'service'])
                    ->latest('starts_at')
                    ->paginate(30),
                'clients' => User::where('salon_id', $id)
                    ->where('role', 'client')
                    ->get(),
                'professionals' => Professional::where('salon_id', $id)
                    ->where('active', true)
                    ->get(),
                'services' => Service::where('salon_id', $id)
                    ->where('active', true)
                    ->get(),
            ]);
        }

        $d = $r->validate([
            'client_id' => 'required|integer',
            'professional_id' => 'required|integer',
            'service_id' => 'required|integer',
            'starts_at' => 'required|date|after:now',
            'notes' => 'nullable|string|max:1000',
        ]);

        abort_unless(
            User::where('salon_id', $id)
                ->where('role', 'client')
                ->whereKey($d['client_id'])
                ->exists(),
            404
        );

        $b->book($id, $d, $r->header('Idempotency-Key'));

        return back()->with('success', 'Agendamento criado.');
    }

    public function appointmentStatus(Request $r, Appointment $appointment)
    {
        abort_unless($appointment->salon_id === $r->user()->salon_id, 404);

        $d = $r->validate([
            'status' => 'required|in:completed,cancelled,no_show',
        ]);

        abort_unless($appointment->status === 'confirmed', 422);

        $appointment->update($d);

        return back()->with('success', 'Status atualizado.');
    }
}
