<?php

namespace App\Http\Controllers;

use App\Exceptions\Orders\OrderDomainException;
use App\Exceptions\Orders\OrderIdempotencyConflictException;
use App\Http\Requests\Checkout\CheckoutRequest;
use App\Models\Order;
use App\Models\User;
use App\Services\CartService;
use App\Services\OrderService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class CheckoutController extends Controller
{
    private const ATTEMPTS_SESSION_KEY = 'checkout.attempts';

    public function create(Request $request, CartService $cartService): View|RedirectResponse
    {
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

        $attempts = (array) $request->session()->get(self::ATTEMPTS_SESSION_KEY, []);
        $attempts[$checkoutKey] = [
            'items' => $attemptItems,
            'price_snapshot_hash' => $priceSnapshotHash,
            'user_id' => $request->user()?->id,
            'created_at' => time(),
        ];

        if (count($attempts) > 10) {
            $attempts = array_slice($attempts, -10, null, true);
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

        // Nunca aceita user_id, buyer_context, status, itens ou preços vindos do cliente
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

        // 1. Trata replay idempotente (duplo submit / perda de resposta) mesmo após limpeza ou nova compra no carrinho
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

        // 2. Valida o carrinho atual e o vínculo estrito com o snapshot exibido e confirmado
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

        // 3. Cria o pedido transacionalmente e só limpa o carrinho correspondente após commit bem-sucedido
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
