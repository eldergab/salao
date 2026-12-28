# Lume Beleza SaaS — versão inicial multi-salão

Este ZIP contém uma base Laravel 13 para evoluir o Lume Beleza como SaaS multi-tenant. Cada salão tem `salon_id`; os painéis dos salões exigem usuário vinculado a salão ativo. A administração central usa papel `platform_admin` separado.

## Requisitos
- PHP 8.3+ (Plesk PHP 8.5 é compatível com Laravel 13)
- MySQL/MariaDB
- Extensões padrão Laravel: Ctype, cURL, DOM, Fileinfo, Filter, Hash, Mbstring, OpenSSL, PCRE, PDO, Session, Tokenizer e XML.

## Instalação pelo Plesk Toolkit
1. Crie banco MySQL/MariaDB vazio e subdomínio.
2. Envie e extraia o ZIP; a raiz do projeto contém `artisan` e `composer.json`.
3. Configure o document root para a pasta `public/` (não exponha `.env`).
4. Pelo Laravel Toolkit, execute Composer install.
5. Copie `.env.example` para `.env`, preencha banco e APP_URL.
6. No Toolkit execute `php artisan key:generate`, `php artisan migrate --seed` e `php artisan optimize`.
7. Use HTTPS, `APP_ENV=production`, `APP_DEBUG=false`; dê escrita a `storage/` e `bootstrap/cache/`.

## Segurança
O cadastro público cria apenas `salon_owner`. Não há senha administrativa padrão. O administrador central deve ser provisionado manualmente por canal seguro, após a instalação. Não conceda `platform_admin` a usuário de salão.

## Escopo incluído
Cadastro do salão e proprietário, login/logout, middleware de acesso por salão, painel central, painel do salão, cadastros básicos de profissionais/serviços/clientes/produtos e agendamento com verificação de sobreposição e chave de idempotência. Há migrações para planos, estoque/movimentações, razão financeiro, fidelidade, leads de parceiros, notícias, guias e pontuação de jogos; as telas e regras de negócio completas desses módulos ainda não estão implementadas.

## NÃO É AINDA UMA VERSÃO LIBERADA PARA PRODUÇÃO
O código foi empacotado, mas não foi executado em seu Plesk nem submetido a testes automatizados nesta sessão. Antes de dados reais, concluir: recuperação e verificação de e-mail, MFA, políticas/policies para cada operação, CRUD completo com edição/exclusão, trilha de auditoria, LGPD, movimentações de estoque transacionais, parceiros com HMAC+nonce+anti-replay, pagamentos/assinaturas/split e conciliação, notificações, filas, monitoramento, backup/restauração, testes de isolamento para todas as rotas, teste concorrente de agendamento e revisão de segurança.

Não há gateway, WhatsApp, SMTP ou armazenamento externo configurado. Chaves e credenciais reais devem ser fornecidas e testadas em sandbox/homologação.
