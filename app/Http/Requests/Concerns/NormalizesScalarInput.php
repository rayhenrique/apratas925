<?php

namespace App\Http\Requests\Concerns;

trait NormalizesScalarInput
{
    /**
     * Normaliza apenas valores escalares, preservando arrays/objetos intactos para que
     * as regras de validação (`string`, `integer`, `boolean`) os rejeitem com HTTP 422
     * sem disparar `TypeError` ou `Array to string conversion` (HTTP 500).
     */
    protected function trimScalarOrKeepNonScalar(string $key, ?string $emptyValue = ''): mixed
    {
        $raw = $this->input($key);

        if ($raw === null) {
            return $emptyValue;
        }

        if (! is_scalar($raw)) {
            return $raw;
        }

        $trimmed = trim((string) $raw);

        return $trimmed === '' ? $emptyValue : $trimmed;
    }

    /**
     * @param  callable(string): string  $transformer
     */
    protected function mapScalarString(string $key, callable $transformer, ?string $emptyValue = ''): mixed
    {
        $raw = $this->input($key);

        if ($raw === null) {
            return $emptyValue;
        }

        if (! is_scalar($raw)) {
            return $raw;
        }

        $transformed = $transformer(trim((string) $raw));

        return $transformed === '' ? $emptyValue : $transformed;
    }

    protected function normalizeBooleanInput(string $key, bool $defaultWhenMissing): mixed
    {
        if (! $this->exists($key)) {
            return $defaultWhenMissing;
        }

        $raw = $this->input($key);

        if ($raw !== null && ! is_scalar($raw)) {
            return $raw;
        }

        return $this->boolean($key);
    }
}
