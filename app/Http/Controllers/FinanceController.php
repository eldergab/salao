<?php

namespace App\Http\Controllers;

use App\Models\FinanceAccount;
use App\Models\FinanceAuditLog;
use App\Models\FinanceCategory;
use App\Models\FinancePaymentMethod;
use App\Models\FinanceTransaction;
use App\Models\FinanceTransfer;
use App\Services\FinanceService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class FinanceController extends Controller
{
    public function __construct(
        private readonly FinanceService $financeService
    ) {}

    private function salonId(Request $request): int
    {
        return (int) $request->attributes->get('salon_id');
    }

    private function moneyToCents(mixed $value): int
    {
        $value = trim((string) $value);
        $value = preg_replace('/\s+/', '', $value);

        if ($value === '' || !preg_match(
            '/^(?:\d{1,3}(?:\.\d{3})+|\d+)(?:,\d{1,2})?$|^\d+(?:\.\d{1,2})?$/',
            $value
        )) {
            throw ValidationException::withMessages([
                'amount' => 'Informe um valor válido. Exemplos: 125,50 ou 1.250,50.',
            ]);
        }

        if (str_contains($value, ',')) {
            $value = str_replace('.', '', $value);
            [$whole, $decimal] = array_pad(explode(',', $value, 2), 2, '0');
        } else {
            [$whole, $decimal] = array_pad(explode('.', $value, 2), 2, '0');
        }

        $decimal = str_pad($decimal, 2, '0');

        if (strlen($whole) > 12) {
            throw ValidationException::withMessages([
                'amount' => 'O valor informado é muito alto.',
            ]);
        }

        return ((int) $whole * 100) + (int) $decimal;
    }

    private function audit(
        int $salonId,
        Request $request,
        string $entity,
        int $entityId,
        string $action,
        ?array $before = null,
        ?array $after = null
    ): void {
        $log = new FinanceAuditLog();
        $log->salon_id = $salonId;
        $log->user_id = $request->user()->id;
        $log->entity_type = $entity;
        $log->entity_id = $entityId;
        $log->action = $action;
        $log->before_data = $before;
        $log->after_data = $after;
        $log->ip_address = $request->ip();
        $log->save();
    }

    public function index(Request $request): View
    {
        $salonId = $this->salonId($request);

        $accounts = FinanceAccount::query()
            ->where('salon_id', $salonId)
            ->orderBy('name')
            ->get();

        $categories = FinanceCategory::query()
            ->where('salon_id', $salonId)
            ->orderBy('type')
            ->orderBy('name')
            ->get();

        $paymentMethods = FinancePaymentMethod::query()
            ->where('salon_id', $salonId)
            ->orderBy('name')
            ->get();

        $transactions = FinanceTransaction::query()
            ->where('salon_id', $salonId)
            ->with(['account', 'category', 'paymentMethod'])
            ->latest()
            ->paginate(12, ['*'], 'lancamentos')
            ->withQueryString();

        $transfers = FinanceTransfer::query()
            ->where('salon_id', $salonId)
            ->with(['sourceAccount', 'destinationAccount', 'reversedByUser'])
            ->latest('transferred_at')
            ->paginate(10, ['*'], 'transferencias')
            ->withQueryString();

        $totalBalance = $accounts->sum(
            fn ($account) => $account->current_balance_cents
        );

        $pendingIncome = FinanceTransaction::query()
            ->where('salon_id', $salonId)
            ->where('type', 'income')
            ->where('status', 'pending')
            ->sum('amount_cents');

        $pendingExpense = FinanceTransaction::query()
            ->where('salon_id', $salonId)
            ->where('type', 'expense')
            ->where('status', 'pending')
            ->sum('amount_cents');

        return view('panel.finance.index', compact(
            'accounts',
            'categories',
            'paymentMethods',
            'transactions',
            'transfers',
            'totalBalance',
            'pendingIncome',
            'pendingExpense'
        ));
    }

    public function storeAccount(Request $request): RedirectResponse
    {
        $salonId = $this->salonId($request);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'type' => ['required', 'string', 'max:40'],
            'bank_name' => ['nullable', 'string', 'max:120'],
            'agency' => ['nullable', 'string', 'max:30'],
            'account_number' => ['nullable', 'string', 'max:40'],
            'pix_key' => ['nullable', 'string', 'max:190'],
            'opening_balance' => ['nullable', 'string', 'max:30'],
            'opening_balance_date' => ['nullable', 'date'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);

        $balance = $this->moneyToCents($data['opening_balance'] ?? '0');

        $account = DB::transaction(function () use ($data, $balance, $salonId, $request) {
            $account = new FinanceAccount();
            $account->salon_id = $salonId;
            $account->fill([
                'name' => $data['name'],
                'type' => $data['type'],
                'bank_name' => $data['bank_name'] ?? null,
                'agency' => $data['agency'] ?? null,
                'account_number' => $data['account_number'] ?? null,
                'pix_key' => $data['pix_key'] ?? null,
                'opening_balance_cents' => $balance,
                'opening_balance_date' => $data['opening_balance_date'] ?? null,
                'active' => true,
                'notes' => $data['notes'] ?? null,
            ]);
            $account->save();

            $this->audit(
                $salonId,
                $request,
                'finance_account',
                $account->id,
                'created',
                null,
                $account->only(['name', 'type', 'opening_balance_cents'])
            );

            return $account;
        });

        return back()->with('success', 'Conta criada com sucesso.');
    }

    public function storeCategory(Request $request): RedirectResponse
    {
        $salonId = $this->salonId($request);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'type' => ['required', 'in:income,expense'],
            'parent_id' => ['nullable', 'integer'],
        ]);

        $parent = null;

        if (!empty($data['parent_id'])) {
            $parent = FinanceCategory::query()
                ->where('salon_id', $salonId)
                ->where('id', $data['parent_id'])
                ->where('active', true)
                ->first();

            if (!$parent || $parent->type !== $data['type']) {
                throw ValidationException::withMessages([
                    'parent_id' => 'A categoria principal deve pertencer a este salão e ter o mesmo tipo.',
                ]);
            }
        }

        $category = new FinanceCategory();
        $category->salon_id = $salonId;
        $category->fill([
            'name' => $data['name'],
            'type' => $data['type'],
            'parent_id' => $parent?->id,
            'active' => true,
        ]);
        $category->save();

        $this->audit(
            $salonId,
            $request,
            'finance_category',
            $category->id,
            'created',
            null,
            $category->only(['name', 'type', 'parent_id'])
        );

        return back()->with('success', 'Categoria criada com sucesso.');
    }

    public function storePaymentMethod(Request $request): RedirectResponse
    {
        $salonId = $this->salonId($request);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'type' => ['required', 'string', 'max:40'],
            'installments_limit' => ['required', 'integer', 'min:1', 'max:120'],
        ]);

        $method = new FinancePaymentMethod();
        $method->salon_id = $salonId;
        $method->fill([
            'name' => $data['name'],
            'type' => $data['type'],
            'installments_limit' => $data['installments_limit'],
            'active' => true,
        ]);
        $method->save();

        $this->audit(
            $salonId,
            $request,
            'finance_payment_method',
            $method->id,
            'created',
            null,
            $method->only(['name', 'type', 'installments_limit'])
        );

        return back()->with('success', 'Forma de pagamento criada com sucesso.');
    }

    public function storeTransaction(Request $request): RedirectResponse
    {
        $salonId = $this->salonId($request);

        $data = $request->validate([
            'type' => ['required', 'in:income,expense'],
            'description' => ['required', 'string', 'max:190'],
            'amount' => ['required', 'string', 'max:30'],
            'account_id' => ['nullable', 'integer'],
            'category_id' => ['nullable', 'integer'],
            'payment_method_id' => ['nullable', 'integer'],
            'due_date' => ['nullable', 'date'],
            'reference' => ['nullable', 'string', 'max:100'],
        ]);

        $amountCents = $this->moneyToCents($data['amount']);

        $this->financeService->createTransaction($salonId, $request->user()->id, [
            'type' => $data['type'],
            'description' => $data['description'],
            'amount_cents' => $amountCents,
            'account_id' => $data['account_id'] ?: null,
            'category_id' => $data['category_id'] ?: null,
            'payment_method_id' => $data['payment_method_id'] ?: null,
            'due_date' => $data['due_date'] ?: null,
            'reference' => $data['reference'] ?: null,
            'created_by' => $request->user()->id,
        ], $request->ip());

        return back()->with(
            'success',
            'Lançamento registrado como pendente. Ele ainda não altera o saldo da conta.'
        );
    }

    public function storeTransfer(Request $request): RedirectResponse
    {
        $salonId = $this->salonId($request);

        $data = $request->validate([
            'source_account_id' => ['required', 'integer'],
            'destination_account_id' => ['required', 'integer', 'different:source_account_id'],
            'amount' => ['required', 'string', 'max:30'],
            'description' => ['nullable', 'string', 'max:190'],
            'transferred_at' => ['nullable', 'date'],
        ]);

        $this->financeService->transfer($salonId, $request->user()->id, [
            'source_account_id' => $data['source_account_id'],
            'destination_account_id' => $data['destination_account_id'],
            'amount_cents' => $this->moneyToCents($data['amount']),
            'description' => $data['description'] ?? null,
            'transferred_at' => $data['transferred_at'] ?? now(),
        ], $request->ip());

        return back()->with('success', 'Transferência registrada com sucesso.');
    }

    public function reverseTransfer(Request $request, int $transfer): RedirectResponse
    {
        $data = $request->validate([
            'reason' => ['required', 'string', 'min:5', 'max:190'],
        ]);

        $this->financeService->reverseTransfer(
            $this->salonId($request),
            $request->user()->id,
            $transfer,
            $data['reason'],
            $request->ip()
        );

        return back()->with('success', 'Transferência estornada com sucesso.');
    }
}
