<?php

namespace App\Http\Controllers;

use App\Http\Requests\Catalog\HelpSearchRequest;
use App\Models\StoreSetting;
use App\Services\HelpCenterService;
use App\View\Composers\StorefrontLayoutComposer;
use Database\Seeders\StoreSettingSeeder;
use Illuminate\View\View;

class HelpController extends Controller
{
    public function __invoke(
        HelpSearchRequest $request,
        HelpCenterService $helpCenterService,
        StorefrontLayoutComposer $layoutComposer,
    ): View {
        $validated = $request->validated();
        $searchQuery = is_string($validated['q'] ?? null) ? $validated['q'] : '';
        $topicSlug = is_string($validated['assunto'] ?? null) ? $validated['assunto'] : '';

        $storeSettings = $layoutComposer->resolveStoreSettings();
        $faqData = $helpCenterService->queryPublicFaq(
            storeSettings: $storeSettings,
            searchQuery: $searchQuery,
            topicSlug: $topicSlug,
        );

        return view('help.index', [
            'topics' => $faqData['topics'],
            'sections' => $faqData['sections'],
            'totalQuestions' => $faqData['total_questions'],
            'filters' => [
                'q' => $searchQuery,
                'assunto' => $topicSlug,
            ],
            'storeSettings' => $storeSettings,
            'whatsappHelpUrl' => $this->buildHelpWhatsappUrl($storeSettings),
            'whatsappCheckoutEnabled' => (bool) config('store.checkout.whatsapp_enabled', true),
        ]);
    }

    private function buildHelpWhatsappUrl(StoreSetting $storeSettings): ?string
    {
        if (! (bool) config('store.checkout.whatsapp_enabled', true)) {
            return null;
        }

        $digits = preg_replace('/\D+/', '', (string) $storeSettings->whatsapp_number) ?? '';

        if (preg_match('/^[1-9]\d{11,14}$/', $digits) !== 1) {
            return null;
        }

        if (app()->environment('production') && StoreSettingSeeder::isPlaceholderWhatsapp($digits)) {
            return null;
        }

        $message = 'Olá! Vim pela Central de Ajuda da A. Pratas 925 e gostaria de tirar uma dúvida.';

        return 'https://wa.me/'.$digits.'?text='.rawurlencode($message);
    }
}
