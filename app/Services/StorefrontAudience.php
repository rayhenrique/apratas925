<?php

namespace App\Services;

use App\View\Composers\StorefrontLayoutComposer;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

class StorefrontAudience
{
    public const DAYS_RETAINED = 90;

    public const PERIODS = [7, 14, 30, 90];

    public const PAGES = [
        'home' => 'Página inicial',
        'products.index' => 'Catálogo e coleções',
        'products.show' => 'Detalhes de joias',
        'help.index' => 'Central de Ajuda',
        'legal.termos-de-uso' => 'Termos de Uso',
        'legal.politica-de-privacidade' => 'Política de Privacidade',
        'legal.politica-de-cookies' => 'Política de Cookies',
        'legal.trocas-e-devolucoes' => 'Trocas e Devoluções',
        'legal.politica-de-entrega' => 'Política de Entrega',
        'legal.contato' => 'Contato',
        'legal.sobre' => 'Sobre a loja',
    ];

    public static function enabled(): bool
    {
        return self::mode() !== 'off';
    }

    public static function estimatesUniques(): bool
    {
        return self::mode() === 'estimated' && filled(config('app.key'));
    }

    private static function mode(): string
    {
        return app()->environment(['local', 'production'])
            ? app(StorefrontLayoutComposer::class)->resolveStoreSettings()->audienceMode()
            : 'off';
    }

    public function pageView(Request $request, Response $response): void
    {
        $page = $request->route()?->getName();
        $fetchMode = $request->header('Sec-Fetch-Mode');

        if (! self::enabled() || ! isset(self::PAGES[$page]) || ! $request->isMethod('GET') ||
            $response->getStatusCode() !== Response::HTTP_OK ||
            ! str_starts_with((string) $response->headers->get('Content-Type'), 'text/html') ||
            $request->ajax() ||
            ! in_array($fetchMode, [null, 'navigate'], true) ||
            ! in_array($request->header('Sec-Fetch-Dest'), [null, 'document'], true) ||
            ($fetchMode !== null && $request->header('Sec-Fetch-User') !== '?1')) {
            return;
        }

        $device = $this->browserDevice($request);
        if ($device === null) {
            return;
        }

        $dimensions = ['page' => $page, 'device' => $device];
        if (($origin = $this->entranceOrigin($request)) !== null) {
            $dimensions['visit'] = $origin;
        }
        if ($request->attributes->has('audience_product_id')) {
            $dimensions['product'] = (string) $request->attributes->getInt('audience_product_id');
        }
        if ($request->attributes->has('audience_category_id')) {
            $dimensions['category'] = (string) $request->attributes->getInt('audience_category_id');
        }

        $day = Carbon::today(config('app.timezone'))->toDateString();
        $this->increment($dimensions, $day);

        if (self::estimatesUniques() && ($observation = AudienceCardinality::observe($request->ip(), $device, (string) config('app.key'))) !== null) {
            [$register, $rank] = $observation;
            try {
                DB::table('audience_daily_totals')->upsert(
                    [['day' => $day, 'metric' => 'unique', 'dimension' => (string) $register, 'total' => $rank]],
                    ['day', 'metric', 'dimension'],
                    ['total' => DB::raw('GREATEST(total, VALUES(total))')],
                );
            } catch (QueryException) {
                // Audience estimation is optional and cannot interrupt the response.
            }
        }
    }

    public function whatsappClick(Request $request): void
    {
        if (self::enabled() && $request->header('Sec-Fetch-Site') === 'same-origin' &&
            $request->header('Sec-Fetch-Dest') === 'empty' && $this->browserDevice($request) !== null) {
            $this->increment(['whatsapp' => 'storefront'], Carbon::today(config('app.timezone'))->toDateString());
        }
    }

    public function prune(): int
    {
        return DB::table('audience_daily_totals')
            ->where('day', '<', Carbon::today(config('app.timezone'))->subDays(self::DAYS_RETAINED - 1)->toDateString())
            ->delete();
    }

    private function browserDevice(Request $request): ?string
    {
        if ($request->user()?->isAdmin() === true || $request->header('Sec-GPC') === '1' ||
            $request->header('DNT') === '1') {
            return null;
        }

        foreach (['Sec-Purpose', 'Purpose', 'X-Purpose', 'X-Moz'] as $header) {
            if ($request->headers->has($header)) {
                return null;
            }
        }

        $agent = substr((string) $request->userAgent(), 0, 512);
        if (! preg_match('/\b(?:Chrome|Firefox|Safari|Chromium|Edg|CriOS|FxiOS)\//i', $agent) ||
            preg_match('/bot|crawler|spider|preview|headless|lighthouse|selenium|playwright|monitor/i', $agent)) {
            return null;
        }

        if (preg_match('/iPad|Tablet|Kindle|Silk/i', $agent) ||
            (stripos($agent, 'Android') !== false && stripos($agent, 'Mobile') === false)) {
            return 'tablet';
        }

        return preg_match('/Mobile|iPhone|iPod|Android/i', $agent) ? 'mobile' : 'desktop';
    }

    private function entranceOrigin(Request $request): ?string
    {
        if ($request->header('Sec-Fetch-Site') === 'same-origin') {
            return null;
        }

        $referrer = $request->header('Referer');
        if (! is_string($referrer) || $referrer === '') {
            return 'direto';
        }

        $url = parse_url(substr($referrer, 0, 2048));
        if (! in_array(strtolower($url['scheme'] ?? ''), ['http', 'https'], true) || empty($url['host'])) {
            return 'direto';
        }

        $host = strtolower(rtrim($url['host'], '.'));
        if ($host === strtolower(rtrim($request->getHost(), '.'))) {
            return null;
        }

        $domain = $this->publicDomain($host);
        if ($domain !== null && $domain === $this->publicDomain($request->getHost())) {
            return null;
        }

        return $domain !== null && strlen($domain) <= 48 ? $domain : 'outras';
    }

    private function publicDomain(string $host): ?string
    {
        $host = strtolower(rtrim($host, '.'));
        if (strlen($host) > 253 || ! filter_var($host, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME) ||
            filter_var($host, FILTER_VALIDATE_IP)) {
            return null;
        }

        // Restrict storage to known public suffixes and discard subdomains.
        if (! preg_match('/(?:^|\.)([a-z0-9-]+\.(?:(?:com|org|net|gov|edu)\.br|(?:co|org|gov|ac)\.uk|com\.au|com|org|net|gov|edu|info|io|app|dev|shop|store|online|me|co|pt))$/D', $host, $match)) {
            return null;
        }

        return $match[1];
    }

    /** @param array<string, string> $dimensions */
    private function increment(array $dimensions, string $day): void
    {
        $rows = [];
        foreach ($dimensions as $metric => $dimension) {
            $rows[] = ['day' => $day, 'metric' => $metric, 'dimension' => $dimension, 'total' => 1];
        }

        try {
            DB::table('audience_daily_totals')->upsert($rows, ['day', 'metric', 'dimension'], ['total' => DB::raw('total + 1')]);
        } catch (QueryException) {
            // Optional measurement must never interrupt a storefront response.
        }
    }
}
