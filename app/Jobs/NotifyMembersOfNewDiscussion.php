<?php

namespace App\Jobs;

use App\Models\ForumDiscussion;
use App\Models\Member;
use App\Notifications\ForumDiscussionPublished;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Notification;

/**
 * Diskusi baru dari member → lonceng ke semua member lain. Dijalankan di antrean supaya member yang membuat
 * diskusi tidak menunggu.
 *
 * Penerima: anggota resmi yang PERNAH login (last_login_at) — member impor yang belum pernah login tidak dikirimi,
 * supaya tidak menumpuk puluhan notifikasi lama saat pertama kali masuk. Penulis diskusi tidak ikut.
 * Diskusi yang keburu disembunyikan / dihapus admin sebelum job jalan → tidak dikirim.
 */
class NotifyMembersOfNewDiscussion implements ShouldQueue
{
    use Queueable;

    private const CHUNK = 200;

    public int $tries = 3;

    public function __construct(public readonly int $discussionId) {}

    public function handle(): void
    {
        $discussion = ForumDiscussion::query()->find($this->discussionId);
        if (! $discussion || $discussion->status !== ForumDiscussion::PUBLISHED || ! $discussion->member_id) {
            return;
        }

        $notification = new ForumDiscussionPublished($discussion, $discussion->authorPayload()['name']);

        Member::query()->registered()
            ->whereNotNull('last_login_at')
            ->whereKeyNot($discussion->member_id)
            // Kalau job diulang (gagal di tengah), member yang sudah menerima tidak dikirimi lagi
            ->whereDoesntHave('notifications', fn ($q) => $q->where('type', ForumDiscussionPublished::class)
                ->where('data->discussion_slug', $discussion->slug))
            ->select('id')
            ->chunkById(self::CHUNK, fn (Collection $members) => Notification::sendNow($members, $notification));
    }
}
