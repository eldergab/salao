SAAS+ - CONTAS COMPARTILHADAS - VERSAO 2

Conteudo:
- Migration para criar salon_user.
- Backfill dos usuarios que ja possuem salon_id.
- Relacao de usuarios com varios saloes.
- Middleware para validar o acesso ao salao ativo.
- Login com selecao automatica do salao ativo.
- Cadastro de cliente reutilizando conta global existente.
- Consultas do painel filtradas pelo vinculo do usuario com o salao.

IMPORTANTE - ORDEM DE IMPLANTACAO

1. Fazer backup completo do banco de producao.
2. Conferir os arquivos deste pacote.
3. Aplicar a migration 2026_12_29_000002_create_salon_user_table.
4. Somente depois publicar os arquivos PHP atualizados.
5. Testar login, painel, clientes e agendamentos.

NAO executar migrate:fresh, db:wipe ou apagar tabelas.
NAO remover users.salon_id nesta etapa.
A coluna antiga e mantida para compatibilidade.

LIMITES DESTA VERSAO:
- Esta etapa implementa a base de vinculos compartilhados.
- Ainda nao inclui tela para alternar entre saloes.
- Ainda nao implementa catalogo, financeiro, Pix ou aplicativo Android.
