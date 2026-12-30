<?php

namespace App\Http\Controllers;

use App\Models\Salon;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;

class AuthController extends Controller
{
    public function form()
    {
        return view('auth.login');
    }

    public function registerForm()
    {
        return view('auth.register');
    }

    public function login(Request $request)
    {
        $data = $request->validate([
            'email' => 'required|email',
            'password' => 'required|string',
        ]);

        if (!Auth::attempt($data, $request->boolean('remember'))) {
            return back()->withErrors([
                'email' => 'Credenciais inválidas.',
            ]);
        }

        $request->session()->regenerate();

        $user = $request->user();

        if (!$user->is_active) {
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()->route('login')->withErrors([
                'email' => 'Esta conta está desativada.',
            ]);
        }

        if ($user->isPlatformAdmin()) {
            $request->session()->forget('current_salon_id');

            return redirect()->route('platform.dashboard');
        }

        // Proprietários entram somente por um vínculo ativo de proprietário.
        $ownerMemberships = $user->salons()
            ->wherePivot('role', 'salon_owner')
            ->wherePivot('is_active', true)
            ->where('salons.status', 'active')
            ->get();

        if ($ownerMemberships->isNotEmpty()) {
            $preferred = $ownerMemberships->firstWhere(
                'id',
                (int) $user->salon_id
            );

            $salon = $preferred ?: $ownerMemberships->first();

            $request->session()->put('current_salon_id', $salon->id);

            return redirect()->route('panel.dashboard');
        }

        // Clientes continuam usando a conta global compartilhada.
        $hasClientMembership = $user->salons()
            ->wherePivot('role', 'client')
            ->wherePivot('is_active', true)
            ->where('salons.status', 'active')
            ->exists();

        if ($hasClientMembership) {
            $request->session()->forget('current_salon_id');

            return redirect()->route('public.salons.index');
        }

        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login')->withErrors([
            'email' => 'Esta conta não possui vínculo ativo com um salão.',
        ]);
    }

    public function register(Request $request)
    {
        $data = $request->validate([
            'salon_name' => 'required|string|max:150',
            'name' => 'required|string|max:150',
            'email' => 'required|email|max:190|unique:users,email',
            'phone' => 'nullable|string|max:30',
            'password' => [
                'required',
                'confirmed',
                Password::min(12)->mixedCase()->numbers()->symbols()
            ],
        ]);

        $user = DB::transaction(function () use ($data) {
            $base = Str::slug($data['salon_name']);
            $slug = $base;
            $number = 1;

            while (Salon::where('slug', $slug)->exists()) {
                $slug = $base . '-' . $number++;
            }

            $salon = Salon::create([
                'name' => $data['salon_name'],
                'slug' => $slug,
                'email' => $data['email'],
                'phone' => $data['phone'] ?? null,
                'status' => 'active',
                'timezone' => 'America/Sao_Paulo',
            ]);

            $user = User::create([
                'salon_id' => $salon->id,
                'name' => $data['name'],
                'email' => $data['email'],
                'phone' => $data['phone'] ?? null,
                'password' => $data['password'],
                'role' => 'salon_owner',
                'is_active' => true,
            ]);

            $salon->users()->attach($user->id, [
                'role' => 'salon_owner',
                'is_active' => true,
            ]);

            return $user;
        });

        Auth::login($user);
        $request->session()->regenerate();
        $request->session()->put('current_salon_id', $user->salon_id);

        return redirect()->route('panel.dashboard');
    }

    public function logout(Request $request)
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect('/');
    }
}
