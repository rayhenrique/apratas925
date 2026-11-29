<?php

namespace App\Services;

use Illuminate\Http\UploadedFile;
use RuntimeException;

class WooCommerceImageSource
{
    private const HOST = 'assets.rediredi.com';

    public const RECOVERY_MAX_BYTES = 16 * 1024 * 1024;

    private ?string $address = null;

    public function localPath(?string $uploads, string $relative): ?string
    {
        if ($uploads === null || $relative === '') {
            return null;
        }

        $parts = explode('/', rawurldecode($relative));
        foreach ($parts as $part) {
            if ($part === '' || preg_match('/[\\\\:\x00-\x1f\x7f]|[. ]$/', $part)) {
                return null;
            }
        }

        $root = rtrim($uploads, '/\\').DIRECTORY_SEPARATOR;
        $file = realpath($root.implode(DIRECTORY_SEPARATOR, $parts));
        if ($file === false || ! str_starts_with($file, $root) || ! is_file($file) || ! is_readable($file)) {
            return null;
        }

        return $file;
    }

    public function withFile(?string $localPath, string $remote, callable $consume, bool $recovery = false): mixed
    {
        if ($localPath !== null) {
            return $consume(new UploadedFile($localPath, 'woocommerce-image', null, null, true));
        }

        $stream = tmpfile();
        if ($stream === false) {
            throw new RuntimeException('image_temp_file');
        }
        try {
            $this->request($remote, $stream, $recovery);

            return $consume(new UploadedFile(stream_get_meta_data($stream)['uri'], 'woocommerce-image', null, null, true));
        } finally {
            fclose($stream);
        }
    }

    public function probe(string $remote): void
    {
        $this->request($remote, null);
    }

    public function canRequest(string $url): bool
    {
        $parts = parse_url($url);
        if ($parts === false || ($parts['scheme'] ?? null) !== 'https' || ($parts['host'] ?? null) !== self::HOST
            || isset($parts['user']) || isset($parts['pass']) || isset($parts['port']) || isset($parts['fragment'])
            || ! isset($parts['path']) || preg_match('/[\x00-\x20\x7f\\\\]/', $url)) {
            return false;
        }
        $path = rawurldecode($parts['path']);

        return preg_match('/[\x00-\x1f\x7f\\\\]|(?:^|\/)\.{1,2}(?:\/|$)/', $path) === 0;
    }

    private function request(string $url, $stream, bool $recovery = false): void
    {
        if (! $this->canRequest($url)) {
            throw new RuntimeException('image_source_not_allowed');
        }

        $this->address ??= $this->publicAddress();
        $limit = $recovery ? self::RECOVERY_MAX_BYTES : (int) config('store.images.max_kb', 5120) * 1024;
        $received = 0;
        $curl = curl_init($url);

        try {
            $configured = curl_setopt_array($curl, [
                CURLOPT_PROTOCOLS_STR => 'https',
                CURLOPT_FOLLOWLOCATION => false,
                CURLOPT_PROXY => '',
                CURLOPT_RESOLVE => [self::HOST.':443:'.$this->address],
                CURLOPT_CONNECTTIMEOUT => 4,
                CURLOPT_TIMEOUT => $recovery ? 18 : 12,
                CURLOPT_SSL_VERIFYPEER => true,
                CURLOPT_SSL_VERIFYHOST => 2,
                CURLOPT_SSL_OPTIONS => PHP_OS_FAMILY === 'Windows' && defined('CURLSSLOPT_NATIVE_CA')
                    ? constant('CURLSSLOPT_NATIVE_CA')
                    : 0,
                CURLOPT_NOBODY => $stream === null,
                CURLOPT_MAXFILESIZE_LARGE => $limit,
                CURLOPT_WRITEFUNCTION => static function ($handle, string $chunk) use ($stream, $limit, &$received): int {
                    $received += strlen($chunk);

                    return $stream !== null && $received <= $limit ? (int) fwrite($stream, $chunk) : 0;
                },
            ]);
            if (! $configured) {
                throw new RuntimeException('image_transfer_setup');
            }
            $ok = curl_exec($curl);
            $status = (int) curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
            if ($status !== 0 && $status !== 200) {
                throw new RuntimeException("image_http_{$status}");
            }
            if ($ok === false || $status !== 200 || ($stream !== null && $received === 0)) {
                if ($recovery && ($received > $limit || curl_errno($curl) === CURLE_FILESIZE_EXCEEDED)) {
                    throw new RuntimeException('image_bytes');
                }
                throw new RuntimeException('image_transfer_'.curl_errno($curl));
            }
            if ($stream === null && ! in_array(strtolower((string) curl_getinfo($curl, CURLINFO_CONTENT_TYPE)), config('store.images.allowed_mimes'), true)) {
                throw new RuntimeException('image_probe_content_type');
            }
        } finally {
            curl_close($curl);
        }
    }

    private function publicAddress(): string
    {
        $records = @dns_get_record(self::HOST, DNS_A | DNS_AAAA);
        $address = null;
        foreach ($records ?: [] as $record) {
            $ip = $record['ip'] ?? $record['ipv6'] ?? null;
            if ($ip === null) {
                continue;
            }
            if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_GLOBAL_RANGE) === false) {
                throw new RuntimeException('image_dns_not_public');
            }
            if (isset($record['ip'])) {
                $address ??= $ip;
            }
        }

        return $address ?? throw new RuntimeException('image_dns_unavailable');
    }
}
