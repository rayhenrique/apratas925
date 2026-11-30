<?php

namespace App\Http\Controllers;

use App\Exceptions\Orders\WhatsAppCheckoutException;
use App\Services\LegalDocuments;
use App\Services\WhatsAppCheckoutService;
use Illuminate\View\View;

class LegalPageController extends Controller
{
    public function __invoke(string $document, WhatsAppCheckoutService $checkout): View
    {
        abort_unless(isset(LegalDocuments::PAGES[$document]), 404);
        [$title, $description] = LegalDocuments::PAGES[$document];
        $whatsapp = null;

        if (config('store.checkout.whatsapp_enabled')) {
            try {
                $whatsapp = 'https://wa.me/'.$checkout->resolveValidatedDestinationNumber();
            } catch (WhatsAppCheckoutException) {
                // The store can still provide its confirmed commercial email.
            }
        }

        return view('legal.show', [
            'document' => $document,
            'title' => $title,
            'description' => $description,
            'supplier' => LegalDocuments::supplier(),
            'whatsapp' => $whatsapp,
            'published' => LegalDocuments::published(),
        ]);
    }
}
