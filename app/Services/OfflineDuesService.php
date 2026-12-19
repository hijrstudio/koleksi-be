<?php

namespace App\Services;

use App\Models\Member;
use App\Models\MemberDue;
use App\Models\Payment;
use App\Models\User;
use App\Notifications\MembershipDuesRecorded;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * CMS → Detail Member → Riwayat Iuran: catat iuran yang dibayar di luar website (transfer / tunai) dan batalkan
 * pencatatan yang keliru.
 *
 * Nominal tidak bisa diubah admin: tagihan yang sudah ada memakai nominalnya, periode baru memakai iuran tahunan.
 * Iuran yang dicatat admin = status paid + payment_method cash/transfer + recorded_by (Laporan Transaksi
 * menampilkannya sebagai "Dicatat admin"). Hanya pencatatan seperti itu yang boleh dibatalkan (bukan QRIS / impor).
 */
class OfflineDuesService
{
    public const METHODS = ['transfer' => 'Transfer', 'cash' => 'Tunai'];

    public function __construct(private MembershipService $membership, private MembershipFees $fees) {}

    /**
     * Periode yang bisa dicatat: periode berikutnya (setelah masa aktif) + tagihan lain yang belum lunas
     * (mulai tahun pemutihan, kalau ada).
     *
     * @return Collection<int, array{start: string, label: string, amount: int, due: ?MemberDue}>
     */
    public function periodOptions(Member $member): Collection
    {
        $cutoff = $this->membership->arrearsCutoffYear();
        $unpaid = $member->dues()->where('status', MemberDue::UNPAID)
            ->when($cutoff, fn ($q, int $year) => $q->whereYear('period_start', '>=', $year))
            ->get();

        $options = $unpaid->mapWithKeys(fn (MemberDue $due) => [$due->period_start->toDateString() => [
            'start' => $due->period_start->toDateString(),
            'label' => $due->period_label,
            'amount' => $due->amount,
            'due' => $due,
        ]]);

        $renewal = $this->membership->renewalTerm($member);
        $key = $renewal->start->toDateString();
        if (! $options->has($key) && ! $member->dues()->whereDate('period_start', $renewal->start)->settled()->exists()) {
            $options[$key] = ['start' => $key, 'label' => $renewal->label(), 'amount' => $this->fees->forMember($member), 'due' => null];
        }

        return $options->sortKeys()->values();
    }

    /** Periode yang disarankan: periode berikutnya setelah masa aktif. */
    public function defaultPeriod(Member $member): string
    {
        return $this->membership->renewalTerm($member)->start->toDateString();
    }

    /** QRIS yang masih bisa dibayar member untuk tagihan ini (risiko bayar dobel kalau admin juga mencatat). */
    public function openQris(MemberDue $due): ?Payment
    {
        return Payment::query()->pending()
            ->where('member_id', $due->member_id)
            ->where(fn ($q) => $q->whereNull('expired_at')->orWhere('expired_at', '>', now()))
            ->whereHas('items', fn ($q) => $q->where('member_due_id', $due->id))
            ->latest('id')->first();
    }

    /**
     * @param  array{period_start: string, payment_method: string, paid_at: string, notes?: ?string, confirm_open_qris?: bool}  $data
     */
    public function record(Member $member, array $data, User $admin): MemberDue
    {
        $option = $this->periodOptions($member)->firstWhere('start', $data['period_start']);
        if (! $option) {
            throw ValidationException::withMessages(['period_start' => 'Periode ini tidak bisa dicatat (sudah lunas atau di luar periode yang ditagih).']);
        }

        $due = DB::transaction(function () use ($member, $data, $admin, $option) {
            Member::query()->whereKey($member->id)->lockForUpdate()->first();   // dua admin bersamaan

            $term = $this->membership->termForYear($member, Carbon::parse($option['start'])->year);
            $due = $this->membership->invoiceFor($member, $term);
            $due->refresh();
            if ($due->isSettled()) {
                throw ValidationException::withMessages(['period_start' => "Iuran periode {$due->period_label} sudah lunas."]);
            }

            $qris = $this->openQris($due);
            if ($qris && empty($data['confirm_open_qris'])) {
                throw ValidationException::withMessages(['confirm_open_qris' => "Member masih punya QRIS aktif untuk periode {$due->period_label} (berlaku sampai "
                    .$qris->expired_at?->timezone('Asia/Jakarta')->format('d M Y H:i').' WIB). Centang konfirmasi kalau pembayaran transfer/tunai sudah pasti diterima.']);
            }

            $method = self::METHODS[$data['payment_method']];
            $notes = trim('Dicatat admin ('.$method.')'.(filled($data['notes'] ?? null) ? ': '.trim($data['notes']) : ''));
            // Hari ini → jam sekarang (urutan Laporan Transaksi); tanggal lampau → pukul 12.00 WIB (tidak bergeser hari)
            $date = Carbon::parse($data['paid_at'], 'Asia/Jakarta');
            // Kolom datetime disimpan tanpa zona (UTC) → konversi dari WIB dulu
            $paidAt = $date->isSameDay(now('Asia/Jakarta')) ? now() : $date->setTime(12, 0)->utc();
            $this->membership->markPaid($due, $data['payment_method'], $paidAt, $admin, mb_substr($notes, 0, 500));

            $this->log($member, $admin, "Iuran {$due->period_label} dicatat lunas ({$method}) oleh admin");
            $this->membership->refreshStatus($member, null, $admin, "Iuran {$due->period_label} lunas (dicatat admin, {$method})");

            return $due->fresh();
        });

        $member->refresh()->notify(new MembershipDuesRecorded($due));

        return $due;
    }

    public function cancel(Member $member, MemberDue $due, string $reason, User $admin): MemberDue
    {
        return DB::transaction(function () use ($member, $due, $reason, $admin) {
            Member::query()->whereKey($member->id)->lockForUpdate()->first();
            $due = MemberDue::query()->whereKey($due->id)->where('member_id', $member->id)->lockForUpdate()->firstOrFail();

            if (! self::isCancellable($due)) {
                throw ValidationException::withMessages(['cancel' => 'Hanya iuran yang dicatat admin (transfer/tunai) yang bisa dibatalkan.']);
            }

            $note = 'Pencatatan '.(self::METHODS[$due->payment_method] ?? $due->payment_method).' dibatalkan '.$admin->name
                .' ('.now('Asia/Jakarta')->format('d M Y H:i').'): '.trim($reason);
            $due->update([
                'status' => MemberDue::UNPAID,
                'payment_method' => null,
                'paid_at' => null,
                'recorded_by' => null,
                'notes' => mb_substr($note, 0, 500),
            ]);

            $this->log($member, $admin, "Pencatatan iuran {$due->period_label} dibatalkan: ".trim($reason));
            $this->membership->refreshStatus($member, null, $admin, "Pencatatan iuran {$due->period_label} dibatalkan admin");

            return $due;
        });
    }

    public static function isCancellable(MemberDue $due): bool
    {
        return $due->status === MemberDue::PAID
            && array_key_exists((string) $due->payment_method, self::METHODS)
            && $due->recorded_by !== null;
    }

    private function log(Member $member, User $admin, string $reason): void
    {
        $member->statusLogs()->create([
            'from_status' => $member->status,
            'to_status' => $member->status,
            'mode' => $member->status_mode,
            'reason' => mb_substr($reason, 0, 480),
            'changed_by' => $admin->id,
        ]);
    }
}
