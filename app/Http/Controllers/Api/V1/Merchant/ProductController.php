<?php

namespace App\Http\Controllers\Api\V1\Merchant;

use App\Http\Controllers\Controller;
use App\Models\CatalogProduct;
use App\Models\Merchant;
use App\Models\MerchantProduct;
use App\Services\CatalogService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ProductController extends Controller
{
    public function __construct(private readonly CatalogService $catalog)
    {
    }

    private function merchant(Request $r): Merchant
    {
        return $r->attributes->get('merchant');
    }

    private function own(Request $r, MerchantProduct $p): void
    {
        abort_unless($p->merchant_id === $this->merchant($r)->id, 404);
    }

    private function rules(): array
    {
        return [
            'gtin' => ['nullable', 'regex:/^\d{8,14}$/'],
            'catalog_product_id' => ['nullable', 'integer'],
            'sku' => ['nullable', 'string', 'max:40'],
            // o nome pode ficar em branco quando vem de um produto escolhido no catálogo (preenchido no servidor)
            'name' => ['nullable', 'string', 'max:200'],
            'description' => ['nullable', 'string', 'max:2000'],
            'category' => ['nullable', 'string', 'max:60'],
            'unit' => ['nullable', 'in:un,kg'],
            'price' => ['required', 'numeric', 'min:0'],
            'stock' => ['nullable', 'numeric'],
            'image_url' => ['nullable', 'url', 'max:500'],
            'active' => ['sometimes', 'boolean'],
        ];
    }

    public function index(Request $request): JsonResponse
    {
        $m = $this->merchant($request);
        $q = trim((string) $request->query('q'));

        $list = MerchantProduct::with('catalogProduct')->where('merchant_id', $m->id)
            ->when($q !== '', function ($w) use ($q) {
                $w->where(function ($x) use ($q) {
                    $x->whereRaw('LOWER(name) LIKE ?', ['%' . mb_strtolower($q) . '%'])
                        ->orWhere('gtin', 'like', $q . '%')
                        ->orWhere('sku', 'like', $q . '%');
                });
            })
            ->orderBy('name')
            ->paginate(30);

        return response()->json([
            'data' => $list->getCollection()->map->toApi()->values(),
            'page' => $list->currentPage(),
            'last_page' => $list->lastPage(),
            'total' => $list->total(),
        ]);
    }

    /** Busca exata pelo código de barras (ou SKU): usada pelo leitor da câmera e pelo PDV. */
    public function byCode(Request $request, string $code): JsonResponse
    {
        $p = MerchantProduct::with('catalogProduct')->where('merchant_id', $this->merchant($request)->id)
            ->where(fn ($w) => $w->where('gtin', $code)->orWhere('sku', $code))
            ->first();

        return $p ? response()->json($p->toApi()) : response()->json(['message' => 'Código não cadastrado.'], 404);
    }

    /** Sugestão do catálogo mestre pelo código de barras (nome, marca, categoria, foto). */
    public function catalog(string $gtin): JsonResponse
    {
        $c = $this->catalog->lookup($gtin);

        return $c ? response()->json($c) : response()->json(['message' => 'Produto não encontrado no catálogo. Cadastre manualmente.'], 404);
    }

    /**
     * Busca por nome/marca no catálogo central, para o comerciante ESCOLHER um produto
     * já existente (ótimo para hipermercados: não precisa digitar nome nem achar foto).
     */
    public function catalogSearch(Request $request): JsonResponse
    {
        $q = trim((string) $request->query('q'));

        return response()->json($this->catalog->search($q)->map->toApi()->values());
    }

    public function store(Request $request): JsonResponse
    {
        $m = $this->merchant($request);
        $v = $request->validate($this->rules());

        if ($dup = $this->duplicate($m, $v['gtin'] ?? null, null)) {
            return response()->json(['message' => "Já existe um produto com este código de barras: {$dup->name}."], 422);
        }

        $v = $this->resolveCatalog($v);
        if (empty($v['name'])) {
            return response()->json(['message' => 'Informe o nome do produto, ou escolha um produto já existente no catálogo.'], 422);
        }

        $p = MerchantProduct::create($v + ['merchant_id' => $m->id, 'unit' => $v['unit'] ?? 'un']);

        return response()->json($p->fresh('catalogProduct')->toApi(), 201);
    }

    public function update(Request $request, MerchantProduct $product): JsonResponse
    {
        $this->own($request, $product);
        $v = $request->validate($this->rules());

        if ($dup = $this->duplicate($this->merchant($request), $v['gtin'] ?? null, $product->id)) {
            return response()->json(['message' => "Já existe um produto com este código de barras: {$dup->name}."], 422);
        }

        $v = $this->resolveCatalog($v);
        if (empty($v['name'])) {
            return response()->json(['message' => 'Informe o nome do produto, ou escolha um produto já existente no catálogo.'], 422);
        }

        $product->update($v);

        return response()->json($product->fresh('catalogProduct')->toApi());
    }

    public function destroy(Request $request, MerchantProduct $product): JsonResponse
    {
        $this->own($request, $product);
        $product->delete(); // pedidos antigos guardam o nome e o preço da época

        return response()->json(['ok' => true]);
    }

    /** Importação em lote (JSON): atualiza pelo código de barras ou SKU; cria o que não existir. Até 1000 por chamada. */
    public function import(Request $request): JsonResponse
    {
        $m = $this->merchant($request);
        $request->validate(['items' => ['required', 'array', 'min:1', 'max:1000']]);

        $created = $updated = $fromCatalog = 0;
        $errors = [];
        $budget = (int) config('shop.catalog.import_external_max');

        DB::transaction(function () use ($request, $m, &$created, &$updated, &$errors, &$budget, &$fromCatalog) {
            foreach ($request->input('items') as $i => $row) {
                $had = !empty($row['name']);
                $row = $this->completeFromCatalog($row, $budget);
                if (!$had && !empty($row['name'])) {
                    $fromCatalog++;
                }
                $v = validator($row, [
                    'gtin' => ['nullable', 'regex:/^\d{8,14}$/'], 'sku' => ['nullable', 'string', 'max:40'],
                    'name' => ['nullable', 'string', 'max:200'], 'price' => ['required', 'numeric', 'min:0'],
                    'catalog_product_id' => ['nullable', 'integer'], 'image_url' => ['nullable', 'url', 'max:500'],
                    'stock' => ['nullable', 'numeric'], 'unit' => ['nullable', 'in:un,kg'], 'category' => ['nullable', 'string', 'max:60'],
                ]);
                if ($v->fails()) {
                    $errors[] = ['row' => $i + 1, 'message' => $v->errors()->first()];
                    continue;
                }
                $d = $v->validated();
                if (empty($d['name'])) {
                    $errors[] = ['row' => $i + 1, 'message' => 'Sem nome e o código de barras não foi achado no catálogo.'];
                    continue;
                }
                if (empty($d['gtin']) && empty($d['sku'])) {
                    $errors[] = ['row' => $i + 1, 'message' => 'Informe o código de barras ou o SKU.'];
                    continue;
                }

                $found = MerchantProduct::where('merchant_id', $m->id)
                    ->where(fn ($w) => !empty($d['gtin']) ? $w->where('gtin', $d['gtin']) : $w->where('sku', $d['sku']))
                    ->first();

                if ($found) {
                    $found->update($d);
                    $updated++;
                } else {
                    MerchantProduct::create($d + ['merchant_id' => $m->id, 'unit' => $d['unit'] ?? 'un']);
                    $created++;
                }
            }
        });

        return response()->json(['created' => $created, 'updated' => $updated, 'from_catalog' => $fromCatalog, 'errors' => $errors]);
    }

    /**
     * Liga o produto ao catálogo central (criando a entrada lá se for novo) e preenche
     * nome/categoria que faltarem a partir dele. A foto NUNCA é copiada para a loja —
     * fica só no catálogo e é resolvida na leitura, para não duplicar imagem por loja.
     */
    private function resolveCatalog(array $v): array
    {
        $cat = null;

        if (!empty($v['catalog_product_id'])) {
            $cat = CatalogProduct::find($v['catalog_product_id']);
            if ($cat) {
                $v['gtin'] = $v['gtin'] ?: $cat->gtin;
            }
        } elseif (!empty($v['gtin'])) {
            $cat = $this->catalog->ensure($v['gtin'], $v['name'] ?? null, $v['category'] ?? null, $v['image_url'] ?? null);
        }

        if ($cat) {
            $v['catalog_product_id'] = $cat->id;
            $v['name'] = $v['name'] ?: $cat->name;
            $v['category'] = $v['category'] ?: $cat->category;
            unset($v['image_url']);
        }

        return $v;
    }

    /** Planilha só com código de barras e preço: o nome vem do catálogo (local primeiro; externo até o limite por importação). */
    private function completeFromCatalog(array $row, int &$budget): array
    {
        $g = CatalogService::digits($row['gtin'] ?? '');
        if ($g === '') {
            return $row;
        }

        $local = $this->catalog->find($g);
        if (!$local && empty($row['name']) && $budget > 0 && CatalogService::isValid($g)) {
            $budget--;
            $ext = $this->catalog->lookup($g, true);
            $local = $ext ? $this->catalog->find($g) : null; // lookup() já salva no catálogo quando acha
        }

        if ($local) {
            $row['catalog_product_id'] = $local->id;
            $row['name'] = $row['name'] ?: $local->name;
            $row['category'] = $row['category'] ?? $local->category;
            unset($row['image_url']); // resolvida pelo catálogo na leitura, não duplica
        }

        return $row;
    }

    private function duplicate(Merchant $m, ?string $gtin, ?int $ignoreId): ?MerchantProduct
    {
        if (!$gtin) {
            return null;
        }

        return MerchantProduct::where('merchant_id', $m->id)->where('gtin', $gtin)
            ->when($ignoreId, fn ($w) => $w->where('id', '!=', $ignoreId))->first();
    }
}
