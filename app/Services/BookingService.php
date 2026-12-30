<?php

namespace App\Services;

use App\Models\Appointment;
use App\Models\Professional;
use App\Models\Service;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class BookingService
{
    public function book(
        int $salonId,
        array $d,
        ?string $key
    ): Appointment {
        return DB::transaction(function () use ($salonId, $d, $key) {

            // Mantém a proteção contra agendamentos duplicados.
            if ($key) {
                $old = Appointment::where('salon_id', $salonId)
                    ->where('idempotency_key', $key)
                    ->first();

                if ($old) {
                    return $old;
                }
            }

            // O cliente precisa ter vínculo ativo com este salão.
            $validClient = User::query()
                ->whereKey($d['client_id'])
                ->where('is_active', true)
                ->whereHas('salons', function ($query) use ($salonId) {
                    $query->where('salons.id', $salonId)
                        ->where('salon_user.role', 'client')
                        ->where('salon_user.is_active', true)
                        ->where('salons.status', 'active');
                })
                ->exists();

            if (!$validClient) {
                throw ValidationException::withMessages([
                    'client_id' => 'O cliente não possui vínculo ativo com este salão.',
                ]);
            }

            $pro = Professional::where('salon_id', $salonId)
                ->where('active', true)
                ->lockForUpdate()
                ->findOrFail($d['professional_id']);

            $svc = Service::where('salon_id', $salonId)
                ->where('active', true)
                ->findOrFail($d['service_id']);

            $start = \Illuminate\Support\Carbon::parse($d['starts_at']);
            $end = $start->copy()->addMinutes($svc->duration_minutes);

            if ($start->isPast()) {
                throw ValidationException::withMessages([
                    'starts_at' => 'Informe um horário futuro.',
                ]);
            }

            $busy = Appointment::where('salon_id', $salonId)
                ->where('professional_id', $pro->id)
                ->whereIn('status', ['pending', 'confirmed'])
                ->where('starts_at', '<', $end)
                ->where('ends_at', '>', $start)
                ->exists();

            if ($busy) {
                throw ValidationException::withMessages([
                    'starts_at' => 'Horário indisponível para este profissional.',
                ]);
            }

            return Appointment::create([
                'salon_id' => $salonId,
                'client_id' => $d['client_id'],
                'professional_id' => $pro->id,
                'service_id' => $svc->id,
                'starts_at' => $start,
                'ends_at' => $end,
                'status' => 'confirmed',
                'price_cents' => $svc->price_cents,
                'notes' => $d['notes'] ?? null,
                'idempotency_key' => $key,
            ]);
        }, 3);
    }
}
