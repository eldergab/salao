<?php

namespace App\Http\Middleware;

use App\Models\Salon;
use Closure;
use Illuminate\Http\Request;

class SalonAccess
{
    public function handle(Request $request, Closure $next)
    {
        $user = $request->user();

        abort_unless($user && $user->is_active, 403);

        $salonId = (int) (
            $request->session()->get('current_salon_id')
            ?: $user->salon_id
        );

        abort_unless($salonId > 0, 403);

        $salon = Salon::find($salonId);

        abort_unless(
            $salon &&
            $salon->status === 'active' &&
            $user->hasActiveSalonMembership($salonId),
            403
        );

        $request->attributes->set('salon_id', $salonId);
        $request->attributes->set('current_salon', $salon);

        return $next($request);
    }
}
