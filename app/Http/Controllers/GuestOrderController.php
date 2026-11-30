<?php

namespace App\Http\Controllers;

use App\Enums\OrderStatus;
use App\Exceptions\Orders\WhatsAppCheckoutException;
use App\Services\OrderService;
use App\Services\WhatsAppCheckoutService;
use Illuminate\View\View;
use SensitiveParameter;

class GuestOrderController extends Controller
{
    public function show(
        #[SensitiveParameter] string $token,
        OrderService $orderService,
        WhatsAppCheckoutService $whatsAppCheckoutService,
    ): View {
        $order = $orderService->findOrderByGuestToken($token);

        if ($order === null) {
            abort(404);
        }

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

        return view('orders.guest-show', [
            'order' => $order,
            'whatsappUrl' => $whatsappUrl,
            'whatsappError' => $whatsappError,
            'whatsappMessage' => $whatsappMessage,
        ]);
    }
}
