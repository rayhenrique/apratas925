<?php

namespace App\Services;

final class AudienceCardinality
{
    // HyperLogLog with 10 bits for the register and a 32-bit hash sample.
    private const REGISTERS = 1024;

    /** @return array{int, int}|null */
    public static function observe(?string $ip, string $device, string $key): ?array
    {
        if ($ip === null || $key === '' || ! filter_var($ip, FILTER_VALIDATE_IP)) {
            return null;
        }

        $bytes = inet_pton($ip);
        if (str_starts_with($bytes, str_repeat("\0", 10)."\xff\xff")) {
            $bytes = substr($bytes, 12);
        }
        $network = substr($bytes, 0, strlen($bytes) === 4 ? 3 : 7);
        $hash = hash_hmac('sha256', 'storefront-audience:v1|'.$device.'|'.$network, $key, true);
        $sample = unpack('N', $hash)[1];
        $register = $sample >> 22;
        $rank = 1;
        for ($mask = 1 << 21; $mask > 0 && ($sample & $mask) === 0; $mask >>= 1) {
            $rank++;
        }

        return [$register, $rank];
    }

    /** @param array<int, int> $registers */
    public static function estimate(array $registers): int
    {
        if ($registers === []) {
            return 0;
        }

        $empty = self::REGISTERS - count($registers);
        $sum = $empty;
        foreach ($registers as $rank) {
            $sum += 2 ** -$rank;
        }

        $raw = (0.7213 / (1 + 1.079 / self::REGISTERS)) * self::REGISTERS ** 2 / $sum;
        if ($raw <= 2.5 * self::REGISTERS && $empty > 0) {
            $raw = self::REGISTERS * log(self::REGISTERS / $empty);
        }

        return (int) round($raw);
    }
}
