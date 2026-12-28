<?php

namespace App\Http\Controllers\Api\V1\Shop;

use App\Http\Controllers\Controller;
use App\Models\Merchant;
use App\Models\MerchantProduct;
use App\Models\ShopOrder;
use App\Services\PixService;
use App\Services\ShopService;
use DomainException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** "Seus preços": o cliente (versão A) escolhe a loja, monta o carrinho e paga o PIX do comércio. */
class ShopController extends Controller
{
    public function __construct(private readonly ShopService $shop, private readonly PixService $pix)
    {
    }

    private function vitrine(Merchant $m): void
    {
        abort_unless($m->status === 'ativo' && $m->pix_key, 404);
    }

    public function merchants(Request $request): JsonResponse
    {
        $v = $request->validate([
            'lat' => ['nullable', 'numeric', 'between:-90,90'], 'lng' => ['nullable', 'numeric', 'between:-180,180'],
            'q' => ['nullable', 'string', 'max:80'],
        ]);
        $q = trim((string) ($v['q'] ?? ''));

        $list = Merchant::where('status', 'ativo')->whereNotNull('pix_key')
            ->whereHas('products', fn ($w) => $w->where('active', true))
            ->when($q !== '', fn ($w) => $w->where(function ($x) use ($q) {
                $x->whereRaw('LOWER(name) LIKE ?', ['%' . mb_strtolower($q) . '%'])
                    ->orWhereRaw('LOWER(category) LIKE ?', ['%' . mb_strtolower($q) . '%']);
            }))
            ->limit(300)->get();

        $hasPos = isset($v['lat'], $v['lng']);
        $out = $list->map(function (Merchant $m) use ($v, $hasPos) {
            return [
                'id' => $m->id, 'name' => $m->name, 'category' => $m->category, 'address' => $m->address, 'delivers' => $m->delivers,
                'distance_km' => ($hasPos && $m->lat !== null) ? round($this->haversine((float) $v['lat'], (float) $v['lng'], $m->lat, $m->lng), 1) : null,
            ];
        });

        $out = $hasPos ? $out->sortBy(fn ($m) => $m['distance_km'] ?? 9999) : $out->sortBy('name');

        return response()->json($out->values()->take(60));
    }

    public function products(Request $request, Merchant $merchant): JsonResponse
    {
        $this->vitrine($merchant);
        $q = trim((string) $request->query('q'));

        $list = MerchantProduct::with('catalogProduct')->where('merchant_id', $merchant->id)->where('active', true)
            ->when($q !== '', fn ($w) => $w->where(function ($x) use ($q) {
                $x->whereRaw('LOWER(name) LIKE ?', ['%' . mb_strtolower($q) . '%'])
                    ->orWhere('gtin', 'like', $q . '%')->orWhere('sku', 'like', $q . '%');
            }))
            ->orderBy('name')->paginate(30);

        return response()->json([
            'merchant' => ['id' => $merchant->id, 'name' => $merchant->name, 'address' => $merchant->address, 'delivers' => $merchant->delivers],
            'data' => $list->getCollection()->map(fn ($p) => [
                'id' => $p->id, 'name' => $p->name, 'description' => $p->description, 'unit' => $p->unit, 'price' => $p->price,
                'image_url' => $p->effectiveImage(), 'available' => $p->stock === null || $p->stock > 0,
            ])->values(),
            'page' => $list->currentPage(), 'last_page' => $list->lastPage(),
        ]);
    }

    public function quote(Request $request, Merchant $merchant): JsonResponse
    {
        $this->vitrine($merchant);
        $v = $request->validate(['lat' => ['required', 'numeric', 'between:-90,90'], 'lng' => ['required', 'numeric', 'between:-180,180']]);

        try {
            return response()->json($this->shop->quoteDelivery($merchant, (float) $v['lat'], (float) $v['lng']));
        } catch (DomainException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }
    }

    public function store(Request $request): JsonResponse
    {
        $user = $request->user();
        $v = $request->validate([
            'merchant_id' => ['required', 'integer'],
            'items' => ['required', 'array', 'min:1', 'max:100'],
            'items.*.product_id' => ['required', 'integer'],
            'items.*.qty' => ['required', 'numeric', 'gt:0'],
            'notes' => ['nullable', 'string', 'max:500'],
            'delivery' => ['nullable', 'array'],
            'delivery.address' => ['required_with:delivery', 'string', 'max:500'],
            'delivery.lat' => ['required_with:delivery', 'numeric', 'between:-90,90'],
            'delivery.lng' => ['required_with:delivery', 'numeric', 'between:-180,180'],
            'delivery.recipient_name' => ['nullable', 'string', 'max:120'],
            'delivery.recipient_phone' => ['nullable', 'string', 'max:30'],
        ]);

        $m = Merchant::findOrFail($v['merchant_id']);
        $this->vitrine($m);

        ShopService::expireStale();
        if (ShopOrder::where('client_id', $user->id)->where('status', 'aguardando_pagamento')->count() >= 3) {
            return response()->json(['message' => 'Você já tem 3 pedidos aguardando pagamento. Pague ou cancele algum antes de fazer outro.'], 422);
        }
        if (!empty($v['delivery']) && empty($v['delivery']['recipient_phone']) && empty($user->phone)) {
            return response()->json(['message' => 'Informe um telefone para receber o código de confirmação da entrega.'], 422);
        }

        try {
            $order = $this->shop->createOrder($m, $v + [
                'payment_method' => 'pix', 'customer_name' => $user->name, 'customer_phone' => $user->phone,
            ], 'app', $user);
        } catch (DomainException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json($this->present($order, $m), 201);
    }

    public function index(Request $request): JsonResponse
    {
        ShopService::expireStale();

        $list = ShopOrder::where('client_id', $request->user()->id)->with(['items', 'merchant'])->orderByDesc('id')->limit(40)->get();

        return response()->json($list->map(fn ($o) => $this->present($o, $o->merchant, false))->values());
    }

    public function show(Request $request, ShopOrder $order): JsonResponse
    {
        $this->mine($request, $order);
        ShopService::expireStale();
        $order->refresh()->load(['items', 'merchant']);

        return response()->json($this->present($order, $order->merchant));
    }

    /** "Já paguei": só avisa o comércio; quem libera a entrega é o comerciante. */
    public function informed(Request $request, ShopOrder $order): JsonResponse
    {
        $this->mine($request, $order);

        if ($order->status === 'aguardando_pagamento' && !$order->informed_paid_at) {
            $order->update(['informed_paid_at' => now()]);
        }

        return response()->json(['ok' => true]);
    }

    public function cancel(Request $request, ShopOrder $order): JsonResponse
    {
        $this->mine($request, $order);

        if ($order->status !== 'aguardando_pagamento') {
            return response()->json(['message' => 'Só dá para cancelar pedidos ainda não pagos. Fale com a loja.'], 422);
        }

        try {
            $o = $this->shop->cancel($order);
        } catch (DomainException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json($this->present($o->load('merchant'), $o->merchant, false));
    }

    // ------------------------------------------------------------------

    private function mine(Request $r, ShopOrder $o): void
    {
        abort_unless($o->client_id === $r->user()->id, 404);
    }

    private function present(ShopOrder $o, Merchant $m, bool $detail = true): array
    {
        $o->loadMissing('items', 'code');
        $req = $o->deliveryRequests()->latest('id')->first();

        $out = [
            'id' => $o->id, 'number' => $o->number, 'status' => $o->status, 'created_at' => $o->created_at?->toIso8601String(),
            'paid_at' => $o->paid_at?->toIso8601String(), 'expires_at' => $o->expires_at?->toIso8601String(),
            'merchant' => ['id' => $m->id, 'name' => $m->name, 'address' => $m->address, 'document' => $m->document, 'phone' => $m->whatsapp ?: $m->phone],
            'items' => $o->items->map(fn ($i) => ['name' => $i->name, 'unit' => $i->unit, 'qty' => $i->qty, 'price' => $i->price, 'total' => $i->total])->values(),
            'total' => $o->total,                       // PIX para o comércio
            'delivery_mode' => $o->delivery_mode, 'delivery_fee' => $o->delivery_fee, // pago direto ao motoboy
            'grand_total' => round($o->total + $o->delivery_fee, 2),
            'delivery_address' => $o->delivery_address, 'recipient_name' => $o->recipient_name,
            'delivery_status' => $req?->status, 'informed_paid' => (bool) $o->informed_paid_at,
        ];

        if (!$detail) {
            return $out;
        }

        if ($o->status === 'aguardando_pagamento' && (!$o->expires_at || $o->expires_at->isFuture())) {
            $out['pix_payload'] = $this->pix->payload($m->pix_key, (float) $o->total, $m->name, 'BRASIL', 'S' . $o->id . 'M' . $m->id);
        }

        if ($o->delivery_mode === 'entrega' && $o->code && !$o->code->verified_at && in_array($o->status, ['pago', 'em_preparo', 'pronto'], true)) {
            $out['delivery_code'] = $o->code->code;
            $own = preg_replace('/\D+/', '', (string) request()->user()->phone);
            $rec = preg_replace('/\D+/', '', (string) $o->recipient_phone);
            if ($rec !== '' && $rec !== $own) {
                $d = (!(str_starts_with($rec, '55') && strlen($rec) >= 12) && in_array(strlen($rec), [10, 11], true)) ? '55' . $rec : $rec;
                $out['recipient_wa_link'] = 'https://wa.me/' . $d . '?text=' . rawurlencode(
                    'Olá! Há uma entrega para você a caminho (pedido nº ' . $o->number . ' da ' . $m->name . ').'
                    . "\nCódigo de confirmação: {$o->code->code}\nInforme este código ao motoboy somente na hora de receber."
                );
            }
        }

        return $out;
    }

    private function haversine(float $lat1, float $lng1, float $lat2, float $lng2): float
    {
        $r = 6371.0;
        $dLat = deg2rad($lat2 - $lat1);
        $dLng = deg2rad($lng2 - $lng1);
        $a = sin($dLat / 2) ** 2 + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin($dLng / 2) ** 2;

        return 2 * $r * asin(min(1, sqrt($a)));
    }
}
