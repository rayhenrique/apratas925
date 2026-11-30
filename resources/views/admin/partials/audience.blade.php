@php
    $number = static fn (int $value) => number_format($value, 0, ',', '.');
    $metricValue = static fn (int $value) => $stats['collecting'] ? $number($value) : '—';
    $optionalNumber = static fn (?int $value) => $value === null ? '—' : $number($value);
    $percent = static fn (?float $value) => $value === null ? '—' : number_format($value, 1, ',', '.').'%';
    $series = $stats['series'];
    $peak = max(array_column($series, 'views'));
    $deviceTotal = array_sum($stats['devices']);
    $rankings = [
        'Produtos mais visualizados' => $stats['products'],
        'Categorias mais acessadas' => $stats['categories'],
        'Páginas públicas mais acessadas' => $stats['pages']->map(fn ($views, $name) => ['name' => $name, 'views' => $views])->values()->all(),
        'Origens do tráfego' => $stats['origins']->map(fn ($visits, $name) => ['name' => $name, 'views' => $visits])->values()->all(),
    ];
@endphp

<section id="audiencia" aria-labelledby="audience-title" class="mt-8 scroll-mt-24 space-y-4">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <h2 id="audience-title" class="font-display text-2xl text-ink">Audiência da loja</h2>
        <nav aria-label="Período das estatísticas" class="flex flex-wrap gap-2">
            @foreach (\App\Services\StorefrontAudience::PERIODS as $period)
                @php($selected = $stats['period'] === $period)
                <x-ui.button
                    :href="route('admin.dashboard', ['periodo' => $period]).'#audiencia'"
                    :variant="$selected ? 'primary' : 'secondary'"
                    :aria-current="$selected ? 'true' : 'false'"
                    size="sm"
                >{{ $period }} dias</x-ui.button>
            @endforeach
        </nav>
    </div>

    @if (! $stats['collecting'])
        <x-ui.alert>A medição está desativada. Acompanhe aqui os totais registrados quando a coleta estiver habilitada.</x-ui.alert>
    @endif

    <div class="grid grid-cols-1 gap-3 sm:grid-cols-2 xl:grid-cols-4">
        <x-admin.metric-card label="Visitas hoje" :value="$metricValue($stats['visitsToday'])" :detail="$metricValue($stats['today']).' visualizações · '.$optionalNumber($stats['uniqueToday']).' únicos estimados'" />
        <x-admin.metric-card label="Visitas ontem" :value="$metricValue($stats['visitsYesterday'])" :detail="$metricValue($stats['yesterday']).' visualizações · '.$optionalNumber($stats['uniqueYesterday']).' únicos estimados'" />
        <x-admin.metric-card label="Visualizações no período" :value="$metricValue($stats['viewsInPeriod'])" :detail="$metricValue($stats['lastThirty']).' nos últimos 30 dias'" />
        <x-admin.metric-card label="Visitantes únicos estimados" :value="$optionalNumber($stats['uniqueInPeriod'])" :detail="$stats['period'].' dias · estimativa por rede e tipo de dispositivo'" />
        <x-admin.metric-card label="Cliques no WhatsApp" :value="$metricValue($stats['clicks'])" detail="Links públicos da vitrine no período" />
        <x-admin.metric-card label="Pedidos realizados" :value="$number($stats['orders']['placed'])" detail="Pedidos registrados no período" />
        <x-admin.metric-card label="Pedidos pagos" :value="$number($stats['orders']['paid'])" detail="Pagamentos confirmados no período" />
        <x-admin.metric-card label="Pedidos por visita" :value="$percent($stats['ordersPerVisit'])" :detail="$percent($stats['paidOrderRate']).' dos pedidos do período pagos até o fim do recorte'" />
    </div>

    <details class="text-sm text-graphite">
        <summary class="min-h-[44px] cursor-pointer py-2 underline underline-offset-4 focus-visible:outline-2 focus-visible:outline-ink">Como os indicadores são calculados</summary>
        <p class="max-w-prose leading-relaxed">Visita é uma entrada na vitrine sem origem interna reconhecível. Visualização é uma página pública elegível carregada. A estimativa reúne os mesmos grupos de rede e tipo de dispositivo ao longo do período. Redes compartilhadas podem agrupar pessoas, e mudanças de rede podem separar a mesma pessoa.</p>
        <p class="mt-2 max-w-prose leading-relaxed">Pedidos por visita dividem os pedidos registrados pelas {{ $metricValue($stats['visitsInPeriod']) }} entradas do período, sem vincular compras a visitantes. O percentual de pedidos pagos considera apenas os pedidos criados no período e pagos até o fim do recorte. Cliques no WhatsApp são contados à parte.</p>
    </details>

    <div class="grid min-w-0 gap-4 xl:grid-cols-[minmax(0,2fr)_minmax(0,1fr)]">
        <x-admin.section-card title="Visualizações por dia">
            @if ($peak === 0)
                <x-admin.empty-state title="Sem visualizações no período" description="Os totais diários aparecem aqui conforme os acessos são contabilizados." />
            @else
                <div aria-hidden="true">
                    <div class="flex h-36 items-end gap-px border-b border-t border-divider bg-linen/60 px-0.5 sm:gap-0.5 sm:px-1">
                        @foreach ($series as $day)
                            <div class="min-w-0 flex-1 rounded-t-[2px] bg-ink/75" style="height: {{ $day['views'] / $peak * 100 }}%" title="{{ $day['label'] }} · {{ $number($day['views']) }}"></div>
                        @endforeach
                    </div>
                    <div class="mt-2 flex justify-between text-xs text-graphite">
                        <span>{{ $series[0]['label'] }}</span>
                        <span>{{ $series[intdiv(count($series), 2)]['label'] }}</span>
                        <span>{{ $series[array_key_last($series)]['label'] }}</span>
                    </div>
                </div>
                <details class="mt-4 text-sm text-graphite">
                    <summary class="min-h-[44px] cursor-pointer py-2 underline underline-offset-4 focus-visible:outline-2 focus-visible:outline-ink">Consultar valores diários</summary>
                    <div class="max-h-56 overflow-auto" tabindex="0" aria-label="Tabela de visualizações por dia">
                        <table class="w-full text-left">
                            <thead><tr><th scope="col" class="py-1">Dia</th><th scope="col" class="py-1 text-right">Visualizações</th><th scope="col" class="py-1 pl-2 text-right">Únicos estimados</th></tr></thead>
                            <tbody class="divide-y divide-divider">
                                @foreach ($series as $day)
                                    <tr><th scope="row" class="py-1 font-normal">{{ $day['label'] }}</th><td class="py-1 text-right">{{ $number($day['views']) }}</td><td class="py-1 text-right">{{ $optionalNumber($day['unique']) }}</td></tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </details>
            @endif
        </x-admin.section-card>

        <x-admin.section-card title="Dispositivos">
            @if ($deviceTotal === 0)
                <x-admin.empty-state title="Sem dados de dispositivos" description="A distribuição considera as visualizações do período selecionado." />
            @else
                <ul class="space-y-4">
                    @foreach ($stats['devices'] as $device => $views)
                        @php($share = $views / $deviceTotal * 100)
                        <li>
                            <div class="mb-1.5 flex flex-wrap justify-between gap-2 text-sm">
                                <span>{{ $device }}</span>
                                <span class="price-tabular text-graphite">{{ $number($views) }} · {{ number_format($share, 1, ',', '.') }}%</span>
                            </div>
                            <div class="h-1.5 overflow-hidden rounded bg-linen" aria-hidden="true">
                                <div class="h-full rounded bg-ink/70" style="width: {{ $share }}%"></div>
                            </div>
                        </li>
                    @endforeach
                </ul>
            @endif
        </x-admin.section-card>
    </div>

    <div class="grid min-w-0 gap-4 lg:grid-cols-2">
        @foreach ($rankings as $title => $items)
            <x-admin.section-card :title="$title">
                @if ($items === [])
                    <p class="text-sm text-graphite">Nenhum acesso registrado no período.</p>
                @else
                    <ol class="divide-y divide-divider text-sm">
                        @foreach ($items as $item)
                            <li class="flex justify-between gap-3 py-2.5">
                                <span class="min-w-0 wrap-anywhere">{{ $item['name'] }}</span>
                                <span class="price-tabular shrink-0 text-graphite" aria-label="{{ $number($item['views']) }} {{ $title === 'Origens do tráfego' ? 'visitas' : 'visualizações' }}">{{ $number($item['views']) }}</span>
                            </li>
                        @endforeach
                    </ol>
                @endif
            </x-admin.section-card>
        @endforeach
    </div>
</section>
