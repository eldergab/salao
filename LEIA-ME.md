# Catálogo central de produtos (banco único de nomes e fotos)

Resolve o que você pediu: a partir de agora, **nome e foto do produto moram só no
catálogo central** (`catalog_products`), compartilhado por todas as lojas. Cada loja
guarda apenas **preço e estoque** ligados a esse produto — a foto nunca é duplicada
por comércio, só a referência (`catalog_product_id`).

## O que muda na prática
- **Cadastrar um produto novo**: aparece uma busca "Buscar produto no catálogo" —
  o comerciante digita o nome (ex.: "Coca-Cola 2L") ou bipa o código de barras, escolhe
  o produto certo na lista (já vem com a foto) e só preenche **preço e estoque**. Não
  precisa mais digitar nome nem achar imagem.
- **Produto não existe em lugar nenhum ainda?** Continua podendo cadastrar manualmente
  (digitando o nome) — aí ele entra para o catálogo central nesse momento, para já
  aparecer pronto para o próximo comerciante que vender o mesmo item.
- **Produtos que você já tinha cadastrado** continuam funcionando normalmente; a
  migration liga automaticamente os que têm código de barras ao catálogo central,
  aproveitando o nome/foto que você já tinha digitado.

## Arquivos (todos SUBSTITUEM os que já estão no servidor, exceto a migration que é nova)
- `database/migrations/2026_12_28_000001_add_catalog_link_to_merchant_products.php` → **novo**
- `app/Models/MerchantProduct.php` → substitui
- `app/Models/CatalogProduct.php` → substitui (só ganhou o campo `id` na resposta)
- `app/Services/CatalogService.php` → substitui
- `app/Http/Controllers/Api/V1/Merchant/ProductController.php` → substitui
- `app/Http/Controllers/Api/V1/Shop/ShopController.php` → substitui
- `routes/shop.php` → substitui (ganhou a rota `GET /catalog-search`)
- `public/loja/index.html` → substitui (tela de produto ganhou a busca no catálogo)

## Instalar
1. Copie os arquivos para o servidor, substituindo os indicados acima.
2. Rode:
   ```
   php artisan migrate --force
   php artisan route:clear && php artisan config:clear
   ```
   A migration pode demorar um pouco se você já tiver muitos produtos cadastrados
   (ela percorre todos para ligar ao catálogo).
3. Pronto — não precisa mexer no app Flutter do cliente, ele já lê o campo
   `image_url` que agora vem resolvido do catálogo automaticamente.

## Efeito colateral bom
Produtos cadastrados por **qualquer** comerciante (com código de barras) passam a
alimentar o catálogo central: com o tempo, menos gente vai precisar digitar nome ou
achar foto — é só escolher da lista.
