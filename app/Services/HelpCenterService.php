<?php

namespace App\Services;

use App\Models\StoreSetting;
use Illuminate\Support\Collection;

class HelpCenterService
{
    /**
     * Monta as seções e perguntas frequentes públicas da Central de Ajuda (`/ajuda`),
     * refletindo estritamente as funcionalidades e configurações ativas da loja,
     * sem inventar políticas, garantias ou prazos externos.
     *
     * @return array{
     *     topics: Collection<int, array{slug: string, title: string, description: string, count: int}>,
     *     sections: Collection<int, array{
     *         slug: string,
     *         title: string,
     *         description: string,
     *         items: list<array{question: string, answer: string}>
     *     }>,
     *     total_questions: int
     * }
     */
    public function queryPublicFaq(
        StoreSetting $storeSettings,
        string $searchQuery = '',
        string $topicSlug = '',
    ): array {
        $shippingLabel = trim((string) ($storeSettings->free_shipping_label ?: config('store.free_shipping_label', 'Frete Grátis para Todo o Brasil')));
        $reservationHours = max(1, (int) config('store.orders.reservation_hours', 24));
        $whatsappEnabled = (bool) config('store.checkout.whatsapp_enabled', true);
        $mercadoPagoEnabled = (bool) config('store.checkout.mercado_pago_enabled', false);

        $rawSections = $this->buildSections(
            shippingLabel: $shippingLabel,
            reservationHours: $reservationHours,
            whatsappEnabled: $whatsappEnabled,
            mercadoPagoEnabled: $mercadoPagoEnabled,
        );

        $topics = collect($rawSections)->map(static fn (array $section): array => [
            'slug' => $section['slug'],
            'title' => $section['title'],
            'description' => $section['description'],
            'count' => count($section['items']),
        ]);

        $activeTopic = $topics->contains('slug', $topicSlug) ? $topicSlug : '';
        $needle = mb_strtolower(trim($searchQuery), 'UTF-8');

        $filteredSections = collect($rawSections)
            ->when(
                $activeTopic !== '',
                static fn (Collection $collection): Collection => $collection->where('slug', $activeTopic)
            )
            ->map(static function (array $section) use ($needle): array {
                if ($needle === '') {
                    return $section;
                }

                $sectionMatches = str_contains(mb_strtolower($section['title'].' '.$section['description'], 'UTF-8'), $needle);

                $matchedItems = array_values(array_filter(
                    $section['items'],
                    static function (array $item) use ($needle, $sectionMatches): bool {
                        if ($sectionMatches) {
                            return true;
                        }

                        $haystack = mb_strtolower($item['question'].' '.$item['answer'], 'UTF-8');

                        return str_contains($haystack, $needle);
                    }
                ));

                $section['items'] = $matchedItems;

                return $section;
            })
            ->filter(static fn (array $section): bool => $section['items'] !== [])
            ->values();

        $totalQuestions = (int) $filteredSections->sum(static fn (array $section): int => count($section['items']));

        return [
            'topics' => $topics,
            'sections' => $filteredSections,
            'total_questions' => $totalQuestions,
        ];
    }

    /**
     * @return list<array{
     *     slug: string,
     *     title: string,
     *     description: string,
     *     items: list<array{question: string, answer: string}>
     * }>
     */
    private function buildSections(
        string $shippingLabel,
        int $reservationHours,
        bool $whatsappEnabled,
        bool $mercadoPagoEnabled,
    ): array {
        $checkoutAnswer = match (true) {
            $whatsappEnabled && $mercadoPagoEnabled => 'Ao revisar seus dados de entrega e confirmar os valores exibidos no checkout, você pode concluir seu pedido pelo canal escolhido, registrando o código exclusivo do pedido na loja.',
            $whatsappEnabled => 'Preencha seu nome, contato e endereço completo no checkout, marque a confirmação dos valores exibidos e clique em "Finalizar pelo WhatsApp". O site registra seu pedido com código único e apresenta o botão direto para enviar o resumo à equipe da loja no WhatsApp.',
            $mercadoPagoEnabled => 'Preencha seus dados de contato e endereço no checkout, confirme os valores exibidos no resumo e prossiga pela etapa de fechamento habilitada no site.',
            default => 'Quando a finalização de pedidos estiver temporariamente pausada para manutenção operacional, o aviso correspondente será exibido na sacola antes do preenchimento do checkout.',
        };

        return [
            [
                'slug' => 'como-comprar',
                'title' => 'Compra e Escolha de Numeração',
                'description' => 'Como explorar o acervo, selecionar o aro ou medida ideal e confirmar disponibilidade.',
                'items' => [
                    [
                        'question' => 'Como encontrar uma joia específica no catálogo?',
                        'answer' => 'Utilize o botão de busca no topo da loja para pesquisar pelo nome da peça, coleção ou código SKU, ou navegue pelos filtros de categoria e ordenação na página de Catálogo.',
                    ],
                    [
                        'question' => 'Como escolher a numeração do anel ou o comprimento da corrente?',
                        'answer' => 'Na página de cada joia, todas as variações cadastradas (como numeração de aro, tamanho em centímetros ou peça única) são exibidas com seu respectivo preço e saldo disponível em tempo real. Opções esgotadas aparecem sinalizadas e desabilitadas para evitar erros.',
                    ],
                    [
                        'question' => 'Preciso criar uma conta para comprar na A. Pratas 925?',
                        'answer' => 'Não é obrigatório. Você pode comprar normalmente como visitante informando seus dados de contato e entrega no checkout, ou entrar em sua conta para manter todos os seus pedidos reunidos em "Meus Pedidos".',
                    ],
                    [
                        'question' => 'Posso tirar dúvidas sobre medidas antes de fechar o pedido?',
                        'answer' => 'Sim. Quando o atendimento pelo WhatsApp estiver disponível na página da peça ou na Central de Ajuda, basta acionar o botão de atendimento para conversar com a equipe antes de adicionar à sacola.',
                    ],
                ],
            ],
            [
                'slug' => 'sacola-e-estoque',
                'title' => 'Sacola e Reserva de Estoque',
                'description' => 'Validação em tempo real de quantidades, preços e momento exato da reserva das peças.',
                'items' => [
                    [
                        'question' => 'Adicionar uma joia à sacola já reserva a unidade para mim?',
                        'answer' => "Não. A sacola serve para organizar sua seleção e conferir o resumo, mas não bloqueia unidades para outros compradores. A reserva de estoque acontece no momento em que o pedido é confirmado no checkout, permanecendo reservada por {$reservationHours} horas enquanto aguarda a conclusão do atendimento.",
                    ],
                    [
                        'question' => 'O que acontece se o estoque ou o preço mudar enquanto o item estiver na sacola?',
                        'answer' => 'A loja valida estoque e preços diretamente no servidor a cada atualização. Se uma variação ficar sem saldo suficiente ou tiver valor atualizado antes da finalização, um aviso claro é exibido na sacola para que você ajuste ou revise os itens antes de confirmar o pedido.',
                    ],
                    [
                        'question' => 'Como alterar a quantidade ou remover um item da sacola?',
                        'answer' => 'Acesse a página da Sacola ou abra a gaveta lateral da sacola no topo da loja. Você pode ajustar a quantidade desejada dentro do estoque disponível ou clicar em "Remover" a qualquer momento.',
                    ],
                ],
            ],
            [
                'slug' => 'checkout-whatsapp',
                'title' => 'Finalização pelo WhatsApp',
                'description' => 'Registro seguro do pedido no site e atendimento personalizado para conclusão.',
                'items' => [
                    [
                        'question' => 'Como funciona o fechamento do pedido?',
                        'answer' => $checkoutAnswer,
                    ],
                    [
                        'question' => 'Quais informações vão na mensagem automática do WhatsApp?',
                        'answer' => 'A mensagem inicial do WhatsApp contém o código do pedido, as joias com suas numerações, quantidades e valores. Endereço e outros dados do cadastro ficam fora do link.',
                    ],
                    [
                        'question' => 'O que acontece se a reserva do pedido vencer sem confirmação?',
                        'answer' => 'Caso o prazo de reserva expire sem confirmação de pagamento, o pedido é cancelado automaticamente pelo sistema e as unidades reservadas retornam ao estoque disponível da loja.',
                    ],
                ],
            ],
            [
                'slug' => 'acompanhamento',
                'title' => 'Acompanhamento de Pedidos',
                'description' => 'Consulta de status, código de rastreio e histórico para visitantes e clientes cadastrados.',
                'items' => [
                    [
                        'question' => 'Comprei sem cadastro (como visitante). Como acompanho meu pedido?',
                        'answer' => 'Assim que o pedido é registrado no checkout, você recebe uma página com um link exclusivo de acompanhamento. Guarde ou copie esse endereço: por ele você consulta o status atualizado e o código de rastreio sem precisar de senha.',
                    ],
                    [
                        'question' => 'Comprei usando minha conta. Onde consulto meus pedidos?',
                        'answer' => 'Acesse "Entrar" no topo da loja e abra a área "Meus Pedidos". Lá ficam listados exclusivamente os pedidos realizados na sua conta, com detalhes completos de itens, valores e atualizações.',
                    ],
                    [
                        'question' => 'Onde aparece o código de rastreio da minha entrega?',
                        'answer' => 'Quando o pedido tem o pagamento confirmado e o código de rastreamento é registrado pela equipe administrativa, ele passa a aparecer diretamente nos detalhes do seu pedido (tanto em "Meus Pedidos" quanto no link de acompanhamento visitante).',
                    ],
                ],
            ],
            [
                'slug' => 'frete-e-envio',
                'title' => 'Frete e Envio',
                'description' => 'Condições vigentes de frete e conferência do endereço de entrega.',
                'items' => [
                    [
                        'question' => 'Qual é o valor do frete?',
                        'answer' => "Atualmente a loja opera com {$shippingLabel} (R$ 0,00), aplicado automaticamente na sacola e no resumo final do checkout para qualquer UF brasileira.",
                    ],
                    [
                        'question' => 'Como conferir se informei o endereço correto?',
                        'answer' => 'Antes de marcar a confirmação do resumo no checkout, revise atentamente CEP, UF, cidade, bairro, logradouro, número e complemento. Caso perceba qualquer divergência logo após gerar o pedido, informe imediatamente à equipe pelo WhatsApp citando o código do seu pedido.',
                    ],
                ],
            ],
            [
                'slug' => 'trocas-privacidade',
                'title' => 'Trocas, Privacidade e Atendimento',
                'description' => 'Onde pedir ajuda e exercer seus direitos.',
                'items' => [
                    [
                        'question' => 'Como solicito uma troca ou devolução?',
                        'answer' => 'No rodapé, abra Trocas e Devoluções para consultar os direitos aplicáveis. Depois, fale com a loja pelo canal de atendimento e informe o número do pedido.',
                    ],
                    [
                        'question' => 'Como peço acesso, correção ou exclusão dos meus dados?',
                        'answer' => 'No rodapé, abra Contato e procure Solicitações de privacidade. A confirmação de titularidade e eventuais obrigações legais de guarda são analisadas pela loja.',
                    ],
                    [
                        'question' => 'O que acontece quando fecho o aviso de cookies?',
                        'answer' => 'O navegador lembra apenas que você fechou o aviso. Você pode continuar usando a loja normalmente. Para saber como a loja usa cookies, consulte a Política de Cookies.',
                    ],
                ],
            ],
            [
                'slug' => 'cuidados-prata-925',
                'title' => 'Prata 925 e Conservação das Joias',
                'description' => 'Características naturais da Prata 925 legítima e boas práticas de conservação no dia a dia.',
                'items' => [
                    [
                        'question' => 'O que significa Prata 925?',
                        'answer' => 'A Prata 925 (prata de lei) é composta por 92,5% de prata pura combinada a 7,5% de ligas metálicas que conferem resistência mecânica e durabilidade estrutural para o uso em joalheria.',
                    ],
                    [
                        'question' => 'É normal a Prata 925 escurecer com o tempo?',
                        'answer' => 'Sim. A oxidação é uma reação química superficial e natural da prata legítima quando exposta ao enxofre presente no ar, suor, perfumes ou cosméticos. Trata-se apenas de uma camada externa que pode ser removida com limpeza adequada, recuperando o brilho original da peça.',
                    ],
                    [
                        'question' => 'Quais cuidados ajudam a preservar o brilho da minha joia?',
                        'answer' => 'Evite contato direto da joia com cloro de piscina, água do mar, produtos de limpeza doméstica, cremes e perfumes (aguarde a secagem na pele antes de colocar a peça). Após o uso, passe suavemente uma flanela macia e seca própria para prata e guarde as peças separadamente em local seco e protegido da umidade.',
                    ],
                ],
            ],
        ];
    }
}
