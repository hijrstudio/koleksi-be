<?php

namespace App\Notifications;

use App\Models\ForumDiscussion;
use App\Models\Member;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

/**
 * Lonceng website (tanpa e-mail): member lain membuat diskusi baru di forum. Dikirim massal oleh
 * App\Jobs\NotifyMembersOfNewDiscussion (satu job, bukan satu job per member).
 */
class ForumDiscussionPublished extends Notification
{
    use Queueable;

    public function __construct(public readonly ForumDiscussion $discussion, public readonly string $actor) {}

    /** @return list<string> */
    public function via(Member $notifiable): array
    {
        return ['database'];
    }

    /** @return array<string, mixed> */
    public function toArray(Member $notifiable): array
    {
        return [
            'type' => 'forum.discussion_new',
            'title' => 'Diskusi baru di forum',
            'message' => "{$this->actor} membuat diskusi \"{$this->discussion->title}\".",
            'actor_name' => $this->actor,
            'discussion_slug' => $this->discussion->slug,
            'discussion_title' => $this->discussion->title,
        ];
    }
}
