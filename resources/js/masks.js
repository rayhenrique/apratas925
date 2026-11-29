export function formatBrazilianPhone(raw) {
    let digits = String(raw ?? '').replace(/\D+/g, '');
    if (digits.startsWith('55') && digits.length >= 12) {
        digits = digits.slice(2);
    }
    digits = digits.slice(0, 11);

    if (digits.length === 0) {
        return '';
    }
    if (digits.length <= 2) {
        return `(${digits}`;
    }
    if (digits.length <= 6) {
        return `(${digits.slice(0, 2)}) ${digits.slice(2)}`;
    }
    if (digits.length <= 10) {
        return `(${digits.slice(0, 2)}) ${digits.slice(2, 6)}-${digits.slice(6)}`;
    }

    return `(${digits.slice(0, 2)}) ${digits.slice(2, 7)}-${digits.slice(7, 11)}`;
}

export function formatBrazilianZip(raw) {
    const digits = String(raw ?? '').replace(/\D+/g, '').slice(0, 8);
    if (digits.length <= 5) {
        return digits;
    }

    return `${digits.slice(0, 5)}-${digits.slice(5, 8)}`;
}

function findCursorPositionAfterNthDigit(formatted, targetDigitCount) {
    if (targetDigitCount <= 0) {
        return 0;
    }

    let seen = 0;
    for (let i = 0; i < formatted.length; i += 1) {
        if (/\d/.test(formatted[i])) {
            seen += 1;
            if (seen === targetDigitCount) {
                return i + 1;
            }
        }
    }

    return formatted.length;
}

/**
 * Aplica máscara preservando a posição lógica do cursor em colagens,
 * inserções intermediárias e exclusões (Backspace/Delete).
 */
export function applyMaskPreservingCursor(inputEl, formatter, { stripBrazilCountryCode = false } = {}) {
    if (!inputEl) {
        return '';
    }

    const rawValue = String(inputEl.value ?? '');
    const selectionStart = typeof inputEl.selectionStart === 'number' ? inputEl.selectionStart : rawValue.length;

    const allDigits = rawValue.replace(/\D+/g, '');
    let digitsBeforeCursor = rawValue.slice(0, selectionStart).replace(/\D+/g, '').length;

    if (stripBrazilCountryCode && allDigits.startsWith('55') && allDigits.length >= 12) {
        digitsBeforeCursor = Math.max(0, digitsBeforeCursor - 2);
    }

    const formatted = formatter(rawValue);
    inputEl.value = formatted;

    if (typeof inputEl.setSelectionRange === 'function' && document.activeElement === inputEl) {
        const nextPos = findCursorPositionAfterNthDigit(formatted, digitsBeforeCursor);
        try {
            inputEl.setSelectionRange(nextPos, nextPos);
        } catch {
            // Ignora inputs que não suportam setSelectionRange
        }
    }

    return formatted;
}

/**
 * Permite apagar com Backspace mesmo quando o cursor está logo após
 * um caractere separador da máscara ('(', ')', ' ', '-').
 */
export function handleMaskBackspaceKeydown(event, formatter, options = {}) {
    const inputEl = event?.target;
    if (!inputEl || event.key !== 'Backspace') {
        return null;
    }

    const start = inputEl.selectionStart;
    const end = inputEl.selectionEnd;
    if (typeof start !== 'number' || start !== end || start <= 0) {
        return null;
    }

    const value = String(inputEl.value ?? '');
    const prevChar = value[start - 1];
    if (!prevChar || /\d/.test(prevChar)) {
        return null;
    }

    // Encontra o dígito imediatamente anterior ao separador e remove-o
    let digitIdx = start - 2;
    while (digitIdx >= 0 && !/\d/.test(value[digitIdx])) {
        digitIdx -= 1;
    }

    event.preventDefault();

    if (digitIdx < 0) {
        inputEl.value = '';
        return '';
    }

    const nextRaw = value.slice(0, digitIdx) + value.slice(start);
    inputEl.value = nextRaw;
    try {
        inputEl.setSelectionRange(digitIdx, digitIdx);
    } catch {
        // ignore
    }

    return applyMaskPreservingCursor(inputEl, formatter, options);
}
