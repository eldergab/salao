<?php

namespace App\Http\Controllers;

use App\Models\Salon;
use Illuminate\Http\Request;
use Illuminate\View\View;

class PublicSalonController extends Controller
{
    public function index(Request $request): View
    {
        $term = trim((string) $request->query('busca', ''));

        $salons = Salon::query()
            ->where('status', 'active')
            ->when($term !== '', function ($query) use ($term) {
                $query->where(function ($search) use ($term) {
                    $search->where('name', 'like', "%{$term}%")
                        ->orWhereHas('services', function ($services) use ($term) {
                            $services->where('active', true)
                                ->where('name', 'like', "%{$term}%");
                        });
                });
            })
            ->withCount([
                'services as active_services_count' =>
                    fn ($query) => $query->where('active', true),
            ])
            ->orderBy('name')
            ->paginate(12)
            ->withQueryString();

        return view('public.salons.index', compact('salons', 'term'));
    }

    public function show(string $slug): View
    {
        $salon = Salon::query()
            ->where('status', 'active')
            ->where('slug', $slug)
            ->with([
                'services' => fn ($query) =>
                    $query->where('active', true)->orderBy('name'),
                'professionals' => fn ($query) =>
                    $query->where('active', true)->orderBy('name'),
            ])
            ->firstOrFail();

        return view('public.salons.show', compact('salon'));
    }
}
