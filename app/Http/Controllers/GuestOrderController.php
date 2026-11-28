<?php

namespace App\Http\Controllers;

use App\Enums\OrderStatus;
use App\Exceptions\Orders\WhatsAppCheckoutException;
use App\Services\OrderService;
use App\Services\WhatsAppCheckoutService;
use Illuminate\View\View;

class GuestOrderController extends Controller
{
    public function show(
        string $token,
        OrderService $orderService,
        WhatsAppCheckoutService $whatsAppCheckoutService,
    ): View {
        $order = $orderService->findOrderByGuestToken($token);

        if ($order === null) {
            abort(404);
        }

        $whatsappUrl = null;
        $whatsappError = null;

        if ($order->status === OrderStatus::AwaitingWhatsApp) {
            try {
                $whatsappUrl = $whatsAppCheckoutService->buildCheckoutUrl($order);
            } catch (WhatsAppCheckoutException $exception) {
                $whatsappError = $exception->getMessage();
            }
        }

        return view('orders.guest-show', [
            'order' => $order,
            'whatsappUrl' => $whatsappUrl,
            'whatsappError' => $whatsappError,
        ]);
    }
}
