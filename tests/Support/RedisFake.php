<?php

declare(strict_types=1);

namespace Tests\Support;

/**
 * Pengganti in-memory untuk facade Redis selama pengujian.
 *
 * Cache, session, dan queue sudah diarahkan ke driver array/sync lewat
 * phpunit.xml, tapi layanan WhatsApp memanggil facade `Redis` langsung
 * (breaker, kuota, cooldown, metrik, status device). Panggilan itu menembus
 * ke Redis sungguhan, dan itu menimbulkan tiga masalah sekaligus:
 *
 *  1. State bocor antar test. `Cache::store('redis')->flush()` di TestCase
 *     tidak menyentuhnya, jadi test yang membuka circuit breaker membuat
 *     test setelahnya gagal — tergantung urutan eksekusi.
 *  2. Test menulis ke REDIS_DB=1, yang menurut tabel alokasi shared-infra
 *     adalah cache milik Sistem SDM, bukan milik SIMUTU.
 *  3. CI tidak menjalankan service Redis sama sekali, jadi setiap test yang
 *     menyentuh WhatsApp mati dengan RedisException.
 *
 * Hanya perintah yang benar-benar dipakai kode yang diimplementasikan. Nilai
 * baliknya mengikuti PhpRedisConnection milik Laravel, bukan phpredis mentah:
 * key yang tidak ada mengembalikan null, bukan false.
 *
 * ponytail: tanpa dukungan pipeline, transaksi, atau tipe selain string dan
 * counter. Tambahkan saat ada kode yang benar-benar memerlukannya.
 */
class RedisFake
{
    /** @var array<string, string> */
    private array $values = [];

    /** @var array<string, int> timestamp kedaluwarsa, key yang absen berarti abadi */
    private array $expiries = [];

    public function get(string $key): ?string
    {
        $this->forgetIfExpired($key);

        return $this->values[$key] ?? null;
    }

    /**
     * @param  array<int, mixed>  $options  varian phpredis: 'EX', 300, 'NX'
     */
    public function set(string $key, mixed $value, ...$options): bool
    {
        $this->forgetIfExpired($key);

        $flags = array_map(
            static fn ($option): string => is_string($option) ? strtoupper($option) : (string) $option,
            $options,
        );

        if (in_array('NX', $flags, true) && array_key_exists($key, $this->values)) {
            return false;
        }

        if (in_array('XX', $flags, true) && ! array_key_exists($key, $this->values)) {
            return false;
        }

        $this->values[$key] = (string) $value;
        unset($this->expiries[$key]);

        $ttlPosition = array_search('EX', $flags, true);

        if ($ttlPosition !== false && isset($options[$ttlPosition + 1])) {
            $this->expiries[$key] = time() + (int) $options[$ttlPosition + 1];
        }

        return true;
    }

    public function setex(string $key, int $seconds, mixed $value): bool
    {
        $this->values[$key] = (string) $value;
        $this->expiries[$key] = time() + $seconds;

        return true;
    }

    public function incr(string $key): int
    {
        $this->forgetIfExpired($key);

        // Redis mempertahankan TTL saat increment, jadi $expiries tidak disentuh.
        $next = (int) ($this->values[$key] ?? 0) + 1;
        $this->values[$key] = (string) $next;

        return $next;
    }

    public function expire(string $key, int $seconds): bool
    {
        $this->forgetIfExpired($key);

        if (! array_key_exists($key, $this->values)) {
            return false;
        }

        $this->expiries[$key] = time() + $seconds;

        return true;
    }

    public function exists(string ...$keys): int
    {
        $found = 0;

        foreach ($keys as $key) {
            $this->forgetIfExpired($key);

            if (array_key_exists($key, $this->values)) {
                $found++;
            }
        }

        return $found;
    }

    /**
     * @param  array<int, string>  $keys
     * @return array<int, string|null>
     */
    public function mget(array $keys): array
    {
        return array_map(fn (string $key): ?string => $this->get($key), $keys);
    }

    public function del(string|array ...$keys): int
    {
        $deleted = 0;

        foreach (is_array($keys[0] ?? null) ? $keys[0] : $keys as $key) {
            $this->forgetIfExpired($key);

            if (array_key_exists($key, $this->values)) {
                unset($this->values[$key], $this->expiries[$key]);
                $deleted++;
            }
        }

        return $deleted;
    }

    /**
     * -2 kalau key tidak ada, -1 kalau ada tapi tanpa kedaluwarsa, mengikuti Redis.
     */
    public function ttl(string $key): int
    {
        $this->forgetIfExpired($key);

        if (! array_key_exists($key, $this->values)) {
            return -2;
        }

        if (! isset($this->expiries[$key])) {
            return -1;
        }

        return max(0, $this->expiries[$key] - time());
    }

    /**
     * @return array<int, string>
     */
    public function keys(string $pattern): array
    {
        $regex = '/^'.str_replace(['\*', '\?'], ['.*', '.'], preg_quote($pattern, '/')).'$/';

        return array_values(array_filter(
            array_keys($this->values),
            function (string $key) use ($regex): bool {
                $this->forgetIfExpired($key);

                return array_key_exists($key, $this->values) && preg_match($regex, $key) === 1;
            },
        ));
    }

    public function flushdb(): bool
    {
        $this->values = [];
        $this->expiries = [];

        return true;
    }

    private function forgetIfExpired(string $key): void
    {
        if (isset($this->expiries[$key]) && $this->expiries[$key] <= time()) {
            unset($this->values[$key], $this->expiries[$key]);
        }
    }
}
