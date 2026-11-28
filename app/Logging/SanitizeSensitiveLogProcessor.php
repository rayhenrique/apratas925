<?php

namespace App\Logging;

use Monolog\Level;
use Monolog\LogRecord;
use Monolog\Processor\ProcessorInterface;

class SanitizeSensitiveLogProcessor implements ProcessorInterface
{
    /**
     * @var list<string>
     */
    private const REDACTED_KEYS = [
        'password',
        'password_confirmation',
        'current_password',
        'token',
        'guest_token',
        'plain_guest_token',
        'plainguesttoken',
        'guest_token_hash',
        'checkout_key',
        'idempotency_key',
        'access_token',
        'mercado_pago_access_token',
        'mercado_pago_webhook_secret',
        'webhook_secret',
        'authorization',
        'cookie',
        'set-cookie',
    ];

    /**
     * @var list<string>
     */
    private const MASKED_PII_KEYS = [
        'customer_email',
        'customer_phone',
        'shipping_zip',
        'shipping_street',
        'shipping_number',
        'shipping_complement',
        'shipping_neighborhood',
    ];

    public function __invoke(LogRecord $record): LogRecord
    {
        $redactPasswordResetUrl = $record->level->value >= Level::Warning->value
            || ! app()->environment('local');

        return $record->with(
            message: $this->sanitizeText($record->message, $redactPasswordResetUrl),
            context: $this->sanitizeArray($record->context, $redactPasswordResetUrl),
            extra: $this->sanitizeArray($record->extra, $redactPasswordResetUrl),
        );
    }

    /**
     * @param  array<int|string, mixed>  $data
     * @return array<int|string, mixed>
     */
    private function sanitizeArray(array $data, bool $redactPasswordResetUrl): array
    {
        $sanitized = [];

        foreach ($data as $key => $value) {
            $normalizedKey = is_string($key) ? strtolower(trim($key)) : '';

            if ($normalizedKey !== '' && in_array($normalizedKey, self::REDACTED_KEYS, true)) {
                $sanitized[$key] = '[REDACTED]';

                continue;
            }

            if ($normalizedKey !== '' && in_array($normalizedKey, self::MASKED_PII_KEYS, true)) {
                $sanitized[$key] = '[REDACTED_PII]';

                continue;
            }

            if (is_string($value)) {
                $sanitized[$key] = $this->sanitizeText($value, $redactPasswordResetUrl);

                continue;
            }

            if (is_array($value)) {
                $sanitized[$key] = $this->sanitizeArray($value, $redactPasswordResetUrl);

                continue;
            }

            $sanitized[$key] = $value;
        }

        return $sanitized;
    }

    public function sanitizeText(string $text, bool $redactPasswordResetUrl = true): string
    {
        $patterns = [
            '#(/pedidos/acompanhar/)[A-Za-z0-9_-]+#i' => '$1[REDACTED]',
            '#((?:MERCADO_PAGO_ACCESS_TOKEN|MERCADO_PAGO_WEBHOOK_SECRET|DB_PASSWORD|ADMIN_SEED_PASSWORD|APP_KEY)\s*[=:]\s*)[^\s&"\'\r\n]+#i' => '$1[REDACTED]',
            '#(Bearer\s+)[A-Za-z0-9._~+/-]+=*#i' => '$1[REDACTED]',
            '#([?&](?:token|access_token|checkout_key|guest_token|password)=)[^&\s"\'\r\n]+#i' => '$1[REDACTED]',
        ];

        if ($redactPasswordResetUrl) {
            $patterns['#(/redefinir-senha/)[A-Za-z0-9_-]+#i'] = '$1[REDACTED]';
        }

        return (string) preg_replace(array_keys($patterns), array_values($patterns), $text);
    }
}
