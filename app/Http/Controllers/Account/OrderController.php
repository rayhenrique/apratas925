<?php

namespace App\Http\Controllers\Account;

use App\Enums\OrderStatus;
use App\Exceptions\Orders\WhatsAppCheckoutException;
use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Services\WhatsAppCheckoutService;
use Illuminate\Http\Request;
use Illuminate\View\View;

class OrderController extends Controller
{
    public function index(Request $request): View
    {
        $this->authorize('viewAny', Order::class);

        $orders = $request->user()
            ->orders()
            ->latest('id')
            ->paginate(10);

        return view('account.orders.index', [
            'orders' => $orders,
        ]);
    }

    public function show(Order $order, WhatsAppCheckoutService $whatsAppCheckoutService): View
    {
        $this->authorize('view', $order);

        $order->load('items');

        $whatsappUrl = null;
        $whatsappError = null;
        $whatsappMessage = null;

        if ($order->status === OrderStatus::AwaitingWhatsApp) {
            try {
                $whatsappMessage = $whatsAppCheckoutService->buildMessage($order);
                $whatsappUrl = $whatsAppCheckoutService->buildCheckoutUrl($order, $whatsappMessage);
            } catch (WhatsAppCheckoutException $exception) {
                $whatsappError = $exception->getMessage();
            }
        }

        return view('account.orders.show', [
            'order' => $order,
            'whatsappUrl' => $whatsappUrl,
            'whatsappError' => $whatsappError,
            'whatsappMessage' => $whatsappMessage,
        ]);
    }
}
