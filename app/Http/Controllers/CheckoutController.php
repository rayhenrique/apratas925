<?php

namespace App\Http\Controllers;

use App\Exceptions\Orders\OrderDomainException;
use App\Exceptions\Orders\OrderIdempotencyConflictException;
use App\Exceptions\Orders\WhatsAppCheckoutException;
use App\Http\Requests\Checkout\CheckoutRequest;
use App\Models\Order;
use App\Models\User;
use App\Services\CartService;
use App\Services\OrderService;
use App\Services\WhatsAppCheckoutService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class CheckoutController extends Controller
{
    private const ATTEMPTS_SESSION_KEY = 'checkout.attempts';

    private const MAX_STORED_ATTEMPTS = 15;

    private const REPLAY_RETENTION_SECONDS = 86_400;

    public function create(
        Request $request,
        CartService $cartService,
        OrderService $orderService,
        WhatsAppCheckoutService $whatsAppCheckoutService,
    ): View|RedirectResponse {
        if (! (bool) config('store.checkout.whatsapp_enabled', true)) {
            return redirect()
                ->route('cart.index')
                ->withErrors(['cart' => 'A finalização de pedidos pelo WhatsApp está temporariamente indisponível.']);
        }

        try {
            $whatsAppCheckoutService->resolveValidatedDestinationNumber();
        } catch (WhatsAppCheckoutException $exception) {
            return redirect()
                ->route('cart.index')
                ->withErrors(['cart' => $exception->getMessage()]);
        }

        $summary = $cartService->summary();

        if ($summary['items'] === []) {
            return redirect()
                ->route('cart.index')
                ->withErrors(['cart' => 'Seu carrinho está vazio.']);
        }

        if ($summary['has_blocking_issues']) {
            return redirect()
                ->route('cart.index')
                ->withErrors(['cart' => 'Ajuste os itens indisponíveis ou sem estoque antes de prosseguir para o checkout.']);
        }

        // Garante que o token de escopo do comprador visitante já esteja persistido na sessão antes do POST /checkout
        if ($request->user() === null) {
            $orderService->ensureBuyerScopeInitialized();
        }

        $nowTimestamp = now()->getTimestamp();
        $priceSnapshotHash = $cartService->computePriceSnapshotHash($summary);
        $checkoutKey = bin2hex(random_bytes(32));

        $attemptItems = [];
        foreach ($summary['items'] as $item) {
            $attemptItems[] = [
                'variant_id' => (int) $item['variant_id'],
                'quantity' => (int) $item['quantity'],
                'expected_unit_price_cents' => (int) $item['unit_price_cents'],
            ];
        }

        $attempts = $this->pruneAncientAttempts(
            (array) $request->session()->get(self::ATTEMPTS_SESSION_KEY, []),
            $nowTimestamp,
        );

        $attempts[$checkoutKey] = [
            'items' => $attemptItems,
            'price_snapshot_hash' => $priceSnapshotHash,
            'user_id' => $request->user()?->id,
            'created_at' => $nowTimestamp,
        ];

        if (count($attempts) > self::MAX_STORED_ATTEMPTS) {
            $attempts = array_slice($attempts, -self::MAX_STORED_ATTEMPTS, null, true);
        }

        $request->session()->put(self::ATTEMPTS_SESSION_KEY, $attempts);

        return view('checkout.index', [
            'cartSummary' => $summary,
            'checkoutKey' => $checkoutKey,
            'priceSnapshotHash' => $priceSnapshotHash,
            'user' => $request->user(),
        ]);
    }

    public function store(
        CheckoutRequest $request,
        CartService $cartService,
        OrderService $orderService,
    ): RedirectResponse {
        $validated = $request->validated();
        $checkoutKey = $validated['checkout_key'];
        /** @var User|null $buyer */
        $buyer = $request->user();

        $attempts = (array) $request->session()->get(self::ATTEMPTS_SESSION_KEY, []);
        $attempt = $attempts[$checkoutKey] ?? null;

        if (
            ! is_array($attempt)
            || ! isset($attempt['items'], $attempt['price_snapshot_hash'])
            || ! is_array($attempt['items'])
            || ($attempt['user_id'] ?? null) !== $buyer?->id
        ) {
            return redirect()
                ->route('checkout.index')
                ->withInput($request->except(['checkout_key', 'price_snapshot_hash']))
                ->withErrors(['checkout' => 'Sessão de checkout inválida ou expirada. Revise o resumo e tente novamente.']);
        }

        // Nunca aceita user_id, buyer_context, status, checkout_channel, itens ou preços vindos do cliente
        $orderPayload = [
            'idempotency_key' => $checkoutKey,
            'customer_name' => $validated['customer_name'],
            'customer_email' => $validated['customer_email'],
            'customer_phone' => $validated['customer_phone'],
            'shipping_zip' => $validated['shipping_zip'],
            'shipping_street' => $validated['shipping_street'],
            'shipping_number' => $validated['shipping_number'],
            'shipping_complement' => $validated['shipping_complement'] ?? null,
            'shipping_neighborhood' => $validated['shipping_neighborhood'],
            'shipping_city' => $validated['shipping_city'],
            'shipping_state' => $validated['shipping_state'],
            'notes' => $validated['notes'] ?? null,
            'items' => $attempt['items'],
            'require_price_confirmation' => true,
        ];

        // 1. Verifica replay idempotente ANTES do TTL/feature-flag para preservar recuperação legítima de pedidos já concluídos
        try {
            $existingOrder = $orderService->findExistingReplayOrder($orderPayload, $buyer);
            if ($existingOrder instanceof Order) {
                return $this->redirectToOrderConfirmation($existingOrder, $buyer);
            }
        } catch (OrderIdempotencyConflictException $exception) {
            return redirect()
                ->route('checkout.index')
                ->withInput($request->except(['checkout_key', 'price_snapshot_hash']))
                ->withErrors(['checkout' => $exception->getMessage()]);
        }

        // 2. Bloqueia novas submissões se o canal WhatsApp estiver desativado
        if (! (bool) config('store.checkout.whatsapp_enabled', true)) {
            return redirect()
                ->route('cart.index')
                ->withErrors(['cart' => 'A finalização de pedidos pelo WhatsApp está temporariamente indisponível.']);
        }

        // 3. Aplica TTL configurável sobre tentativas ainda não concluídas
        $ttlSeconds = max(1, (int) config('store.orders.checkout_attempt_ttl_minutes', 30)) * 60;
        $createdAt = isset($attempt['created_at']) && is_int($attempt['created_at']) ? $attempt['created_at'] : 0;

        if ($createdAt <= 0 || (now()->getTimestamp() - $createdAt) > $ttlSeconds) {
            unset($attempts[$checkoutKey]);
            $request->session()->put(self::ATTEMPTS_SESSION_KEY, $attempts);

            return redirect()
                ->route('checkout.index')
                ->withInput($request->except(['checkout_key', 'price_snapshot_hash']))
                ->withErrors([
                    'checkout' => 'Esta sessão de checkout expirou. Revise os valores atualizados e confirme novamente.',
                ]);
        }

        // 4. Valida o carrinho atual e o vínculo estrito com o snapshot exibido e confirmado
        $liveSummary = $cartService->summary();

        if ($liveSummary['items'] === []) {
            return redirect()
                ->route('cart.index')
                ->withErrors(['cart' => 'Seu carrinho está vazio.']);
        }

        if ($liveSummary['has_blocking_issues']) {
            return redirect()
                ->route('cart.index')
                ->withErrors(['cart' => 'A disponibilidade ou estoque de um item mudou. Revise o carrinho antes de finalizar.']);
        }

        $liveSnapshotHash = $cartService->computePriceSnapshotHash($liveSummary);

        if (
            ! hash_equals((string) $attempt['price_snapshot_hash'], $validated['price_snapshot_hash'])
            || ! hash_equals($liveSnapshotHash, $validated['price_snapshot_hash'])
        ) {
            return redirect()
                ->route('checkout.index')
                ->withInput($request->except(['checkout_key', 'price_snapshot_hash']))
                ->withErrors([
                    'checkout' => 'Os valores ou itens do carrinho foram atualizados desde a abertura do checkout. Revise e confirme os novos valores.',
                ]);
        }

        // 5. Cria o pedido transacionalmente e só limpa o carrinho correspondente após commit bem-sucedido
        try {
            $order = $orderService->createWhatsAppOrder(
                payload: $orderPayload,
                buyer: $buyer,
            );
        } catch (OrderDomainException $exception) {
            return redirect()
                ->route('checkout.index')
                ->withInput($request->except(['checkout_key', 'price_snapshot_hash']))
                ->withErrors(['checkout' => $exception->getMessage()]);
        }

        if ($order->wasRecentlyCreated) {
            $cartService->clearIfMatchesSnapshot($liveSnapshotHash);
        }

        return $this->redirectToOrderConfirmation($order, $buyer);
    }

    /**
     * @param  array<string, mixed>  $attempts
     * @return array<string, mixed>
     */
    private function pruneAncientAttempts(array $attempts, int $nowTimestamp): array
    {
        $retention = max(
            self::REPLAY_RETENTION_SECONDS,
            max(1, (int) config('store.orders.checkout_attempt_ttl_minutes', 30)) * 60
        );

        $kept = [];
        foreach ($attempts as $key => $entry) {
            if (! is_string($key) || ! is_array($entry)) {
                continue;
            }

            $createdAt = isset($entry['created_at']) && is_int($entry['created_at']) ? $entry['created_at'] : 0;
            if ($createdAt > 0 && ($nowTimestamp - $createdAt) <= $retention) {
                $kept[$key] = $entry;
            }
        }

        return $kept;
    }

    private function redirectToOrderConfirmation(Order $order, ?User $buyer): RedirectResponse
    {
        $flashMessage = 'Pedido registrado com sucesso! Clique no botão abaixo para enviar o resumo no WhatsApp da loja.';

        if ($buyer instanceof User && (int) $order->user_id === (int) $buyer->id) {
            return redirect()
                ->route('account.orders.show', $order)
                ->with('status', $flashMessage);
        }

        $guestToken = $order->plainGuestToken();
        if (! is_string($guestToken) || $guestToken === '') {
            abort(404);
        }

        return redirect()
            ->route('orders.guest.show', ['token' => $guestToken])
            ->with('status', $flashMessage);
    }
}
