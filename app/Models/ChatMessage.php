<?php

namespace OGame\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 *
 *
 * @property int $id
 * @property int|null $sender_id
 * @property int|null $recipient_id
 * @property int|null $alliance_id
 * @property string|null $channel
 * @property string|null $sender_name
 * @property string $message
 * @property int|null $reply_to_id
 * @property Carbon|null $read_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property Carbon|null $deleted_at
 * @property-read User $sender
 * @property-read User|null $recipient
 * @property-read Alliance|null $alliance
 * @property-read ChatMessage|null $replyTo
 * @method static Builder|ChatMessage newModelQuery()
 * @method static Builder|ChatMessage newQuery()
 * @method static Builder|ChatMessage query()
 * @mixin \Eloquent
 */
#[Fillable([
    'sender_id',
    'recipient_id',
    'alliance_id',
    'channel',
    'sender_name',
    'message',
    'reply_to_id',
    'read_at',
])]
class ChatMessage extends Model
{
    use HasFactory;
    use SoftDeletes;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'read_at' => 'datetime',
        ];
    }

    /**
     * 引用必须属于当前会话；历史非法引用也不能通过详情或广播泄露。
     */
    public function visibleReply(): ?self
    {
        if (!$this->reply_to_id || $this->channel === 'public') return null;
        $reply = $this->replyTo;
        if (!$reply || $reply->channel === 'public') return null;
        if ($this->alliance_id) {
            return (int)$reply->alliance_id === (int)$this->alliance_id && !$reply->recipient_id ? $reply : null;
        }
        if (!$this->sender_id || !$this->recipient_id || $reply->alliance_id) return null;
        $pair = [(int)$this->sender_id, (int)$this->recipient_id];
        $other = [(int)$reply->sender_id, (int)$reply->recipient_id];
        sort($pair);
        sort($other);
        return $pair === $other ? $reply : null;
    }

    /**
     * Get the sender of the message.
     */
    public function sender(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sender_id');
    }

    /**
     * Get the recipient of the message (for direct messages).
     */
    public function recipient(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recipient_id');
    }

    /**
     * Get the alliance (for alliance chat messages).
     */
    public function alliance(): BelongsTo
    {
        return $this->belongsTo(Alliance::class, 'alliance_id');
    }

    /**
     * Get the message this is a reply to.
     */
    public function replyTo(): BelongsTo
    {
        return $this->belongsTo(ChatMessage::class, 'reply_to_id');
    }
}
