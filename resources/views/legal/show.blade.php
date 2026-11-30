@extends('layouts.app')

@php($supplierEmailUrl = isset($supplier['email']) ? 'mailto:'.str_replace('%40', '@', rawurlencode($supplier['email'])) : null)

@section('title', $title.' — A. Pratas 925')
@section('meta_description', $description)
@section('canonical', route('legal.'.$document))
@if (! $published)
    @section('robots', 'noindex, follow')
@endif

@section('content')
    <article class="editorial-container max-w-3xl space-y-7 py-12 text-sm leading-relaxed text-graphite sm:text-base">
        <header class="space-y-3 border-b border-divider pb-5">
            <h1 class="font-display text-3xl leading-tight text-ink sm:text-4xl">{{ $title }}</h1>
            <p>Documento {{ \App\Services\LegalDocuments::VERSION }} · Atualizado em {{ \Illuminate\Support\Carbon::parse(\App\Services\LegalDocuments::UPDATED)->format('d/m/Y') }}</p>
            @if (! $published)
                <p class="text-sm font-medium text-ink">Texto em revisão jurídica e comercial.</p>
            @endif
        </header>

        @switch($document)
            @case('termos-de-uso')
                <section class="space-y-2">
                    <h2 class="font-display text-xl text-ink">Produtos, preços e pedidos</h2>
                    <p>A loja apresenta joias em prata 925 com preço por unidade em reais. Consulte as características, medidas e disponibilidade da variação. Revise a sacola, seus dados e o total antes de registrar o pedido. Se o preço ou o estoque mudar durante a compra, confira o resumo atualizado antes de confirmar.</p>
                    <p>O registro do pedido reserva as unidades disponíveis até o prazo informado na página de acompanhamento. Continue pelo WhatsApp para combinar o pagamento e o envio. O registro do pedido não confirma o pagamento. Confira a página de acompanhamento para ver a situação atual.</p>
                    <p>Consulte também a <a class="underline" href="{{ route('legal.politica-de-entrega') }}">Política de Entrega</a> e as condições de <a class="underline" href="{{ route('legal.trocas-e-devolucoes') }}">Trocas e Devoluções</a>.</p>
                </section>
                <section class="space-y-2">
                    <h2 class="font-display text-xl text-ink">Textos, marca e fotografias</h2>
                    <p>Marcas, fotografias e outros conteúdos pertencem a seus titulares. Seu uso deve respeitar as licenças aplicáveis e as permissões previstas em lei. Consulte a <a class="underline" href="https://www.planalto.gov.br/ccivil_03/leis/l9610.htm">Lei de Direitos Autorais</a>.</p>
                </section>
                @break
            @case('politica-de-privacidade')
                <section class="space-y-2">
                    <h2 class="font-display text-xl text-ink">Dados, finalidades e compartilhamento</h2>
                    <p>Usamos os dados informados na conta para autenticação e atendimento. Para registrar e cumprir pedidos, usamos nome, contato, endereço, itens, valores e informações do pedido. As operações de compra e atendimento se apoiam na execução do contrato ou em providências solicitadas antes da compra. Obrigações fiscais e de guarda seguem a legislação aplicável. Sessões e controles de segurança ajudam a proteger a loja e os pedidos.</p>
                    <p>Ao prosseguir pelo WhatsApp, o aplicativo recebe a mensagem com os itens, o código e os valores do pedido. O atendimento por lá também se sujeita às políticas do serviço. Podemos compartilhar dados necessários com fornecedores de hospedagem, comunicação ou entrega, quando usados para executar o serviço, e com autoridades quando houver obrigação legal.</p>
                </section>
                <section class="space-y-2">
                    <h2 class="font-display text-xl text-ink">Audiência da loja</h2>
                    @if (\App\Services\StorefrontAudience::enabled())
                        <p>Contabilizamos visualizações das páginas públicas, entradas na vitrine e cliques em links de WhatsApp para entender o uso da loja. Guardamos totais diários por página, produto, coleção, tipo de dispositivo ou domínio externo de origem, conforme a interação. Guardamos o domínio sem o endereço completo da página de origem.</p>
                        @if (\App\Services\StorefrontAudience::estimatesUniques())
                            <p>Para estimar quantos grupos diferentes visitaram a loja no período, usamos em memória um trecho da rede e o tipo de dispositivo. Guardamos somente resumos numéricos diários. Redes compartilhadas e mudanças de conexão podem afetar a estimativa.</p>
                        @endif
                        <p>Os dados de audiência são eliminados após 90 dias. A medição dispensa cookies analíticos. Endereços IP completos, detalhes completos do navegador, termos de busca e histórico individual ficam fora das estatísticas. Os sinais “Não rastrear” e Global Privacy Control são respeitados quando enviados pelo navegador.</p>
                    @else
                        <p>A medição de audiência está desativada.</p>
                    @endif
                </section>
                <section class="space-y-2">
                    <h2 class="font-display text-xl text-ink">Guarda, proteção e seus direitos</h2>
                    <p>Os dados são mantidos enquanto necessários à finalidade, às obrigações legais ou ao exercício regular de direitos. A eliminação é analisada conforme a <a class="underline" href="https://www2.camara.leg.br/legin/fed/lei/2018/lei-13709-14-agosto-2018-787077-normaatualizada-pl.html">LGPD</a>. Registros sujeitos a retenção obrigatória são preservados. A loja usa controles de acesso e protege o acompanhamento de pedidos com acesso restrito.</p>
                    <p>Use a página de <a class="underline" href="{{ route('legal.contato') }}#privacidade">Contato e privacidade</a> para solicitar confirmação de tratamento, acesso, correção, eliminação, informação sobre compartilhamentos e outros direitos aplicáveis. Podemos pedir informações proporcionais para confirmar a titularidade. Evite enviar senhas ou documentos antes de receber orientações.</p>
                </section>
                @break
            @case('politica-de-cookies')
                <section class="space-y-2">
                    <h2 class="font-display text-xl text-ink">Cookies essenciais</h2>
                    <p>O cookie de sessão mantém a navegação, a sacola e a autenticação. O cookie XSRF-TOKEN ajuda a proteger formulários contra falsificação de requisições. Se você escolher manter a conta conectada, um cookie de autenticação permite reconhecer a sessão nas próximas visitas.</p>
                    <p>Esta aplicação não usa cookies opcionais de publicidade ou medição. Você pode apagar ou bloquear cookies no navegador. Isso pode encerrar a sessão ou impedir o uso da sacola e de formulários.</p>
                    <p>Ao fechar o aviso ou clicar em “Entendi”, o navegador guarda apenas a dispensa da mensagem. Essa informação não autoriza rastreamento. Você pode apagá-la ao limpar os dados deste site no navegador.</p>
                    @if (\App\Services\StorefrontAudience::enabled())
                        <p>A medição de audiência reúne totais de entradas, visualizações e cliques sem cookies analíticos. Consulte a Política de Privacidade para saber como esses totais são gerados e por quanto tempo são guardados.</p>
                    @endif
                    <p>Veja a <a class="underline" href="{{ route('legal.politica-de-privacidade') }}">Política de Privacidade</a> e o <a class="underline" href="https://www.gov.br/anpd/pt-br/centrais-de-conteudo/materiais-educativos-e-publicacoes/guia_orientativo_cookies_e_protecao_de_dados_pessoais">guia de cookies da ANPD</a>.</p>
                </section>
                @break
            @case('trocas-e-devolucoes')
                <section class="space-y-2">
                    <h2 class="font-display text-xl text-ink">Arrependimento, defeitos e reembolso</h2>
                    <p>Em compras a distância, você pode exercer o direito de arrependimento em até sete dias contados da assinatura do contrato ou do recebimento do produto, conforme o art. 49 do <a class="underline" href="https://www.planalto.gov.br/ccivil_03/leis/l8078compilado.htm">Código de Defesa do Consumidor</a>. Nessa hipótese, os valores pagos são devolvidos conforme a lei.</p>
                    <p>Para produtos duráveis, o prazo legal para reclamar de vício aparente ou de fácil constatação é de 90 dias, contado da entrega. Para vício oculto, o prazo começa quando o problema se torna evidente. O atendimento observa as soluções previstas no CDC para cada caso.</p>
                    <p>Para pedir cancelamento, troca, devolução ou reembolso, <a class="underline" href="{{ route('legal.contato') }}">fale com a loja</a> com o número do pedido. Informe o que ocorreu para receber orientação sobre o andamento. As solicitações de troca por preferência seguem as condições comerciais informadas pela loja, assegurados os direitos legais.</p>
                </section>
                @break
            @case('politica-de-entrega')
                <section class="space-y-2">
                    <h2 class="font-display text-xl text-ink">Endereço, envio e acompanhamento</h2>
                    <p>Revise o endereço e o frete no resumo antes de confirmar o pedido. A loja informa as condições de envio pelo atendimento. O registro da reserva não equivale a pagamento confirmado ou postagem. O acompanhamento do pedido mostra o status e, quando cadastrado, o código de rastreio.</p>
                    <p>Em caso de erro no endereço, atraso, extravio ou problema na entrega, <a class="underline" href="{{ route('legal.contato') }}">fale com a loja</a> com o número do pedido.</p>
                </section>
                @break
            @case('contato')
                <section class="space-y-2">
                    <h2 class="font-display text-xl text-ink">Atendimento e pedidos</h2>
                    @if ($whatsapp)
                        <p><a class="underline" href="{{ $whatsapp }}" target="_blank" rel="noopener noreferrer">Falar com a loja pelo WhatsApp</a></p>
                    @endif
                    @isset($supplier['email'])
                        <p><a class="underline break-all" href="{{ $supplierEmailUrl }}">{{ $supplier['email'] }}</a></p>
                    @endisset
                    @if (! isset($supplier['email']) && ! $whatsapp)
                        <p>O canal de atendimento está temporariamente indisponível.</p>
                    @endif
                    <p>Para dúvidas sobre um pedido, informe seu número. Também é possível consultar <a class="underline" href="{{ route('help.index') }}">a Central de Ajuda</a>.</p>
                </section>
                <section id="privacidade" class="space-y-2 scroll-mt-32">
                    <h2 class="font-display text-xl text-ink">Solicitações de privacidade</h2>
                    @if (isset($supplier['email']))
                        <p>Escreva para <a class="underline break-all" href="{{ $supplierEmailUrl }}">{{ $supplier['email'] }}</a> para pedir acesso, correção, exclusão ou exercer outros direitos.</p>
                    @elseif ($whatsapp)
                        <p>Use o WhatsApp de atendimento acima e peça o encaminhamento da sua solicitação de privacidade.</p>
                    @else
                        <p>O canal de privacidade ainda está em configuração.</p>
                    @endif
                    <p>Descreva a solicitação sem enviar senhas, CPF ou cópias de documentos na primeira mensagem.</p>
                </section>
                @break
            @case('sobre')
                <section class="space-y-2">
                    <h2 class="font-display text-xl text-ink">Nossa loja</h2>
                    <p>A A. Pratas 925 é uma loja de joias em prata 925 com catálogo, compra por unidade e atendimento pelo WhatsApp. Na vitrine você pode consultar as descrições, fotografias, preços e tamanhos disponíveis.</p>
                    <p><a class="underline" href="{{ route('products.index') }}">Conheça as joias</a> ou <a class="underline" href="{{ route('legal.contato') }}">fale com a loja</a>.</p>
                </section>
                @break
        @endswitch

        <section class="space-y-2 border-t border-divider pt-5">
            <h2 class="font-display text-xl text-ink">Identificação do fornecedor</h2>
            @if ($supplier)
                <x-legal.supplier :supplier="$supplier" />
            @else
                <p>Os dados de identificação serão publicados após confirmação pelo responsável pela loja.</p>
            @endif
        </section>
    </article>
@endsection
