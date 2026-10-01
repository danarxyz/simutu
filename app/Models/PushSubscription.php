<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['user_id', 'endpoint', 'p256dh', 'auth', 'content_encoding', 'device_label', 'last_used_at'])]
class PushSubscription extends Model
{
    use HasFactory;

    /**
     * Batas perangkat per pengguna. Operator biasanya punya HP dan satu PC unit;
     * angka ini memberi ruang untuk ganti perangkat tanpa membiarkan satu akun
     * menumpuk langganan tak terbatas.
     */
    public const MAX_DEVICES_PER_USER = 5;

    /**
     * p256dh dan auth adalah kunci enkripsi. Siapa pun yang memilikinya bisa
     * mengirim notifikasi ke perangkat tersebut, jadi jangan sampai ikut terbawa
     * ke respons JSON, log aktivitas, atau payload debug.
     *
     * @var array<int, string>
     */
    protected $hidden = ['p256dh', 'auth', 'endpoint'];

    protected function casts(): array
    {
        return [
            'last_used_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
