<?php

namespace App\Http\Controllers\Admin;

use App\Enums\CheckoutChannel;
use App\Enums\OrderStatus;
use App\Exceptions\Orders\OrderDomainException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\CancelOrderRequest;
use App\Http\Requests\Admin\MarkOrderShippedRequest;
use App\Http\Requests\Admin\OrderIndexRequest;
use App\Http\Requests\Admin\UpdateOrderInternalNotesRequest;
use App\Http\Requests\Admin\UpdateOrderTrackingRequest;
use App\Models\Order;
use App\Services\OrderService;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

class OrderController extends Controller
{
    public function __construct(
        private readonly OrderService $orderService,
    ) {}

    public function index(OrderIndexRequest $request): View
    {
        $this->authorize('viewAnyAdmin', Order::class);

        $filters = $request->validated();

        return view('admin.orders.index', [
            'orders' => $this->orderService->paginateAdminOrders($filters),
            'filters' => $filters,
            'statusCases' => OrderStatus::cases(),
            'channelCases' => CheckoutChannel::cases(),
        ]);
    }

    public function show(Order $order): View
    {
        $this->authorize('view', $order);

        $order->load(['items', 'user:id,name,email']);

        return view('admin.orders.show', [
            'order' => $order,
        ]);
    }

    public function confirmPayment(Order $order): RedirectResponse
    {
        $this->authorize('confirmPayment', $order);

        try {
            $this->orderService->confirmPayment($order);
        } catch (OrderDomainException $exception) {
            return redirect()
                ->back()
                ->withErrors(['order' => $exception->getMessage()]);
        }

        return redirect()
            ->route('admin.orders.show', $order)
            ->with('status', 'Pagamento confirmado manualmente com sucesso.');
    }

    public function cancel(CancelOrderRequest $request, Order $order): RedirectResponse
    {
        $this->authorize('cancel', $order);

        try {
            $this->orderService->cancelOrder($order, $request->validated()['reason']);
        } catch (OrderDomainException $exception) {
            return redirect()
                ->back()
                ->withErrors(['order' => $exception->getMessage()]);
        }

        return redirect()
            ->route('admin.orders.show', $order)
            ->with('status', 'Pedido cancelado e estoque restaurado.');
    }

    public function markShipped(MarkOrderShippedRequest $request, Order $order): RedirectResponse
    {
        $this->authorize('markShipped', $order);

        try {
            $this->orderService->markAsShipped($order, $request->validated()['tracking_code'] ?? null);
        } catch (OrderDomainException $exception) {
            return redirect()
                ->back()
                ->withErrors(['order' => $exception->getMessage()]);
        }

        return redirect()
            ->route('admin.orders.show', $order)
            ->with('status', 'Pedido marcado como enviado.');
    }

    public function markDelivered(Order $order): RedirectResponse
    {
        $this->authorize('markDelivered', $order);

        try {
            $this->orderService->markAsDelivered($order);
        } catch (OrderDomainException $exception) {
            return redirect()
                ->back()
                ->withErrors(['order' => $exception->getMessage()]);
        }

        return redirect()
            ->route('admin.orders.show', $order)
            ->with('status', 'Pedido marcado como entregue.');
    }

    public function updateTracking(UpdateOrderTrackingRequest $request, Order $order): RedirectResponse
    {
        $this->authorize('updateTracking', $order);

        try {
            $this->orderService->updateTrackingCode($order, $request->validated()['tracking_code'] ?? null);
        } catch (OrderDomainException $exception) {
            return redirect()
                ->back()
                ->withErrors(['tracking' => $exception->getMessage()]);
        }

        return redirect()
            ->route('admin.orders.show', $order)
            ->with('status', 'Código de rastreio atualizado com sucesso.');
    }

    public function updateInternalNotes(UpdateOrderInternalNotesRequest $request, Order $order): RedirectResponse
    {
        $this->authorize('updateInternalNotes', $order);

        $this->orderService->updateInternalNotes($order, $request->validated()['internal_notes'] ?? null);

        return redirect()
            ->route('admin.orders.show', $order)
            ->with('status', 'Notas internas atualizadas.');
    }

    public function revokeGuestToken(Order $order): RedirectResponse
    {
        $this->authorize('revokeGuestToken', $order);

        try {
            $this->orderService->revokeGuestAccessToken($order);
        } catch (OrderDomainException $exception) {
            return redirect()
                ->back()
                ->withErrors(['guest_token' => $exception->getMessage()]);
        }

        return redirect()
            ->route('admin.orders.show', $order)
            ->with('status', 'Link de acompanhamento visitante revogado com sucesso.');
    }
}
