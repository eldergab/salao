<?php

namespace App\Http\Controllers;

use App\Models\Appointment;
use App\Models\Professional;
use App\Models\Service;
use App\Models\Product;
use App\Models\User;
use App\Services\BookingService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class PanelController extends Controller
{
    private function salonId(Request $request): int
    {
        return (int) $request->attributes->get('salon_id');
    }

    private function salonClients(int $salonId)
    {
        return User::whereHas('salons', function ($query) use ($salonId) {
            $query->where('salons.id', $salonId)
                ->where('salon_user.role', 'client')
                ->where('salon_user.is_active', true);
        });
    }

    public function dashboard(Request $request)
    {
        $id = $this->salonId($request);

        return view('panel.dashboard', [
            'salon' => $request->attributes->get('current_salon'),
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

    public function professionals(Request $request)
    {
        $id = $this->salonId($request);

        if ($request->isMethod('get')) {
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

        $data = $request->validate([
            'name' => 'required|string|max:150',
            'email' => 'nullable|email',
            'phone' => 'nullable|string|max:30',
        ]);

        Professional::create($data + ['salon_id' => $id]);

        return back()->with('success', 'Profissional cadastrado.');
    }

    public function services(Request $request)
    {
        $id = $this->salonId($request);

        if ($request->isMethod('get')) {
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

        $data = $request->validate([
            'name' => 'required|string|max:150',
            'duration_minutes' => 'required|integer|min:5|max:600',
            'price_cents' => 'required|integer|min:0',
        ]);

        Service::create($data + [
            'salon_id' => $id,
            'active' => true,
        ]);

        return back()->with('success', 'Serviço cadastrado.');
    }

    public function clients(Request $request)
    {
        $id = $this->salonId($request);

        if ($request->isMethod('get')) {
            return view('panel.resource', [
                'title' => 'Clientes',
                'items' => $this->salonClients($id)->paginate(25),
                'fields' => [
                    'name' => 'Nome',
                    'email' => 'E-mail',
                    'phone' => 'Telefone',
                ],
            ]);
        }

        $data = $request->validate([
            'name' => 'required|string|max:150',
            'email' => 'required|email|max:190',
        ]);

        $user = User::where('email', $data['email'])->first();

        if ($user && $user->isPlatformAdmin()) {
            return back()->withErrors([
                'email' => 'Esta conta não pode ser cadastrada como cliente.'
            ]);
        }

        if (!$user) {
            $user = User::create([
                'salon_id' => $id,
                'name' => $data['name'],
                'email' => $data['email'],
                'password' => Str::random(48),
                'role' => 'client',
                'is_active' => true,
            ]);
        }

        $membership = DB::table('salon_user')
            ->where('salon_id', $id)
            ->where('user_id', $user->id)
            ->first();

        if (!$membership) {
            DB::table('salon_user')->insert([
                'salon_id' => $id,
                'user_id' => $user->id,
                'role' => 'client',
                'is_active' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        } elseif ($membership->role !== 'client') {
            return back()->withErrors([
                'email' => 'Esta conta já possui outro perfil neste salão.'
            ]);
        }

        return back()->with('success', 'Cliente vinculado ao salão.');
    }

    public function products(Request $request)
    {
        $id = $this->salonId($request);

        if ($request->isMethod('get')) {
            return view('panel.resource', [
                'title' => 'Estoque',
                'items' => Product::where('salon_id', $id)->paginate(25),
                'fields' => [
                    'name' => 'Produto',
                    'sku' => 'SKU',
                    'quantity' => 'Quantidade',
                ],
                'formFields' => [
                    'name' => 'Produto',
                    'quantity' => 'Quantidade',
                    'minimum_quantity' => 'Estoque mínimo',
                ],
            ]);
        }

        $data = $request->validate([
            'name' => 'required|string|max:150',
            'quantity' => 'required|numeric|min:0',
            'minimum_quantity' => 'required|numeric|min:0',
        ]);

        Product::create($data + [
            'salon_id' => $id,
            'active' => true,
            'cost_cents' => 0,
        ]);

        return back()->with('success', 'Produto cadastrado com SKU automático.');
    }

    public function appointments(Request $request, BookingService $booking)
    {
        $id = $this->salonId($request);

        if ($request->isMethod('get')) {
            return view('panel.appointments', [
                'items' => Appointment::where('salon_id', $id)
                    ->with(['client', 'professional', 'service'])
                    ->latest('starts_at')
                    ->paginate(30),
                'clients' => $this->salonClients($id)->get(),
                'professionals' => Professional::where('salon_id', $id)
                    ->where('active', true)->get(),
                'services' => Service::where('salon_id', $id)
                    ->where('active', true)->get(),
            ]);
        }

        $data = $request->validate([
            'client_id' => 'required|integer',
            'professional_id' => 'required|integer',
            'service_id' => 'required|integer',
            'starts_at' => 'required|date|after:now',
            'notes' => 'nullable|string|max:1000',
        ]);

        abort_unless(
            $this->salonClients($id)->whereKey($data['client_id'])->exists(),
            404
        );

        $booking->book($id, $data, $request->header('Idempotency-Key'));

        return back()->with('success', 'Agendamento criado.');
    }

    public function appointmentStatus(Request $request, Appointment $appointment)
    {
        abort_unless(
            (int) $appointment->salon_id === $this->salonId($request),
            404
        );

        $data = $request->validate([
            'status' => 'required|in:completed,cancelled,no_show',
        ]);

        abort_unless($appointment->status === 'confirmed', 422);

        $appointment->update($data);

        return back()->with('success', 'Status atualizado.');
    }
}
