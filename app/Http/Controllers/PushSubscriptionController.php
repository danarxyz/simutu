<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\PushSubscription;
use App\Rules\PushEndpoint;
use App\Services\WebPushService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class PushSubscriptionController extends Controller
{
    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'endpoint' => ['required', 'string', 'max:500', new PushEndpoint],
            // Kunci dikirim base64url oleh peramban. Batasi ke abjad itu supaya
            // nilai sembarang tidak tersimpan lalu menggagalkan enkripsi saat kirim.
            'keys.p256dh' => ['required', 'string', 'max:255', 'regex:/^[A-Za-z0-9_-]+=*$/'],
            'keys.auth' => ['required', 'string', 'max:255', 'regex:/^[A-Za-z0-9_-]+=*$/'],
            'content_encoding' => ['nullable', 'string', 'in:aesgcm,aes128gcm'],
        ]);

        // Batasi jumlah perangkat per pengguna. Tanpa ini satu akun yang dipakai
        // berkeliling bisa menumpuk ratusan baris, dan setiap pengingat berubah
        // jadi ratusan permintaan keluar.
        $this->pruneOldestDevices(Auth::id(), $data['endpoint']);

        // Satu endpoint hanya boleh dimiliki satu user. Kalau perangkat berpindah
        // tangan (operator berganti di HP dinas), langganan lama harus ikut pindah,
        // bukan menggandakan baris dan mengirim notifikasi ke orang yang salah.
        PushSubscription::updateOrCreate(
            ['endpoint' => $data['endpoint']],
            [
                'user_id' => Auth::id(),
                'p256dh' => $data['keys']['p256dh'],
                'auth' => $data['keys']['auth'],
                'content_encoding' => $data['content_encoding'] ?? 'aesgcm',
                'device_label' => substr((string) $request->userAgent(), 0, 255),
                'last_used_at' => now(),
            ],
        );

        return response()->json(['ok' => true]);
    }

    /** Sisakan MAX_DEVICES-1 slot supaya langganan baru selalu muat. */
    private function pruneOldestDevices(int $userId, string $incomingEndpoint): void
    {
        $keep = PushSubscription::MAX_DEVICES_PER_USER - 1;

        $obsolete = PushSubscription::query()
            ->where('user_id', $userId)
            ->where('endpoint', '!=', $incomingEndpoint)
            ->orderByDesc('last_used_at')
            ->orderByDesc('id')
            ->skip($keep)
            ->take(100)
            ->pluck('id');

        if ($obsolete->isNotEmpty()) {
            PushSubscription::query()->whereIn('id', $obsolete)->delete();
        }
    }

    public function destroy(Request $request): JsonResponse
    {
        $data = $request->validate([
            'endpoint' => ['required', 'string', 'max:500'],
        ]);

        PushSubscription::query()
            ->where('user_id', Auth::id())
            ->where('endpoint', $data['endpoint'])
            ->delete();

        return response()->json(['ok' => true]);
    }

    public function test(WebPushService $service): JsonResponse
    {
        $sent = $service->sendToUser(Auth::user(), [
            'title' => 'Notifikasi aktif',
            'body' => 'Perangkat ini siap menerima pengingat dari SIMUTU.',
            'tag' => 'simutu-test',
            'url' => '/',
        ], ttl: 60);

        return response()->json(['ok' => $sent > 0, 'sent' => $sent]);
    }
}
