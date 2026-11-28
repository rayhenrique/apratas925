<?php

namespace App\Http\Controllers;

use App\Http\Requests\Cart\AddCartItemRequest;
use App\Http\Requests\Cart\UpdateCartItemRequest;
use App\Services\CartService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class CartController extends Controller
{
    public function index(CartService $cartService): View
    {
        return view('cart.index', [
            'cartSummary' => $cartService->summary(),
        ]);
    }

    public function store(AddCartItemRequest $request, CartService $cartService): RedirectResponse|JsonResponse
    {
        $validated = $request->validated();

        $summary = $cartService->add(
            (int) $validated['product_variant_id'],
            (int) $validated['quantity']
        );

        if ($request->expectsJson()) {
            return response()->json([
                'message' => 'Item adicionado ao carrinho.',
                'cart' => $summary,
            ]);
        }

        return redirect()->route('cart.index')->with('status', 'Item adicionado ao carrinho.');
    }

    public function update(UpdateCartItemRequest $request, int $variantId, CartService $cartService): RedirectResponse|JsonResponse
    {
        $summary = $cartService->updateQuantity(
            $variantId,
            (int) $request->validated('quantity')
        );

        if ($request->expectsJson()) {
            return response()->json([
                'message' => 'Carrinho atualizado.',
                'cart' => $summary,
            ]);
        }

        return redirect()->route('cart.index')->with('status', 'Carrinho atualizado.');
    }

    public function destroy(Request $request, int $variantId, CartService $cartService): RedirectResponse|JsonResponse
    {
        $summary = $cartService->remove($variantId);

        if ($request->expectsJson()) {
            return response()->json([
                'message' => 'Item removido do carrinho.',
                'cart' => $summary,
            ]);
        }

        return redirect()->route('cart.index')->with('status', 'Item removido do carrinho.');
    }

    public function clear(Request $request, CartService $cartService): RedirectResponse|JsonResponse
    {
        $summary = $cartService->clear();

        if ($request->expectsJson()) {
            return response()->json([
                'message' => 'Carrinho esvaziado.',
                'cart' => $summary,
            ]);
        }

        return redirect()->route('cart.index')->with('status', 'Carrinho esvaziado.');
    }
}
