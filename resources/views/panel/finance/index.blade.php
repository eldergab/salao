@extends('layouts.app')

@section('content')
<style>
.finance-wrap{max-width:1250px;margin:0 auto;padding:22px;color:#172033}
.finance-head{display:flex;justify-content:space-between;align-items:center;gap:15px;flex-wrap:wrap;margin-bottom:20px}
.finance-head h1{font-size:27px;margin:0;color:#123b70}
.finance-sub{color:#64748b;margin-top:5px}
.finance-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(210px,1fr));gap:14px;margin:18px 0 24px}
.finance-card,.finance-section{background:#fff;border:1px solid #dbe5f1;border-radius:13px;padding:17px;box-shadow:0 3px 12px rgba(15,45,80,.045)}
.finance-card small{display:block;color:#64748b;margin-bottom:8px}
.finance-card strong{font-size:23px;color:#123b70}
.finance-section{margin:18px 0}
.finance-section h2{font-size:19px;color:#123b70;margin:0 0 15px}
.finance-forms{display:grid;grid-template-columns:repeat(auto-fit,minmax(245px,1fr));gap:16px}
.finance-form{background:#f7faff;border:1px solid #e0e9f5;border-radius:10px;padding:15px}
.finance-form h3{font-size:15px;color:#234b7c;margin:0 0 12px}
.finance-form label{display:block;font-size:12px;font-weight:600;color:#475569;margin:9px 0 4px}
.finance-form input,.finance-form select,.finance-form textarea{box-sizing:border-box;width:100%;padding:9px;border:1px solid #cbd5e1;border-radius:7px;background:#fff;color:#172033}
.finance-form button,.finance-btn{border:0;border-radius:7px;background:#1559a6;color:white;padding:10px 14px;font-weight:600;cursor:pointer;margin-top:12px}
.finance-form button:hover,.finance-btn:hover{background:#0e427e}
.finance-table-wrap{overflow-x:auto}
.finance-table{width:100%;border-collapse:collapse;font-size:13px}
.finance-table th,.finance-table td{padding:10px 9px;border-bottom:1px solid #e5edf6;text-align:left;white-space:nowrap}
.finance-table th{color:#52657d;background:#f7faff}
.finance-muted{color:#64748b}
.finance-status{display:inline-block;padding:4px 8px;border-radius:20px;background:#fff4d6;color:#875b00;font-size:11px;font-weight:700}
.finance-status.reversed{background:#fee2e2;color:#991b1b}
.finance-alert{padding:12px 15px;border-radius:8px;margin:12px 0}
.finance-success{background:#e8f7ee;color:#166534}
.finance-error{background:#fff0f0;color:#991b1b}
.finance-links{display:flex;gap:10px;flex-wrap:wrap;margin:15px 0}
.finance-links a{color:#1559a6;text-decoration:none;font-weight:600;font-size:13px}
.finance-pagination{margin-top:12px}
@media(max-width:600px){.finance-wrap{padding:12px}.finance-head h1{font-size:23px}.finance-card strong{font-size:20px}}
</style>

<div class="finance-wrap">
    <div class="finance-head">
        <div>
            <h1>Financeiro</h1>
            <div class="finance-sub">Contas, movimentações, lançamentos e transferências do seu salão.</div>
        </div>
    </div>

    @if(session('success'))
        <div class="finance-alert finance-success">{{ session('success') }}</div>
    @endif

    @if($errors->any())
        <div class="finance-alert finance-error">
            <strong>Confira os dados informados:</strong>
            <ul style="margin:7px 0 0;padding-left:20px">
                @foreach($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <div class="finance-grid">
        <div class="finance-card">
            <small>Saldo atual das contas</small>
            <strong>R$ {{ number_format($totalBalance / 100, 2, ',', '.') }}</strong>
        </div>
        <div class="finance-card">
            <small>Receitas pendentes</small>
            <strong>R$ {{ number_format($pendingIncome / 100, 2, ',', '.') }}</strong>
        </div>
        <div class="finance-card">
            <small>Despesas pendentes</small>
            <strong>R$ {{ number_format($pendingExpense / 100, 2, ',', '.') }}</strong>
        </div>
        <div class="finance-card">
            <small>Contas cadastradas</small>
            <strong>{{ $accounts->count() }}</strong>
        </div>
    </div>

    <div class="finance-links">
        <a href="#contas">Contas</a>
        <a href="#cadastros">Categorias e pagamentos</a>
        <a href="#lancamentos">Lançamentos</a>
        <a href="#transferencias">Transferências</a>
    </div>

    <section class="finance-section" id="contas">
        <h2>Contas e caixas</h2>
        <div class="finance-forms">
            <form class="finance-form" method="POST" action="{{ route('panel.finance.accounts.store') }}">
                @csrf
                <h3>Nova conta ou caixa</h3>
                <label>Nome</label>
                <input name="name" maxlength="120" required placeholder="Ex.: Caixa principal">
                <label>Tipo</label>
                <select name="type" required>
                    <option value="cash">Dinheiro / Caixa</option>
                    <option value="bank">Conta bancária</option>
                    <option value="digital">Carteira digital</option>
                    <option value="pix">Conta Pix</option>
                    <option value="other">Outro</option>
                </select>
                <label>Banco ou instituição</label>
                <input name="bank_name" maxlength="120">
                <label>Agência</label>
                <input name="agency" maxlength="30">
                <label>Número da conta</label>
                <input name="account_number" maxlength="40">
                <label>Chave Pix</label>
                <input name="pix_key" maxlength="190">
                <label>Saldo inicial (R$)</label>
                <input name="opening_balance" inputmode="decimal" placeholder="0,00">
                <label>Data do saldo inicial</label>
                <input type="date" name="opening_balance_date">
                <label>Observações</label>
                <textarea name="notes" rows="2"></textarea>
                <button type="submit">Cadastrar conta</button>
            </form>
        </div>

        <div class="finance-table-wrap" style="margin-top:18px">
            <table class="finance-table">
                <thead><tr><th>Conta</th><th>Tipo</th><th>Instituição</th><th>Saldo atual</th><th>Situação</th></tr></thead>
                <tbody>
                @forelse($accounts as $account)
                    <tr>
                        <td><strong>{{ $account->name }}</strong></td>
                        <td>{{ $account->type }}</td>
                        <td>{{ $account->bank_name ?: '—' }}</td>
                        <td>R$ {{ number_format($account->current_balance_cents / 100, 2, ',', '.') }}</td>
                        <td>{{ $account->active ? 'Ativa' : 'Inativa' }}</td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="finance-muted">Nenhuma conta cadastrada.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </section>

    <section class="finance-section" id="cadastros">
        <h2>Categorias e formas de pagamento</h2>
        <div class="finance-forms">
            <form class="finance-form" method="POST" action="{{ route('panel.finance.categories.store') }}">
                @csrf
                <h3>Nova categoria</h3>
                <label>Nome</label>
                <input name="name" maxlength="120" required placeholder="Ex.: Produtos, aluguel, serviços">
                <label>Tipo</label>
                <select name="type" required>
                    <option value="income">Receita</option>
                    <option value="expense">Despesa</option>
                </select>
                <label>Categoria principal (opcional)</label>
                <select name="parent_id">
                    <option value="">Sem categoria principal</option>
                    @foreach($categories as $category)
                        <option value="{{ $category->id }}">{{ $category->name }} — {{ $category->type === 'income' ? 'Receita' : 'Despesa' }}</option>
                    @endforeach
                </select>
                <button type="submit">Cadastrar categoria</button>
            </form>

            <form class="finance-form" method="POST" action="{{ route('panel.finance.payment-methods.store') }}">
                @csrf
                <h3>Nova forma de pagamento</h3>
                <label>Nome</label>
                <input name="name" maxlength="100" required placeholder="Ex.: Pix, dinheiro, cartão">
                <label>Tipo</label>
                <select name="type" required>
                    <option value="pix">Pix</option>
                    <option value="cash">Dinheiro</option>
                    <option value="credit_card">Cartão de crédito</option>
                    <option value="debit_card">Cartão de débito</option>
                    <option value="bank_transfer">Transferência</option>
                    <option value="other">Outro</option>
                </select>
                <label>Limite de parcelas</label>
                <input type="number" name="installments_limit" min="1" max="120" value="1" required>
                <button type="submit">Cadastrar forma</button>
            </form>
        </div>

        <div class="finance-forms" style="margin-top:15px">
            <div class="finance-form">
                <h3>Categorias cadastradas</h3>
                @forelse($categories as $category)
                    <p style="margin:7px 0">{{ $category->name }} <span class="finance-muted">({{ $category->type === 'income' ? 'Receita' : 'Despesa' }})</span></p>
                @empty
                    <p class="finance-muted">Nenhuma categoria cadastrada.</p>
                @endforelse
            </div>
            <div class="finance-form">
                <h3>Formas cadastradas</h3>
                @forelse($paymentMethods as $method)
                    <p style="margin:7px 0">{{ $method->name }} <span class="finance-muted">(até {{ $method->installments_limit }} parcela(s))</span></p>
                @empty
                    <p class="finance-muted">Nenhuma forma cadastrada.</p>
                @endforelse
            </div>
        </div>
    </section>

    <section class="finance-section" id="lancamentos">
        <h2>Lançamentos a pagar e receber</h2>
        <p class="finance-muted">Nesta etapa, os lançamentos ficam pendentes. O saldo só será movimentado quando implementarmos a baixa/pagamento.</p>

        <form class="finance-form" method="POST" action="{{ route('panel.finance.transactions.store') }}">
            @csrf
            <div class="finance-forms">
                <div>
                    <label>Tipo</label>
                    <select name="type" required>
                        <option value="income">Receita a receber</option>
                        <option value="expense">Despesa a pagar</option>
                    </select>
                </div>
                <div>
                    <label>Descrição</label>
                    <input name="description" maxlength="190" required placeholder="Ex.: Serviço, aluguel, compra">
                </div>
                <div>
                    <label>Valor (R$)</label>
                    <input name="amount" inputmode="decimal" required placeholder="0,00">
                </div>
                <div>
                    <label>Vencimento</label>
                    <input type="date" name="due_date">
                </div>
                <div>
                    <label>Conta relacionada (opcional)</label>
                    <select name="account_id">
                        <option value="">Não definida</option>
                        @foreach($accounts->where('active', true) as $account)
                            <option value="{{ $account->id }}">{{ $account->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label>Categoria (opcional)</label>
                    <select name="category_id">
                        <option value="">Não definida</option>
                        @foreach($categories->where('active', true) as $category)
                            <option value="{{ $category->id }}">{{ $category->name }} — {{ $category->type === 'income' ? 'Receita' : 'Despesa' }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label>Forma de pagamento (opcional)</label>
                    <select name="payment_method_id">
                        <option value="">Não definida</option>
                        @foreach($paymentMethods->where('active', true) as $method)
                            <option value="{{ $method->id }}">{{ $method->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label>Referência (opcional)</label>
                    <input name="reference" maxlength="100">
                </div>
            </div>
            <button class="finance-btn" type="submit">Registrar lançamento pendente</button>
        </form>

        <div class="finance-table-wrap" style="margin-top:17px">
            <table class="finance-table">
                <thead><tr><th>Descrição</th><th>Tipo</th><th>Valor</th><th>Vencimento</th><th>Conta</th><th>Status</th></tr></thead>
                <tbody>
                @forelse($transactions as $transaction)
                    <tr>
                        <td>{{ $transaction->description }}</td>
                        <td>{{ $transaction->type === 'income' ? 'Receita' : 'Despesa' }}</td>
                        <td>R$ {{ number_format($transaction->amount_cents / 100, 2, ',', '.') }}</td>
                        <td>{{ $transaction->due_date?->format('d/m/Y') ?? '—' }}</td>
                        <td>{{ $transaction->account?->name ?? '—' }}</td>
                        <td><span class="finance-status">{{ $transaction->status }}</span></td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="finance-muted">Nenhum lançamento registrado.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
        <div class="finance-pagination">{{ $transactions->links() }}</div>
    </section>

    <section class="finance-section" id="transferencias">
        <h2>Transferências entre contas</h2>
        @if($accounts->where('active', true)->count() >= 2)
            <form class="finance-form" method="POST" action="{{ route('panel.finance.transfers.store') }}">
                @csrf
                <div class="finance-forms">
                    <div>
                        <label>Conta de origem</label>
                        <select name="source_account_id" required>
                            @foreach($accounts->where('active', true) as $account)
                                <option value="{{ $account->id }}">{{ $account->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label>Conta de destino</label>
                        <select name="destination_account_id" required>
                            @foreach($accounts->where('active', true) as $account)
                                <option value="{{ $account->id }}">{{ $account->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label>Valor (R$)</label>
                        <input name="amount" inputmode="decimal" required placeholder="0,00">
                    </div>
                    <div>
                        <label>Data da transferência</label>
                        <input type="date" name="transferred_at" value="{{ now()->format('Y-m-d') }}">
                    </div>
                    <div>
                        <label>Descrição</label>
                        <input name="description" maxlength="190" placeholder="Opcional">
                    </div>
                </div>
                <button class="finance-btn" type="submit">Registrar transferência</button>
            </form>
        @else
            <p class="finance-muted">Cadastre pelo menos duas contas ativas para realizar transferências.</p>
        @endif

        <div class="finance-table-wrap" style="margin-top:17px">
            <table class="finance-table">
                <thead><tr><th>Data</th><th>Origem</th><th>Destino</th><th>Valor</th><th>Status</th><th>Ação</th></tr></thead>
                <tbody>
                @forelse($transfers as $transfer)
                    <tr>
                        <td>{{ $transfer->transferred_at?->format('d/m/Y H:i') ?? '—' }}</td>
                        <td>{{ $transfer->sourceAccount?->name ?? '—' }}</td>
                        <td>{{ $transfer->destinationAccount?->name ?? '—' }}</td>
                        <td>R$ {{ number_format($transfer->amount_cents / 100, 2, ',', '.') }}</td>
                        <td>
                            @if($transfer->reversed_at)
                                <span class="finance-status reversed">Estornada</span>
                            @else
                                <span class="finance-status">Concluída</span>
                            @endif
                        </td>
                        <td>
                            @if(!$transfer->reversed_at)
                                <form method="POST" action="{{ route('panel.finance.transfers.reverse', $transfer->id) }}" onsubmit="return confirm('Confirma o estorno desta transferência?')">
                                    @csrf
                                    <input name="reason" required minlength="5" maxlength="190" placeholder="Motivo do estorno" style="width:150px;padding:6px">
                                    <button type="submit" style="padding:6px 9px;background:#9b3030;color:white;border:0;border-radius:5px">Estornar</button>
                                </form>
                            @else
                                <span class="finance-muted">{{ $transfer->reversal_reason }}</span>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="finance-muted">Nenhuma transferência registrada.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
        <div class="finance-pagination">{{ $transfers->links() }}</div>
    </section>
</div>
@endsection
