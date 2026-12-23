<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\DonationInstruction;
use App\Models\FundAccount;
use App\Models\MediaAsset;
use App\Models\Mosque;
use App\Models\User;
use App\Services\Audit\AuditLogService;
use App\Services\Display\DisplaySnapshotService;
use App\Services\Media\MediaProcessingService;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class DonationInstructionController extends Controller
{
    public function __construct(
        private readonly AuditLogService $audit,
        private readonly DisplaySnapshotService $snapshotService,
        private readonly MediaProcessingService $mediaService,
    ) {}

    public function index(Request $request): View
    {
        /** @var Mosque $mosque */
        $mosque = $request->attributes->get('currentMosque');

        $instructions = DonationInstruction::query()
            ->forMosque($mosque->id)
            ->with(['fundAccount', 'qrisMedia', 'verifier', 'approver'])
            ->orderByDesc('created_at')
            ->get();

        $accounts = FundAccount::query()->forMosque($mosque->id)->where('is_active', true)->orderBy('name')->get();
        $qrisAssets = MediaAsset::query()->forMosque($mosque->id)->where('status', 'approved')->whereIn('kind', ['image', 'qris'])->orderByDesc('created_at')->get();

        return view('admin.finance.donation-instructions', [
            'instructions' => $instructions,
            'accounts' => $accounts,
            'qrisAssets' => $qrisAssets,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        /** @var Mosque $mosque */
        $mosque = $request->attributes->get('currentMosque');
        /** @var User $user */
        $user = $request->user();
        abort_unless($user->hasPermission('donation.manage', $mosque->id), 403);

        $validated = $this->validateInstruction($request, $mosque);
        $tz = $mosque->timezone ?: 'Asia/Jakarta';

        $instruction = DonationInstruction::query()->create([
            'mosque_id' => $mosque->id,
            'fund_account_id' => $validated['fund_account_id'],
            'recipient_name' => trim($validated['recipient_name']),
            'bank_name' => $validated['bank_name'] ?? null,
            'account_number_encrypted' => $validated['account_number'] ?? null,
            'account_holder' => $validated['account_holder'] ?? null,
            'qris_media_id' => $validated['qris_media_id'] ?? null,
            'purpose' => $validated['purpose'],
            'instruction_text' => $validated['instruction_text'] ?? null,
            'is_pinned_qris' => $request->boolean('is_pinned_qris'),
            'status' => 'draft',
            'starts_at' => CarbonImmutable::parse($validated['starts_at'], $tz)->utc(),
            'ends_at' => isset($validated['ends_at']) && $validated['ends_at'] !== ''
                ? CarbonImmutable::parse($validated['ends_at'], $tz)->utc()
                : null,
        ]);

        $this->mediaService->syncUsage($instruction->qris_media_id, DonationInstruction::class, $instruction->id, 'qris');
        $this->audit->record('donation.created', $mosque->id, $user, target: $instruction, after: [
            'recipient_name' => $instruction->recipient_name,
            'purpose' => $instruction->purpose,
            'bank_name' => $instruction->bank_name,
        ]);

        return back()->with('status', 'Instruksi donasi disimpan. Memerlukan verifikasi Bendahara dan persetujuan Super Admin sebelum tampil di TV.');
    }

    public function update(Request $request, DonationInstruction $donationInstruction): RedirectResponse
    {
        /** @var Mosque $mosque */
        $mosque = $request->attributes->get('currentMosque');
        /** @var User $user */
        $user = $request->user();
        abort_unless($donationInstruction->mosque_id === $mosque->id, 404);
        abort_unless($user->hasPermission('donation.manage', $mosque->id), 403);

        $validated = $this->validateInstruction($request, $mosque);
        $tz = $mosque->timezone ?: 'Asia/Jakarta';
        $before = $donationInstruction->only(['recipient_name', 'bank_name', 'account_holder', 'qris_media_id', 'purpose', 'status']);

        // Per PRD 7.7: Any change to QRIS/account/recipient requires re-verification and re-approval!
        $donationInstruction->update([
            'fund_account_id' => $validated['fund_account_id'],
            'recipient_name' => trim($validated['recipient_name']),
            'bank_name' => $validated['bank_name'] ?? null,
            'account_number_encrypted' => isset($validated['account_number']) && $validated['account_number'] !== ''
                ? $validated['account_number']
                : $donationInstruction->account_number_encrypted,
            'account_holder' => $validated['account_holder'] ?? null,
            'qris_media_id' => $validated['qris_media_id'] ?? null,
            'purpose' => $validated['purpose'],
            'instruction_text' => $validated['instruction_text'] ?? null,
            'is_pinned_qris' => $request->boolean('is_pinned_qris'),
            'status' => 'draft',
            'verified_by' => null,
            'verified_at' => null,
            'approved_by' => null,
            'approved_at' => null,
            'starts_at' => CarbonImmutable::parse($validated['starts_at'], $tz)->utc(),
            'ends_at' => isset($validated['ends_at']) && $validated['ends_at'] !== ''
                ? CarbonImmutable::parse($validated['ends_at'], $tz)->utc()
                : null,
        ]);

        $this->mediaService->syncUsage($donationInstruction->qris_media_id, DonationInstruction::class, $donationInstruction->id, 'qris');
        $this->audit->record('donation.updated_requires_reapproval', $mosque->id, $user, target: $donationInstruction, before: $before, after: $donationInstruction->only(['recipient_name', 'bank_name', 'account_holder', 'purpose', 'status']));
        $this->snapshotService->publish($mosque, $user);

        return back()->with('status', 'Perubahan disimpan. Verifikasi dan persetujuan ulang diperlukan sebelum kembali tampil di TV.');
    }

    public function verify(Request $request, DonationInstruction $donationInstruction): RedirectResponse
    {
        /** @var Mosque $mosque */
        $mosque = $request->attributes->get('currentMosque');
        /** @var User $user */
        $user = $request->user();
        abort_unless($donationInstruction->mosque_id === $mosque->id, 404);
        abort_unless($user->hasPermission('donation.manage', $mosque->id), 403);

        $donationInstruction->update([
            'verified_by' => $user->id,
            'verified_at' => now()->utc(),
            'status' => 'pending_approval',
        ]);

        $this->audit->record('donation.verified', $mosque->id, $user, target: $donationInstruction);

        return back()->with('status', 'Instruksi donasi diverifikasi. Menunggu persetujuan akhir untuk publikasi TV.');
    }

    public function approve(Request $request, DonationInstruction $donationInstruction): RedirectResponse
    {
        /** @var Mosque $mosque */
        $mosque = $request->attributes->get('currentMosque');
        /** @var User $user */
        $user = $request->user();
        abort_unless($donationInstruction->mosque_id === $mosque->id, 404);
        abort_unless($user->hasPermission('donation.approve', $mosque->id), 403);

        if ($donationInstruction->verified_at === null) {
            return back()->with('error', 'Instruksi donasi harus diverifikasi terlebih dahulu sebelum disetujui.');
        }

        $donationInstruction->update([
            'approved_by' => $user->id,
            'approved_at' => now()->utc(),
            'status' => 'published',
        ]);

        $this->audit->record('donation.approved_and_published', $mosque->id, $user, target: $donationInstruction);
        $this->snapshotService->publish($mosque, $user);

        return back()->with('status', __('masjid.messages.published_live'));
    }

    /**
     * @return array<string, mixed>
     */
    private function validateInstruction(Request $request, Mosque $mosque): array
    {
        return $request->validate([
            'fund_account_id' => ['required', Rule::exists('fund_accounts', 'id')->where('mosque_id', $mosque->id)],
            'recipient_name' => ['required', 'string', 'max:160'],
            'bank_name' => ['nullable', 'string', 'max:80'],
            'account_number' => ['nullable', 'string', 'max:60'],
            'account_holder' => ['required_with:account_number', 'nullable', 'string', 'max:160'],
            'qris_media_id' => ['nullable', Rule::exists('media_assets', 'id')->where('mosque_id', $mosque->id)->where('status', 'approved')->whereIn('kind', ['image', 'qris'])],
            'purpose' => ['required', 'in:operational,development,social,ziswaf,ramadan,qurban,other'],
            'instruction_text' => ['nullable', 'string', 'max:300'],
            'starts_at' => ['required', 'date'],
            'ends_at' => ['nullable', 'date', 'after:starts_at'],
        ]);
    }
}
