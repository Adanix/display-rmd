<?php

namespace App\Services\Finance;

use App\Enums\FinanceEntryStatus;
use App\Enums\FinanceEntryType;
use App\Models\FinanceEntry;
use App\Models\FundAccount;
use App\Models\Mosque;
use App\Models\User;
use App\Services\Audit\AuditLogService;
use App\Services\Media\MediaProcessingService;
use App\Support\IdrFormatter;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

class FinanceLedgerService
{
    private const MAX_DECIMAL_AMOUNT = '9999999999999.99';

    public function __construct(
        private readonly AuditLogService $audit,
        private readonly MediaProcessingService $mediaService,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function createDraft(Mosque $mosque, array $data, User $actor): FinanceEntry
    {
        $account = FundAccount::query()
            ->forMosque($mosque->id)
            ->where('id', $data['fund_account_id'])
            ->firstOrFail();

        if (! $account->is_active) {
            throw new ConflictHttpException('Rekening dana tidak aktif dan tidak dapat menerima entri baru.');
        }

        $entryType = $data['entry_type'] instanceof FinanceEntryType
            ? $data['entry_type']
            : FinanceEntryType::from((string) $data['entry_type']);

        if ($entryType === FinanceEntryType::Reversal) {
            throw new InvalidArgumentException('Reversal entries must be created via reverseEntry().');
        }

        $normalizedAmount = IdrFormatter::normalizeDecimal((string) $data['amount']);

        if (bccomp($normalizedAmount, '0.00', 2) <= 0) {
            throw new InvalidArgumentException('Amount must be greater than zero.');
        }

        if (bccomp($normalizedAmount, self::MAX_DECIMAL_AMOUNT, 2) > 0) {
            throw new InvalidArgumentException('Nominal transaksi melebihi batas maksimum yang didukung sistem.');
        }

        $idempotencyKey = is_string($data['idempotency_key'] ?? null) && trim($data['idempotency_key']) !== ''
            ? trim($data['idempotency_key'])
            : 'fin-'.Str::ulid()->toBase32();

        $existing = FinanceEntry::query()
            ->forMosque($mosque->id)
            ->where('idempotency_key', $idempotencyKey)
            ->first();

        if ($existing !== null) {
            return $existing;
        }

        $occurredAt = $data['occurred_at'] instanceof CarbonImmutable
            ? $data['occurred_at']->utc()
            : CarbonImmutable::parse((string) $data['occurred_at'], $mosque->timezone)->utc();

        $entry = FinanceEntry::query()->create([
            'mosque_id' => $mosque->id,
            'fund_account_id' => $account->id,
            'entry_type' => $entryType,
            'amount' => $normalizedAmount,
            'currency' => 'IDR',
            'occurred_at' => $occurredAt,
            'reference' => isset($data['reference']) ? trim((string) $data['reference']) : null,
            'description' => trim((string) $data['description']),
            'counterparty_label' => isset($data['counterparty_label']) && trim((string) $data['counterparty_label']) !== ''
                ? trim((string) $data['counterparty_label'])
                : null,
            'public_donor_consent' => (bool) ($data['public_donor_consent'] ?? false),
            'attachment_media_id' => $data['attachment_media_id'] ?? null,
            'status' => FinanceEntryStatus::Draft,
            'created_by' => $actor->id,
            'idempotency_key' => $idempotencyKey,
        ]);

        if ($entry->attachment_media_id !== null) {
            $this->mediaService->syncUsage($entry->attachment_media_id, FinanceEntry::class, $entry->id, 'attachment');
        }

        $this->audit->record(
            action: 'finance.entry_draft_created',
            mosqueId: $mosque->id,
            actorUser: $actor,
            target: $entry,
            after: [
                'fund_account_id' => $entry->fund_account_id,
                'entry_type' => $entry->entry_type->value,
                'amount' => $entry->amount,
                'status' => $entry->status->value,
            ],
        );

        return $entry;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function updateDraft(FinanceEntry $entry, array $data, User $actor): FinanceEntry
    {
        return DB::transaction(function () use ($entry, $data, $actor): FinanceEntry {
            /** @var FinanceEntry $locked */
            $locked = FinanceEntry::query()
                ->whereKey($entry->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($locked->status !== FinanceEntryStatus::Draft) {
                throw new ConflictHttpException(__('masjid.messages.finance_locked'));
            }

            $before = $locked->only(['fund_account_id', 'entry_type', 'amount', 'description', 'reference', 'occurred_at']);

            if (isset($data['fund_account_id'])) {
                $account = FundAccount::query()
                    ->forMosque($locked->mosque_id)
                    ->where('id', $data['fund_account_id'])
                    ->firstOrFail();

                if (! $account->is_active) {
                    throw new ConflictHttpException('Rekening dana tidak aktif.');
                }
                $locked->fund_account_id = $account->id;
            }

            if (isset($data['entry_type'])) {
                $type = $data['entry_type'] instanceof FinanceEntryType
                    ? $data['entry_type']
                    : FinanceEntryType::from((string) $data['entry_type']);
                if ($type === FinanceEntryType::Reversal) {
                    throw new InvalidArgumentException('Cannot change draft into reversal.');
                }
                $locked->entry_type = $type;
            }

            if (isset($data['amount'])) {
                $normalizedAmount = IdrFormatter::normalizeDecimal((string) $data['amount']);
                if (bccomp($normalizedAmount, '0.00', 2) <= 0) {
                    throw new InvalidArgumentException('Amount must be greater than zero.');
                }
                if (bccomp($normalizedAmount, self::MAX_DECIMAL_AMOUNT, 2) > 0) {
                    throw new InvalidArgumentException('Nominal transaksi melebihi batas maksimum yang didukung sistem.');
                }
                $locked->amount = $normalizedAmount;
            }

            if (isset($data['occurred_at'])) {
                $locked->occurred_at = CarbonImmutable::parse((string) $data['occurred_at'], $locked->mosque->timezone)->utc();
            }

            if (array_key_exists('description', $data)) {
                $locked->description = trim((string) $data['description']);
            }

            if (array_key_exists('reference', $data)) {
                $locked->reference = $data['reference'] !== null ? trim((string) $data['reference']) : null;
            }

            if (array_key_exists('counterparty_label', $data)) {
                $locked->counterparty_label = $data['counterparty_label'] !== null && trim((string) $data['counterparty_label']) !== ''
                    ? trim((string) $data['counterparty_label'])
                    : null;
            }

            if (array_key_exists('public_donor_consent', $data)) {
                $locked->public_donor_consent = (bool) $data['public_donor_consent'];
            }

            if (array_key_exists('attachment_media_id', $data)) {
                $locked->attachment_media_id = $data['attachment_media_id'];
            }

            $locked->save();

            if (array_key_exists('attachment_media_id', $data)) {
                $this->mediaService->syncUsage($locked->attachment_media_id, FinanceEntry::class, $locked->id, 'attachment');
            }

            $this->audit->record(
                action: 'finance.entry_draft_updated',
                mosqueId: $locked->mosque_id,
                actorUser: $actor,
                target: $locked,
                before: $before,
                after: $locked->only(['fund_account_id', 'entry_type', 'amount', 'description', 'reference', 'occurred_at']),
            );

            return $locked;
        });
    }

    public function deleteDraft(FinanceEntry $entry, User $actor): void
    {
        DB::transaction(function () use ($entry, $actor): void {
            /** @var FinanceEntry $locked */
            $locked = FinanceEntry::query()
                ->whereKey($entry->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($locked->status !== FinanceEntryStatus::Draft) {
                throw new ConflictHttpException(__('masjid.messages.finance_locked'));
            }

            $snapshot = $locked->only(['id', 'fund_account_id', 'entry_type', 'amount', 'description']);
            $mosqueId = $locked->mosque_id;
            $entryId = $locked->id;

            $this->mediaService->syncUsage(null, FinanceEntry::class, $entryId, 'attachment');
            $locked->delete();

            $this->audit->record(
                action: 'finance.entry_draft_deleted',
                mosqueId: $mosqueId,
                actorUser: $actor,
                target: FinanceEntry::class,
                targetId: $entryId,
                before: $snapshot,
            );
        });
    }

    public function postDraft(FinanceEntry $entry, User $actor): FinanceEntry
    {
        return DB::transaction(function () use ($entry, $actor): FinanceEntry {
            /** @var FinanceEntry $locked */
            $locked = FinanceEntry::query()
                ->where('id', $entry->id)
                ->lockForUpdate()
                ->firstOrFail();

            /** @var FundAccount $account */
            $account = FundAccount::query()
                ->where('id', $locked->fund_account_id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($locked->status === FinanceEntryStatus::Posted) {
                return $locked;
            }

            if ($locked->status !== FinanceEntryStatus::Draft) {
                throw new ConflictHttpException(__('masjid.messages.finance_locked'));
            }

            if (! $account->is_active) {
                throw new ConflictHttpException('Rekening dana sudah dinonaktifkan.');
            }

            if (bccomp((string) $locked->amount, '0.00', 2) <= 0) {
                throw new InvalidArgumentException('Amount must be positive.');
            }

            $locked->status = FinanceEntryStatus::Posted;
            $locked->posted_by = $actor->id;
            $locked->posted_at = now()->utc();
            $locked->save();

            $this->audit->record(
                action: 'finance.entry_posted',
                mosqueId: $locked->mosque_id,
                actorUser: $actor,
                target: $locked,
                before: ['status' => FinanceEntryStatus::Draft->value],
                after: [
                    'status' => FinanceEntryStatus::Posted->value,
                    'fund_account_id' => $locked->fund_account_id,
                    'entry_type' => $locked->entry_type->value,
                    'amount' => $locked->amount,
                    'posted_at' => $locked->posted_at->toIso8601String(),
                ],
            );

            return $locked;
        });
    }

    public function reverseEntry(FinanceEntry $entry, string $reason, User $actor, ?string $idempotencyKey = null): FinanceEntry
    {
        $cleanReason = trim($reason);

        if (mb_strlen($cleanReason) < 10) {
            throw new InvalidArgumentException('Alasan pembalikan minimal 10 karakter.');
        }

        return DB::transaction(function () use ($entry, $cleanReason, $actor, $idempotencyKey): FinanceEntry {
            /** @var FinanceEntry $locked */
            $locked = FinanceEntry::query()
                ->where('id', $entry->id)
                ->lockForUpdate()
                ->firstOrFail();

            FundAccount::query()
                ->where('id', $locked->fund_account_id)
                ->lockForUpdate()
                ->firstOrFail();

            $existingReversal = FinanceEntry::query()
                ->where('reversal_of_id', $locked->id)
                ->first();

            if ($existingReversal !== null) {
                if ($idempotencyKey !== null && $existingReversal->idempotency_key === $idempotencyKey) {
                    return $existingReversal;
                }

                throw new ConflictHttpException('Entri ini sudah pernah dibalik sebelumnya.');
            }

            if ($locked->status !== FinanceEntryStatus::Posted) {
                throw new ConflictHttpException('Hanya entri berstatus diposting yang dapat dibalik.');
            }

            if ($locked->entry_type === FinanceEntryType::Reversal) {
                throw new ConflictHttpException('Entri pembalikan tidak dapat dibalik ulang.');
            }

            $locked->status = FinanceEntryStatus::Reversed;
            $locked->save();

            $reversalKey = $idempotencyKey ?: 'rev-'.$locked->id;

            $reversal = FinanceEntry::query()->create([
                'mosque_id' => $locked->mosque_id,
                'fund_account_id' => $locked->fund_account_id,
                'entry_type' => FinanceEntryType::Reversal,
                'amount' => $locked->amount,
                'currency' => $locked->currency,
                'occurred_at' => now()->utc(),
                'reference' => $locked->reference,
                'description' => Str::limit("Pembalikan: {$locked->description}", 240, ''),
                'status' => FinanceEntryStatus::Posted,
                'created_by' => $actor->id,
                'posted_by' => $actor->id,
                'posted_at' => now()->utc(),
                'reversal_of_id' => $locked->id,
                'reversal_reason' => $cleanReason,
                'idempotency_key' => $reversalKey,
            ]);

            $this->audit->record(
                action: 'finance.entry_reversed',
                mosqueId: $locked->mosque_id,
                actorUser: $actor,
                target: $locked,
                before: ['status' => FinanceEntryStatus::Posted->value],
                after: [
                    'status' => FinanceEntryStatus::Reversed->value,
                    'reversal_entry_id' => $reversal->id,
                    'reversal_reason' => $cleanReason,
                    'amount' => $locked->amount,
                ],
            );

            return $reversal;
        });
    }
}
