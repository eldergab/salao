<?php

namespace App\Services;

use App\Models\CatalogProduct;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Catálogo mestre por código de barras: o comerciante bipa e o nome, a marca e a foto já vêm preenchidos.
 * Cada produto que um comerciante cadastra com GTIN alimenta o catálogo para os próximos.
 */
class CatalogService
{
    public static function digits(?string $code): string
    {
        return preg_replace('/\D+/', '', (string) $code);
    }

    /** GTIN-8/12/13/14 com dígito verificador correto. Códigos internos (balança, etiqueta própria) não passam. */
    public static function isValid(string $g): bool
    {
        $n = strlen($g);
        if (!in_array($n, [8, 12, 13, 14], true)) {
            return false;
        }
        $sum = 0;
        for ($i = 0; $i < $n - 1; $i++) {
            $sum += (int) $g[$n - 2 - $i] * ($i % 2 === 0 ? 3 : 1);
        }

        return ((10 - $sum % 10) % 10) === (int) $g[$n - 1];
    }

    /** UPC-A (12), EAN-13 e GTIN-14 do mesmo produto só diferem por zeros à esquerda. */
    public static function variants(string $g): array
    {
        $stripped = ltrim($g, '0');
        if ($stripped === '') {
            return [$g];
        }
        $out = [$g];
        foreach ([8, 12, 13, 14] as $len) {
            if (strlen($stripped) <= $len) {
                $out[] = str_pad($stripped, $len, '0', STR_PAD_LEFT);
            }
        }

        return array_values(array_unique($out));
    }

    public function find(string $g): ?CatalogProduct
    {
        return CatalogProduct::whereIn('gtin', self::variants($g))->first();
    }

    /** @return array<string, mixed>|null */
    public function lookup(string $code, bool $external = true): ?array
    {
        $g = self::digits($code);
        if (strlen($g) < 8) {
            return null;
        }
        if ($hit = $this->find($g)) {
            return $hit->toApi();
        }
        if (!$external || !self::isValid($g)) {
            return null;
        }

        $miss = 'catalog_miss:' . $g;
        if (Cache::has($miss)) {
            return null;
        }

        $data = $this->fetchCosmos($g) ?? $this->fetchOpenFoodFacts($g);
        if (!$data) {
            Cache::put($miss, 1, now()->addHours(12));

            return null;
        }

        $p = CatalogProduct::firstOrCreate(['gtin' => $g], $data);

        return $p->toApi();
    }

    /** Guarda no catálogo o que o comerciante cadastrou (só preenche o que ainda não existe). */
    public function remember(?string $gtin, ?string $name, ?string $category = null, ?string $image = null): void
    {
        $this->ensure($gtin, $name, $category, $image);
    }

    /**
     * Garante que o produto existe no catálogo central e devolve o registro (cria se faltar).
     * É este catálogo — não cada loja — que guarda nome e foto, para não pesar o servidor
     * com a mesma imagem repetida em cada comércio.
     */
    public function ensure(?string $gtin, ?string $name, ?string $category = null, ?string $image = null): ?CatalogProduct
    {
        $g = self::digits($gtin);
        if (!self::isValid($g)) {
            return null;
        }

        $p = $this->find($g);
        if (!$p) {
            if (!$name) {
                return null; // sem nome e sem achar no catálogo: nada a criar ainda
            }

            return CatalogProduct::create([
                'gtin' => $g, 'name' => mb_substr(trim($name), 0, 200),
                'category' => $category, 'image_url' => $image, 'source' => 'merchant',
            ]);
        }

        $fill = [];
        if (!$p->image_url && $image) {
            $fill['image_url'] = $image;
        }
        if (!$p->category && $category) {
            $fill['category'] = $category;
        }
        if ($fill) {
            $p->update($fill);
        }

        return $p;
    }

    /** Busca por nome/marca no catálogo central, para o comerciante escolher um produto já cadastrado. */
    public function search(string $q, int $limit = 20): \Illuminate\Support\Collection
    {
        $q = trim($q);
        if (mb_strlen($q) < 2) {
            return collect();
        }
        $like = '%' . mb_strtolower($q) . '%';

        return CatalogProduct::where(function ($w) use ($like, $q) {
            $w->whereRaw('LOWER(name) LIKE ?', [$like])
                ->orWhereRaw('LOWER(brand) LIKE ?', [$like])
                ->orWhere('gtin', 'like', preg_replace('/\D/', '', $q) . '%');
        })->orderBy('name')->limit($limit)->get();
    }

    // ------------------------------------------------------------------

    private function fetchCosmos(string $g): ?array
    {
        $token = config('shop.catalog.cosmos_token');
        if (!$token || Cache::has('catalog_cosmos_pause')) {
            return null;
        }

        try {
            $r = Http::withHeaders(['X-Cosmos-Token' => $token, 'User-Agent' => 'AFFE-Entregas/1.0'])
                ->acceptJson()->timeout(config('shop.catalog.timeout'))
                ->get(rtrim(config('shop.catalog.cosmos_url'), '/') . '/gtins/' . $g . '.json');

            if ($r->status() === 429) {
                Cache::put('catalog_cosmos_pause', 1, now()->addMinutes(30)); // limite do plano: para de insistir um tempo

                return null;
            }
            if (!$r->ok() || !($d = $r->json()) || empty($d['description'])) {
                return null;
            }

            return [
                'name' => mb_substr(trim($d['description']), 0, 200),
                'brand' => isset($d['brand']['name']) ? mb_substr($d['brand']['name'], 0, 100) : null,
                'category' => isset($d['gpc']['description']) ? mb_substr($d['gpc']['description'], 0, 120) : null,
                'ncm' => isset($d['ncm']['code']) ? mb_substr((string) $d['ncm']['code'], 0, 12) : null,
                'image_url' => $d['thumbnail'] ?? null,
                'source' => 'cosmos',
            ];
        } catch (Throwable $e) {
            Log::info('catalog cosmos falhou: ' . $e->getMessage());

            return null;
        }
    }

    private function fetchOpenFoodFacts(string $g): ?array
    {
        if (!config('shop.catalog.openfoodfacts')) {
            return null;
        }

        try {
            $r = Http::withHeaders(['User-Agent' => 'AFFE-Entregas/1.0'])->acceptJson()->timeout(config('shop.catalog.timeout'))
                ->get('https://world.openfoodfacts.org/api/v2/product/' . $g . '.json', [
                    'fields' => 'product_name,product_name_pt,brands,categories,quantity,image_front_small_url',
                ]);

            $p = $r->ok() ? ($r->json('product') ?? null) : null;
            if (!$p || (int) $r->json('status') !== 1) {
                return null;
            }
            $name = trim((string) ($p['product_name_pt'] ?? '') ?: (string) ($p['product_name'] ?? ''));
            if ($name === '') {
                return null;
            }
            $qty = trim((string) ($p['quantity'] ?? ''));
            if ($qty !== '' && stripos($name, $qty) === false) {
                $name .= ' ' . $qty;
            }
            $cats = array_values(array_filter(array_map('trim', explode(',', (string) ($p['categories'] ?? '')))));

            return [
                'name' => mb_substr($name, 0, 200),
                'brand' => ($b = trim(explode(',', (string) ($p['brands'] ?? ''))[0])) !== '' ? mb_substr($b, 0, 100) : null,
                'category' => $cats ? mb_substr(end($cats), 0, 120) : null,
                'image_url' => $p['image_front_small_url'] ?? null,
                'source' => 'openfoodfacts',
            ];
        } catch (Throwable $e) {
            Log::info('catalog openfoodfacts falhou: ' . $e->getMessage());

            return null;
        }
    }
}
