<?php

namespace App\Services;

use App\Models\FinanceAccount;
use App\Models\FinanceAccountEntry;
use App\Models\FinanceAuditLog;
use App\Models\FinanceCategory;
use App\Models\FinancePaymentMethod;
use App\Models\FinanceTransaction;
use App\Models\FinanceTransfer;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\Support\Str;

class FinanceService
{
    private function validateAccount(int $salonId, ?int $accountId): ?FinanceAccount
    {
        if (!$accountId) {
            return null;
        }

        return FinanceAccount::where('salon_id', $salonId)
            ->where('active', true)
            ->findOrFail($accountId);
    }

    private function validateCategory(
        int $salonId,
        ?int $categoryId,
        string $type
    ): ?FinanceCategory {
        if (!$categoryId) {
            return null;
        }

        $category = FinanceCategory::where('salon_id', $salonId)
            ->where('active', true)
            ->findOrFail($categoryId);

        if ($category->type !== $type) {
            throw ValidationException::withMessages([
                'category_id' => 'A categoria não corresponde ao tipo de movimentação.',
            ]);
        }

        return $category;
    }

    private function validatePaymentMethod(
        int $salonId,
        ?int $methodId
    ): ?FinancePaymentMethod {
        if (!$methodId) {
            return null;
        }

        return FinancePaymentMethod::where('salon_id', $salonId)
            ->where('active', true)
            ->findOrFail($methodId);
    }

    private function audit(
        int $salonId,
        ?int $userId,
        string $entity,
        ?int $entityId,
        string $action,
        ?array $before = null,
        ?array $after = null,
        ?string $ip = null
    ): void {
        $log = new FinanceAuditLog();

        // O salão é definido internamente, nunca pelo formulário.
        $log->salon_id = $salonId;

        $log->fill([
            'user_id' => $userId,
            'entity_type' => $entity,
            'entity_id' => $entityId,
            'action' => $action,
            'before_data' => $before,
            'after_data' => $after,
            'ip_address' => $ip,
        ]);

        $log->save();
    }

    private function createAccountEntry(
        int $salonId,
        int $accountId,
        string $direction,
        string $sourceType,
        int $sourceId,
        int $amountCents,
        $occurredAt,
        ?string $description,
        int $userId,
        bool $requireActive = true,
        ?int $reversalOfId = null
    ): FinanceAccountEntry {
        if (!in_array($direction, ['credit', 'debit'], true)) {
            throw ValidationException::withMessages([
                'direction' => 'Direção de movimentação inválida.',
            ]);
        }

        if ($amountCents <= 0) {
            throw ValidationException::withMessages([
                'amount_cents' => 'A movimentação precisa ser maior que zero.',
            ]);
        }

        $accountQuery = FinanceAccount::where('salon_id', $salonId);

        if ($requireActive) {
            $accountQuery->where('active', true);
        }

        $account = $accountQuery->findOrFail($accountId);

        $entry = new FinanceAccountEntry();

        // O salão é atribuído internamente, nunca pelo formulário.
        $entry->salon_id = $salonId;

        $entry->fill([
            'account_id' => $account->id,
            'direction' => $direction,
            'source_type' => $sourceType,
            'source_id' => $sourceId,
            'amount_cents' => $amountCents,
            'occurred_at' => $occurredAt,
            'description' => $description,
            'created_by' => $userId,
            'reversal_of_id' => $reversalOfId,
        ]);

        $entry->save();

        return $entry;
    }

    public function createTransaction(
        int $salonId,
        int $userId,
        array $data,
        ?string $ip = null
    ): FinanceTransaction {
        if (!isset($data['amount_cents']) ||
            !is_numeric($data['amount_cents']) ||
            (int) $data['amount_cents'] <= 0) {
            throw ValidationException::withMessages([
                'amount_cents' => 'O valor precisa ser maior que zero.',
            ]);
        }

        if (!in_array($data['type'] ?? null, ['income', 'expense'], true)) {
            throw ValidationException::withMessages([
                'type' => 'Tipo de movimentação inválido.',
            ]);
        }

        // A liquidação será feita pelo fluxo próprio de pagamentos.
        if (isset($data['status']) && $data['status'] !== 'pending') {
            throw ValidationException::withMessages([
                'status' => 'Novos lançamentos devem começar pendentes.',
            ]);
        }

        if (empty($data['description'])) {
            throw ValidationException::withMessages([
                'description' => 'Informe a descrição do lançamento.',
            ]);
        }

        return DB::transaction(function () use ($salonId, $userId, $data, $ip) {
            $this->validateAccount(
                $salonId,
                isset($data['account_id']) ? (int) $data['account_id'] : null
            );

            $this->validateCategory(
                $salonId,
                isset($data['category_id']) ? (int) $data['category_id'] : null,
                $data['type']
            );

            $this->validatePaymentMethod(
                $salonId,
                isset($data['payment_method_id'])
                    ? (int) $data['payment_method_id']
                    : null
            );

            $transaction = new FinanceTransaction();

            // Protege o vínculo do registro com o salão.
            $transaction->salon_id = $salonId;

            $transaction->fill([
                'account_id' => $data['account_id'] ?? null,
                'category_id' => $data['category_id'] ?? null,
                'payment_method_id' => $data['payment_method_id'] ?? null,
                'appointment_id' => $data['appointment_id'] ?? null,
                'created_by' => $userId,
                'type' => $data['type'],
                'status' => 'pending',
                'description' => $data['description'],
                'reference' => $data['reference'] ?? null,
                'amount_cents' => (int) $data['amount_cents'],
                'due_date' => $data['due_date'] ?? null,
                'paid_at' => null,
                'metadata' => $data['metadata'] ?? null,
            ]);

            $transaction->save();

            $this->audit(
                $salonId,
                $userId,
                'transaction',
                $transaction->id,
                'created',
                null,
                $transaction->toArray(),
                $ip
            );

            return $transaction;
        });
    }

    public function transfer(
        int $salonId,
        int $userId,
        array $data,
        ?string $ip = null
    ): FinanceTransfer {
        if (!isset($data['amount_cents']) ||
            !is_numeric($data['amount_cents']) ||
            (int) $data['amount_cents'] <= 0) {
            throw ValidationException::withMessages([
                'amount_cents' => 'O valor da transferência precisa ser maior que zero.',
            ]);
        }

        $sourceId = (int) ($data['source_account_id'] ?? 0);
        $destinationId = (int) ($data['destination_account_id'] ?? 0);

        if ($sourceId <= 0 || $destinationId <= 0) {
            throw ValidationException::withMessages([
                'source_account_id' => 'Selecione as duas contas da transferência.',
            ]);
        }

        if ($sourceId === $destinationId) {
            throw ValidationException::withMessages([
                'destination_account_id' => 'Escolha contas diferentes.',
            ]);
        }

        return DB::transaction(function () use (
            $salonId,
            $userId,
            $data,
            $ip,
            $sourceId,
            $destinationId
        ) {
            $accounts = FinanceAccount::where('salon_id', $salonId)
                ->where('active', true)
                ->whereIn('id', [$sourceId, $destinationId])
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            if (!$accounts->has($sourceId) || !$accounts->has($destinationId)) {
                throw ValidationException::withMessages([
                    'source_account_id' => 'Uma ou ambas as contas não pertencem a este salão ou estão inativas.',
                ]);
            }

            $transfer = new FinanceTransfer();

            // O salão também é definido internamente nesta operação.
            $transfer->salon_id = $salonId;

            $transfer->fill([
                'source_account_id' => $sourceId,
                'destination_account_id' => $destinationId,
                'created_by' => $userId,
                'reference' => (string) Str::uuid(),
                'amount_cents' => (int) $data['amount_cents'],
                'transferred_at' => $data['transferred_at'] ?? now(),
                'description' => $data['description'] ?? null,
            ]);

            $transfer->save();

            // A transferência gera débito e crédito dentro da mesma transação.
            // Se qualquer registro falhar, toda a operação será revertida.
            $this->createAccountEntry(
                $salonId,
                $sourceId,
                'debit',
                'transfer',
                $transfer->id,
                (int) $transfer->amount_cents,
                $transfer->transferred_at,
                $transfer->description ?: 'Transferência entre contas',
                $userId
            );

            $this->createAccountEntry(
                $salonId,
                $destinationId,
                'credit',
                'transfer',
                $transfer->id,
                (int) $transfer->amount_cents,
                $transfer->transferred_at,
                $transfer->description ?: 'Transferência entre contas',
                $userId
            );

            $this->audit(
                $salonId,
                $userId,
                'transfer',
                $transfer->id,
                'created',
                null,
                $transfer->toArray(),
                $ip
            );

            return $transfer;
        });
    }

    public function reverseTransfer(
        int $salonId,
        int $userId,
        int $transferId,
        string $reason,
        ?string $ip = null
    ): FinanceTransfer {
        $reason = trim($reason);

        if ($reason === '' || mb_strlen($reason) > 190) {
            throw ValidationException::withMessages([
                'reason' => 'Informe um motivo para o estorno, com até 190 caracteres.',
            ]);
        }

        return DB::transaction(function () use (
            $salonId,
            $userId,
            $transferId,
            $reason,
            $ip
        ) {
            $transfer = FinanceTransfer::where('salon_id', $salonId)
                ->lockForUpdate()
                ->findOrFail($transferId);

            if ($transfer->reversed_at !== null) {
                throw ValidationException::withMessages([
                    'transfer' => 'Esta transferência já foi estornada.',
                ]);
            }

            $sourceId = (int) $transfer->source_account_id;
            $destinationId = (int) $transfer->destination_account_id;

            $accounts = FinanceAccount::where('salon_id', $salonId)
                ->whereIn('id', [$sourceId, $destinationId])
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            if (!$accounts->has($sourceId) || !$accounts->has($destinationId)) {
                throw ValidationException::withMessages([
                    'transfer' => 'Não foi possível localizar as duas contas desta transferência.',
                ]);
            }

            $sourceOriginalEntry = FinanceAccountEntry::where('salon_id', $salonId)
                ->where('account_id', $sourceId)
                ->where('source_type', 'transfer')
                ->where('source_id', $transfer->id)
                ->where('direction', 'debit')
                ->lockForUpdate()
                ->first();

            $destinationOriginalEntry = FinanceAccountEntry::where('salon_id', $salonId)
                ->where('account_id', $destinationId)
                ->where('source_type', 'transfer')
                ->where('source_id', $transfer->id)
                ->where('direction', 'credit')
                ->lockForUpdate()
                ->first();

            if (!$sourceOriginalEntry || !$destinationOriginalEntry) {
                throw ValidationException::withMessages([
                    'transfer' => 'Os lançamentos originais não foram encontrados. O estorno não foi realizado.',
                ]);
            }

            // Confere conta, direção e valor para impedir estorno de
            // lançamentos divergentes ou associados incorretamente.
            $expectedAmount = (int) $transfer->amount_cents;

            $entriesMatch =
                (int) $sourceOriginalEntry->account_id === $sourceId
                && $sourceOriginalEntry->direction === 'debit'
                && (int) $sourceOriginalEntry->amount_cents === $expectedAmount
                && (int) $destinationOriginalEntry->account_id === $destinationId
                && $destinationOriginalEntry->direction === 'credit'
                && (int) $destinationOriginalEntry->amount_cents === $expectedAmount;

            if (!$entriesMatch) {
                throw ValidationException::withMessages([
                    'transfer' => 'Os lançamentos não correspondem à transferência original. O estorno foi bloqueado.',
                ]);
            }

            $reversedAt = now();
            $amount = (int) $transfer->amount_cents;
            $description = 'Estorno da transferência #' . $transfer->id;

            // Devolve o valor à conta de origem.
            $this->createAccountEntry(
                $salonId,
                $sourceId,
                'credit',
                'transfer_reversal',
                $transfer->id,
                $amount,
                $reversedAt,
                $description,
                $userId,
                false,
                $sourceOriginalEntry->id
            );

            // Retira o valor da conta que recebeu a transferência.
            $this->createAccountEntry(
                $salonId,
                $destinationId,
                'debit',
                'transfer_reversal',
                $transfer->id,
                $amount,
                $reversedAt,
                $description,
                $userId,
                false,
                $destinationOriginalEntry->id
            );

            $before = $transfer->toArray();

            $transfer->reversed_at = $reversedAt;
            $transfer->reversed_by = $userId;
            $transfer->reversal_reason = $reason;
            $transfer->save();

            $this->audit(
                $salonId,
                $userId,
                'transfer',
                $transfer->id,
                'reversed',
                $before,
                $transfer->fresh()->toArray(),
                $ip
            );

            return $transfer->fresh();
        });
    }

}
