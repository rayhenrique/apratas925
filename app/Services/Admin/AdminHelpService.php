<?php

namespace App\Services\Admin;

use Illuminate\Support\Collection;

class AdminHelpService
{
    /**
     * Filtra as perguntas frequentes administrativas por termo de busca e assunto,
     * entregando atalhos diretos para módulos do painel e capítulos do Manual do Sistema.
     *
     * @return array{
     *     topics: Collection<int, array{slug: string, title: string, count: int}>,
     *     sections: Collection<int, array{
     *         slug: string,
     *         title: string,
     *         description: string,
     *         items: list<array{
     *             question: string,
     *             answer: string,
     *             module_label: string,
     *             module_route: string,
     *             manual_chapter_id: string,
     *             manual_chapter_label: string
     *         }>
     *     }>,
     *     total_questions: int
     * }
     */
    public function queryFaq(string $searchQuery = '', string $topicSlug = ''): array
    {
        $rawSections = $this->faqSections();

        $topics = collect($rawSections)->map(static fn (array $section): array => [
            'slug' => $section['slug'],
            'title' => $section['title'],
            'count' => count($section['items']),
        ]);

        $activeTopic = $topics->contains('slug', $topicSlug) ? $topicSlug : '';
        $needle = mb_strtolower(trim($searchQuery), 'UTF-8');

        $filtered = collect($rawSections)
            ->when(
                $activeTopic !== '',
                static fn (Collection $collection): Collection => $collection->where('slug', $activeTopic)
            )
            ->map(static function (array $section) use ($needle): array {
                if ($needle === '') {
                    return $section;
                }

                $sectionMatches = str_contains(mb_strtolower($section['title'].' '.$section['description'], 'UTF-8'), $needle);

                $section['items'] = array_values(array_filter(
                    $section['items'],
                    static function (array $item) use ($needle, $sectionMatches): bool {
                        if ($sectionMatches) {
                            return true;
                        }

                        $haystack = mb_strtolower($item['question'].' '.$item['answer'].' '.$item['module_label'], 'UTF-8');

                        return str_contains($haystack, $needle);
                    }
                ));

                return $section;
            })
            ->filter(static fn (array $section): bool => $section['items'] !== [])
            ->values();

        return [
            'topics' => $topics,
            'sections' => $filtered,
            'total_questions' => (int) $filtered->sum(static fn (array $s): int => count($s['items'])),
        ];
    }

    /**
     * Retorna os 11 capítulos navegáveis do Manual do Sistema em linguagem objetiva
     * voltada ao proprietário da loja, cobrindo exclusivamente funcionalidades reais.
     *
     * @return list<array{
     *     id: string,
     *     number: string,
     *     title: string,
     *     summary: string,
     *     shortcut_label: string,
     *     shortcut_route: string,
     *     steps: list<string>,
     *     attention: string
     * }>
     */
    public function manualChapters(): array
    {
        return [
            [
                'id' => 'dashboard',
                'number' => '01',
                'title' => 'Dashboard e Indicadores',
                'summary' => 'Como acompanhar rapidamente o pulso diário da loja logo ao entrar no painel.',
                'shortcut_label' => 'Ir para o Dashboard',
                'shortcut_route' => 'admin.dashboard',
                'steps' => [
                    'Observe no topo os quatro cartões principais: total de produtos cadastrados, variações com estoque baixo, valor acumulado de vendas confirmadas e pedidos aguardando atendimento no WhatsApp.',
                    'Utilize a faixa de "Atalhos rápidos" para abrir diretamente os pedidos pendentes, os itens com estoque baixo, o cadastro de nova joia ou as configurações do WhatsApp.',
                    'Em Audiência da loja, escolha 7, 14, 30 ou 90 dias para consultar visualizações, origens, dispositivos e itens mais vistos. Os cartões de hoje, ontem e dos últimos 30 dias mantêm seus próprios recortes. Quando disponíveis, os visitantes únicos são uma estimativa.',
                    'A medição começa desativada. Em Configurações da Loja → Audiência da loja, escolha o modo liberado na avaliação de legítimo interesse e confirme a homologação. Para interromper, escolha Desativada e salve.',
                    'Consulte o quadro "Pedidos por Status" para filtrar com um clique todos os pedidos em cada etapa da operação e o quadro "Alertas de Estoque Baixo" para ir direto à reposição da peça.',
                ],
                'attention' => 'O indicador de Vendas Confirmadas contabiliza apenas pedidos com pagamento já confirmado (Pagos, Enviados ou Entregues), sem somar reservas ainda não pagas.',
            ],
            [
                'id' => 'categorias',
                'number' => '02',
                'title' => 'Cadastro e Organização de Categorias',
                'summary' => 'Como criar coleções (Anéis, Correntes, Brincos, Pulseiras, Pingentes) e definir a ordem em que aparecem na loja.',
                'shortcut_label' => 'Gerenciar Categorias',
                'shortcut_route' => 'admin.categories.index',
                'steps' => [
                    'Acesse "Categorias" no menu lateral e clique em "Nova Categoria". Informe nome, descrição curta da coleção e o número de "Ordem" (números menores aparecem primeiro no menu e na vitrine).',
                    'Adicione uma fotografia em "Capa da coleção" para personalizar a página inicial. Na edição, envie outra foto para substituí-la ou marque "Remover capa atual" e salve.',
                    'Para ocultar temporariamente uma coleção sem apagá-la, use a ação de desativar status; categorias inativas deixam de aparecer na loja pública imediatamente.',
                    'Caso precise enviar uma categoria para a lixeira, certifique-se antes de mover ou enviar para a lixeira os produtos vinculados a ela. Categorias na lixeira podem ser restauradas a qualquer momento.',
                ],
                'attention' => 'Nenhuma categoria é apagada permanentemente pelo painel, preservando o histórico de vendas anteriores.',
            ],
            [
                'id' => 'produtos',
                'number' => '03',
                'title' => 'Cadastro, Edição e Publicação de Produtos',
                'summary' => 'Como cadastrar novas joias em Prata 925, definir preço base e destacar peças na página inicial.',
                'shortcut_label' => 'Gerenciar Produtos',
                'shortcut_route' => 'admin.products.index',
                'steps' => [
                    'Em "Produtos", clique em "Novo Produto". Escolha uma categoria ativa, preencha o nome da joia, a descrição curta (exibida no topo da página da peça), a descrição completa e o preço base.',
                    'Marque "Produto ativo" quando desejar disponibilizar a peça no catálogo e marque "Exibir em destaque na Home" para incluí-la na seleção principal da página inicial.',
                    'Adicione as fotos da joia no próprio cadastro. Depois de salvar, o painel abre a edição para você cadastrar as variações e numerações.',
                    'Para revisar peças trazidas do WooCommerce, filtre os Produtos por inativos. Confira o cadastro e a galeria, compare o saldo da variação com o estoque real e confirme o material e o preço por unidade.',
                    'Use o relatório privado para localizar itens que precisam de revisão. A loja vende apenas joias em Prata 925 com preço fixo por unidade.',
                    'Para publicar várias joias, ative as categorias revisadas e abra Produtos > Publicação em lote. Marque as peças da página, confirme a revisão e selecione Publicar joias selecionadas. Confira o resultado e trate as pendências antes de repetir.',
                    'Uma joia ativa pode aparecer na vitrine sem estar à venda quando a variação está inativa. Confira a variação, o saldo, o preço e a foto principal antes de disponibilizá-la para compra.',
                    'Quando uma foto antiga é recuperada, confira a galeria e a imagem principal antes de publicar a joia. As fotos já revisadas são preservadas. A recuperação mantém a visibilidade atual da peça.',
                ],
                'attention' => 'Para que uma cliente consiga adicionar a joia à sacola, o produto precisa estar ativo, em uma categoria ativa e possuir ao menos uma variação ativa com estoque maior que zero.',
            ],
            [
                'id' => 'fotografias',
                'number' => '04',
                'title' => 'Envio, Ordenação e Substituição de Fotografias',
                'summary' => 'Como montar a galeria de fotos de cada joia mantendo nitidez e proporção editorial.',
                'shortcut_label' => 'Abrir Produtos',
                'shortcut_route' => 'admin.products.index',
                'steps' => [
                    'Ao criar ou editar um produto, selecione uma ou mais fotos JPEG, PNG ou WebP ou arraste os arquivos para a área de envio. Confira os limites exibidos no formulário.',
                    'Confira as prévias e use as setas para organizar a ordem de envio. Remova da lista qualquer foto que não queira salvar e marque a principal, se desejar.',
                    'Na edição, as fotos novas entram no fim da galeria. A principal atual continua selecionada, a menos que você escolha outra.',
                    'Preencha o texto alternativo descrevendo a joia (importante para acessibilidade e buscadores) e marque se ela deve ser a "Imagem Principal" exibida nos cartões da vitrine.',
                    'Para trocar a ordem das miniaturas, altere o número de "Ordem" e clique em "Atualizar". Você também pode substituir o arquivo de uma imagem existente, clicar em "Tornar principal" ou remover fotos antigas.',
                ],
                'attention' => 'Se um produto ainda não tiver foto cadastrada, a loja exibe automaticamente o selo editorial A.925 sem quebrar o visual da vitrine.',
            ],
            [
                'id' => 'variacoes',
                'number' => '05',
                'title' => 'Variações, Numerações, SKUs e Preços',
                'summary' => 'Como cadastrar aros de anel, tamanhos de corrente ou peça única com código SKU exclusivo e preço diferenciado opcional.',
                'shortcut_label' => 'Ver Variações & Estoque',
                'shortcut_route' => 'admin.variants.index',
                'steps' => [
                    'Na seção "Variações, SKUs e Estoque Disponível" dentro da edição do produto, informe o rótulo visível para a cliente (ex.: "Aro 16", "45 cm" ou "Único") e um código SKU exclusivo (ex.: "AP-AN-SOL-16").',
                    'Deixe o campo "Preço específico" em branco quando a variação seguir o preço base do produto, ou preencha um valor próprio quando medidas maiores tiverem preço diferenciado.',
                    'Defina o estoque inicial no momento da criação. Depois de criada, você pode editar rótulo, SKU, preço específico e status ativo/inativo sem afetar o saldo de estoque em andamento.',
                ],
                'attention' => 'Na vitrine da loja, cada cartão exibe sempre o menor preço efetivo entre as variações disponíveis em estoque daquela joia.',
            ],
            [
                'id' => 'estoque',
                'number' => '06',
                'title' => 'Entradas, Saídas e Reservas de Estoque',
                'summary' => 'Como funciona o saldo disponível para venda e como registrar chegadas de lote ou baixas manuais com segurança.',
                'shortcut_label' => 'Ajustar Estoque',
                'shortcut_route' => 'admin.variants.index',
                'steps' => [
                    'O número exibido em "Estoque disponível" representa exatamente as unidades livres para novas compras — unidades já reservadas em pedidos pendentes ficam separadas.',
                    'Para repor mercadoria ou corrigir saldo, escolha "+ Entrada" ou "- Saída" ao lado da variação (na tela do produto ou na listagem "Variações & Estoque"), informe a quantidade e clique em "Ajustar Estoque".',
                    'Utilize sempre entradas e saídas explícitas em vez de sobrescrever números fixos: isso impede conflitos caso uma cliente feche um pedido no mesmo instante em que você estiver atualizando o painel.',
                ],
                'attention' => 'Adicionar itens à sacola não reserva estoque; a reserva automática acontece somente quando a cliente conclui o envio do checkout.',
            ],
            [
                'id' => 'pedidos',
                'number' => '07',
                'title' => 'Gerenciamento de Pedidos',
                'summary' => 'Como consultar pedidos recebidos, filtrar por etapa e registrar anotações internas da equipe.',
                'shortcut_label' => 'Abrir Pedidos',
                'shortcut_route' => 'admin.orders.index',
                'steps' => [
                    'Em "Pedidos", utilize a busca por código (AP-...), nome ou e-mail da cliente e o filtro de status para localizar rapidamente qualquer venda.',
                    'Ao abrir os detalhes de um pedido, confira o endereço completo de entrega, o telefone/WhatsApp da cliente, os itens com preço fixado no momento da compra e as observações deixadas pela compradora.',
                    'Use o quadro "Notas Internas da Administração" para registrar combinações de atendimento, comprovantes conferidos ou detalhes operacionais visíveis exclusivamente para administradores.',
                ],
                'attention' => 'As observações escritas pela cliente no checkout ficam protegidas apenas para leitura, enquanto suas notas internas jamais aparecem para a cliente.',
            ],
            [
                'id' => 'pagamento',
                'number' => '08',
                'title' => 'Confirmação Manual de Pagamento',
                'summary' => 'Quando e como marcar um pedido do WhatsApp como Pago.',
                'shortcut_label' => 'Pedidos Aguardando WhatsApp',
                'shortcut_route' => 'admin.orders.index',
                'steps' => [
                    'Quando a cliente finaliza pelo site e envia a mensagem no WhatsApp, o pedido nasce com status "Aguardando WhatsApp" e com as peças já reservadas.',
                    'Após combinar e conferir o recebimento efetivo do valor, abra o pedido no painel e clique em "Confirmar Pagamento".',
                    'O pedido avançará para o status "Pago" sem descontar o estoque novamente, pois as unidades já haviam sido reservadas na abertura do pedido.',
                ],
                'attention' => 'Se o prazo de reserva do pedido já tiver vencido sem confirmação, o botão de confirmar pagamento fica bloqueado para proteger o estoque.',
            ],
            [
                'id' => 'cancelamento',
                'number' => '09',
                'title' => 'Cancelamento, Expiração e Restauração de Estoque',
                'summary' => 'Como funcionam a liberação automática de reservas vencidas e o cancelamento manual.',
                'shortcut_label' => 'Ver Pedidos',
                'shortcut_route' => 'admin.orders.index',
                'steps' => [
                    'Pedidos pendentes possuem prazo de reserva (padrão de 24 horas). Quando esse prazo expira sem confirmação de pagamento, a rotina automática cancela o pedido e devolve as peças ao estoque disponível uma única vez.',
                    'Se a cliente desistir antes do vencimento (ou se desejar liberar imediatamente uma reserva vencida), informe o motivo do cancelamento nos detalhes do pedido e clique em "Cancelar Pedido".',
                    'Em ambos os casos, a devolução das unidades ao estoque disponível ocorre uma única vez de forma controlada, e pedidos cancelados não podem ser reabertos.',
                ],
                'attention' => 'Caso a cliente queira comprar novamente após um cancelamento ou expiração, basta orientá-la a registrar um novo pedido na loja.',
            ],
            [
                'id' => 'rastreio',
                'number' => '10',
                'title' => 'Código de Rastreio, Envio e Entrega',
                'summary' => 'Como informar o código de postagem à cliente, concluir o fluxo logístico e gerenciar o link visitante.',
                'shortcut_label' => 'Gerenciar Entregas',
                'shortcut_route' => 'admin.orders.index',
                'steps' => [
                    'Assim que o pedido estiver com status "Pago", informe o código de rastreio no campo "Código de Rastreamento" e clique em "Atualizar Rastreio" (ou informe-o diretamente ao clicar em "Marcar como Enviado").',
                    'Quando a encomenda for postada, acione "Marcar como Enviado"; após a confirmação de recebimento pela cliente, finalize clicando em "Marcar como Entregue".',
                    'Em compras feitas sem cadastro, o painel também permite revogar o link público de acompanhamento visitante caso a cliente solicite bloqueio do endereço compartilhado.',
                ],
                'attention' => 'Sempre que você atualiza o rastreio ou avança o status para Enviado/Entregue, a cliente visualiza a atualização imediatamente na página do pedido.',
            ],
            [
                'id' => 'configuracoes',
                'number' => '11',
                'title' => 'Configurações da Loja',
                'summary' => 'Como atualizar os dados empresariais, o atendimento e a mensagem de frete grátis.',
                'shortcut_label' => 'Abrir Configurações',
                'shortcut_route' => 'admin.settings.edit',
                'steps' => [
                    'Acesse "Configurações" no menu lateral para editar o número oficial de WhatsApp da loja e o texto exibido na faixa superior e nos selos de frete grátis.',
                    'Informe sempre o número completo com código do Brasil (55) + DDD + número (ex.: 5511987654321).',
                    'Ao salvar, todos os botões de atendimento da Home, Catálogo, páginas de joias, Checkout e resumos de pedidos passam imediatamente a direcionar para o novo número.',
                    'Em Dados empresariais, preencha somente as informações autorizadas para divulgação. Elas aparecem no rodapé, no Contato e nas páginas legais. O e-mail da loja também recebe pedidos de privacidade.',
                    'Deixe o CNPJ em branco até obter o número oficial. A pendência aparece apenas no painel. Revise as minutas com o responsável antes de aprová-las.',
                ],
                'attention' => 'Antes de divulgar a loja ao público, faça sempre um teste clicando no botão de WhatsApp da página inicial para confirmar se abre a conversa correta.',
            ],
            [
                'id' => 'atualizacoes-da-loja',
                'number' => '12',
                'title' => 'Atualizações da Loja',
                'summary' => 'Como o responsável pela hospedagem consulta e instala uma atualização publicada.',
                'shortcut_label' => 'Histórico de Versões',
                'shortcut_route' => 'admin.releases.index',
                'steps' => [
                    'No terminal do servidor, use bash deploy.sh --check para conferir se há uma versão estável mais recente e bash deploy.sh --dry-run para simular a atualização.',
                    'Use bash deploy.sh para iniciar a atualização mais recente. Confira a versão indicada e digite a identificação exibida para confirmar.',
                    'A instalação faz uma cópia de segurança e coloca a loja em manutenção enquanto aplica a atualização. Ao terminar, confira a vitrine, a sacola e o painel.',
                ],
                'attention' => 'O responsável pela hospedagem deve seguir o DEPLOY.md para a primeira instalação do recurso e para recuperar uma atualização interrompida.',
            ],
            [
                'id' => 'usuarios',
                'number' => '13',
                'title' => 'Gestão de Usuários e Perfis de Acesso',
                'summary' => 'Como consultar clientes cadastrados, criar novos administradores e manter a segurança das contas.',
                'shortcut_label' => 'Gerenciar Usuários',
                'shortcut_route' => 'admin.users.index',
                'steps' => [
                    'Acesse "Usuários" no menu lateral para pesquisar contas por nome, e-mail ou telefone, filtrar entre Clientes e Administradores e abrir os detalhes de cada cadastro.',
                    'Para criar ou editar uma conta, preencha nome, e-mail, telefone opcional e o perfil de acesso. Na edição, deixe a senha em branco para mantê-la inalterada.',
                    'Alterações sensíveis (criar ou promover administrador, trocar senha, mudar perfil, alterar e-mail administrativo ou excluir uma conta) exigem confirmar sua senha atual de administrador e encerram sessões e links de recuperação anteriores.',
                ],
                'attention' => 'Por proteção da operação, não é possível excluir ou rebaixar a própria conta administrativa, remover o último administrador ativo nem excluir usuários que possuam pedidos vinculados.',
            ],
        ];
    }

    /**
     * @return list<array{
     *     slug: string,
     *     title: string,
     *     description: string,
     *     items: list<array{
     *         question: string,
     *         answer: string,
     *         module_label: string,
     *         module_route: string,
     *         manual_chapter_id: string,
     *         manual_chapter_label: string
     *     }>
     * }>
     */
    private function faqSections(): array
    {
        return [
            [
                'slug' => 'catalogo-e-fotos',
                'title' => 'Catálogo, Coleções e Fotografias',
                'description' => 'Dúvidas rápidas sobre publicação de produtos, vitrine da Home e fotos.',
                'items' => [
                    [
                        'question' => 'Como publico várias joias importadas de uma vez?',
                        'answer' => 'Abra Produtos > Publicação em lote. Confira categoria, foto principal, Prata 925, preço por unidade e estoque. Marque as joias revisadas e confirme. O painel informa quais peças ficaram pendentes.',
                        'module_label' => 'Revisar Produtos',
                        'module_route' => 'admin.products.index',
                        'manual_chapter_id' => 'produtos',
                        'manual_chapter_label' => 'Capítulo 03 — Produtos',
                    ],
                    [
                        'question' => 'Cadastrei um produto, mas ele ainda não permite compra na loja. O que conferir?',
                        'answer' => 'Verifique três pontos: (1) se a categoria do produto está ativa, (2) se a caixa "Produto ativo" está marcada e (3) se há pelo menos uma variação ativa cadastrada com estoque disponível maior que zero.',
                        'module_label' => 'Revisar Produtos',
                        'module_route' => 'admin.products.index',
                        'manual_chapter_id' => 'produtos',
                        'manual_chapter_label' => 'Capítulo 03 — Produtos',
                    ],
                    [
                        'question' => 'Por que não consigo enviar uma categoria para a lixeira?',
                        'answer' => 'Por segurança operacional, categorias que ainda possuem produtos vinculados não podem ser movidas para a lixeira. Mova os produtos para outra categoria ou envie-os para a lixeira primeiro.',
                        'module_label' => 'Abrir Categorias',
                        'module_route' => 'admin.categories.index',
                        'manual_chapter_id' => 'categorias',
                        'manual_chapter_label' => 'Capítulo 02 — Categorias',
                    ],
                    [
                        'question' => 'Como defino a foto de capa de uma coleção?',
                        'answer' => 'Abra a categoria no painel e envie uma fotografia JPEG, PNG ou WebP de até 5 MB no campo "Capa da coleção". Sem capa própria, a vitrine pode mostrar a foto de uma joia disponível dessa coleção.',
                        'module_label' => 'Abrir Categorias',
                        'module_route' => 'admin.categories.index',
                        'manual_chapter_id' => 'categorias',
                        'manual_chapter_label' => 'Capítulo 02 — Categorias',
                    ],
                    [
                        'question' => 'Como envio várias fotos ao cadastrar uma joia?',
                        'answer' => 'Em “Adicionar fotos”, selecione os arquivos ou arraste-os para o formulário. Confira as prévias, organize a ordem com as setas e escolha a principal. As fotos são gravadas quando você salva o produto.',
                        'module_label' => 'Gerenciar Produtos',
                        'module_route' => 'admin.products.index',
                        'manual_chapter_id' => 'fotografias',
                        'manual_chapter_label' => 'Capítulo 04 — Fotografias',
                    ],
                    [
                        'question' => 'Qual formato e proporção de foto ficam melhores na vitrine?',
                        'answer' => 'Utilize arquivos JPEG, PNG ou WebP de até 5 MB em orientação vertical (proporção 4:5). Sempre defina uma foto como "Imagem Principal" para destacá-la nos cartões do catálogo e na Home.',
                        'module_label' => 'Gerenciar Produtos',
                        'module_route' => 'admin.products.index',
                        'manual_chapter_id' => 'fotografias',
                        'manual_chapter_label' => 'Capítulo 04 — Fotografias',
                    ],
                ],
            ],
            [
                'slug' => 'variacoes-e-estoque',
                'title' => 'Numerações, Preços e Estoque',
                'description' => 'Ajustes de entrada/saída, reservas ativas e preços por medida.',
                'items' => [
                    [
                        'question' => 'Por que o estoque é alterado por "+ Entrada" e "- Saída" em vez de digitar o saldo final?',
                        'answer' => 'Registrar entradas e saídas garante que, se uma cliente finalizar um pedido no exato momento em que você estiver repondo mercadoria, nenhuma venda seja perdida nem sobrescrita por engano.',
                        'module_label' => 'Variações & Estoque',
                        'module_route' => 'admin.variants.index',
                        'manual_chapter_id' => 'estoque',
                        'manual_chapter_label' => 'Capítulo 06 — Estoque e Reservas',
                    ],
                    [
                        'question' => 'Se eu alterar o preço de uma joia hoje, os pedidos já abertos mudam de valor?',
                        'answer' => 'Não. Cada pedido registra o valor exato confirmado pela cliente no momento da compra. Novos preços valem apenas para sacolas em aberto e compras futuras.',
                        'module_label' => 'Variações & Estoque',
                        'module_route' => 'admin.variants.index',
                        'manual_chapter_id' => 'variacoes',
                        'manual_chapter_label' => 'Capítulo 05 — Variações e Preços',
                    ],
                ],
            ],
            [
                'slug' => 'pedidos-e-pagamentos',
                'title' => 'Pedidos, Pagamentos e Rastreio',
                'description' => 'Confirmação de recebimento, reservas vencidas, cancelamento e postagem.',
                'items' => [
                    [
                        'question' => 'O botão "Confirmar Pagamento" está bloqueado com aviso de reserva vencida. Como proceder?',
                        'answer' => 'Quando o prazo de reserva do pedido expira sem confirmação, o sistema bloqueia a confirmação tardia para evitar vender uma unidade que já deve retornar ao estoque. Cancele o pedido vencido e, se a cliente ainda desejar a peça, oriente a abertura de um novo pedido.',
                        'module_label' => 'Ver Pedidos',
                        'module_route' => 'admin.orders.index',
                        'manual_chapter_id' => 'pagamento',
                        'manual_chapter_label' => 'Capítulo 08 — Confirmação de Pagamento',
                    ],
                    [
                        'question' => 'Confirmar o pagamento desconta o estoque de novo?',
                        'answer' => 'Não. A unidade já foi reservada no momento em que a cliente gerou o pedido no site. A confirmação apenas oficializa a venda e libera a etapa de envio e rastreio.',
                        'module_label' => 'Pedidos Pendentes',
                        'module_route' => 'admin.orders.index',
                        'manual_chapter_id' => 'pagamento',
                        'manual_chapter_label' => 'Capítulo 08 — Confirmação de Pagamento',
                    ],
                    [
                        'question' => 'Como informar ou corrigir o código de rastreio depois que o pedido já foi enviado?',
                        'answer' => 'Abra os detalhes do pedido (em status Pago, Enviado ou Entregue), digite o código atualizado em "Código de Rastreamento" e clique em "Atualizar Rastreio".',
                        'module_label' => 'Gerenciar Pedidos',
                        'module_route' => 'admin.orders.index',
                        'manual_chapter_id' => 'rastreio',
                        'manual_chapter_label' => 'Capítulo 10 — Rastreio e Entrega',
                    ],
                ],
            ],
            [
                'slug' => 'usuarios-e-acessos',
                'title' => 'Usuários e Perfis de Acesso',
                'description' => 'Cadastro de clientes e administradores, senhas fortes e regras de exclusão.',
                'items' => [
                    [
                        'question' => 'Por que o painel pediu minha senha atual ao cadastrar ou editar um administrador?',
                        'answer' => 'Operações que alteram privilégios ou acesso (criar ou promover um administrador, redefinir senha, trocar perfil, alterar e-mail de administrador ou excluir uma conta) exigem a confirmação da sua senha atual para proteger a loja contra ações indevidas.',
                        'module_label' => 'Abrir Usuários',
                        'module_route' => 'admin.users.index',
                        'manual_chapter_id' => 'usuarios',
                        'manual_chapter_label' => 'Capítulo 13 — Usuários e Acessos',
                    ],
                    [
                        'question' => 'Por que não consigo excluir determinado cliente ou administrador?',
                        'answer' => 'Por segurança e preservação do histórico comercial, o sistema bloqueia a exclusão de contas que possuem pedidos vinculados, da sua própria conta conectada e do último administrador ativo do painel.',
                        'module_label' => 'Abrir Usuários',
                        'module_route' => 'admin.users.index',
                        'manual_chapter_id' => 'usuarios',
                        'manual_chapter_label' => 'Capítulo 13 — Usuários e Acessos',
                    ],
                ],
            ],
            [
                'slug' => 'configuracoes-e-suporte',
                'title' => 'Dados empresariais, atendimento e atualizações',
                'description' => 'Cadastro da loja, número de atendimento e consulta às melhorias publicadas.',
                'items' => [
                    [
                        'question' => 'Como entendo os cliques no WhatsApp e as visualizações do painel?',
                        'answer' => 'Na seção Audiência da loja, escolha um período para ver os totais e abra Como os indicadores são calculados. Cliques no WhatsApp contam interações nos links da vitrine. Pedidos realizados e pagamentos são contados pelas datas de registro e confirmação. A medição de audiência só começa após a aprovação do responsável.',
                        'module_label' => 'Dashboard',
                        'module_route' => 'admin.dashboard',
                        'manual_chapter_id' => 'dashboard',
                        'manual_chapter_label' => 'Capítulo 01 — Dashboard',
                    ],
                    [
                        'question' => 'Onde atualizo os dados empresariais da loja?',
                        'answer' => 'Abra Configurações da Loja e preencha Dados empresariais com as informações autorizadas para divulgação. Deixe o CNPJ em branco até obter o número oficial.',
                        'module_label' => 'Configurações da Loja',
                        'module_route' => 'admin.settings.edit',
                        'manual_chapter_id' => 'configuracoes',
                        'manual_chapter_label' => 'Capítulo 11 — Configurações',
                    ],
                    [
                        'question' => 'Em qual formato devo cadastrar o número de WhatsApp da loja?',
                        'answer' => 'Digite sempre o código do país 55 seguido do DDD com 2 dígitos e do número (exemplo: 5511987654321). A atualização vale imediatamente em todas as páginas da loja.',
                        'module_label' => 'Configurações da Loja',
                        'module_route' => 'admin.settings.edit',
                        'manual_chapter_id' => 'configuracoes',
                        'manual_chapter_label' => 'Capítulo 11 — Configurações',
                    ],
                    [
                        'question' => 'Onde posso rever as novidades das versões anteriores do painel?',
                        'answer' => 'Acesse "Histórico de Versões" no grupo Suporte do menu lateral. Lá estão registradas todas as entregas com data, resumo prático e opção de reabrir os destaques de cada versão.',
                        'module_label' => 'Histórico de Versões',
                        'module_route' => 'admin.releases.index',
                        'manual_chapter_id' => 'dashboard',
                        'manual_chapter_label' => 'Capítulo 01 — Dashboard',
                    ],
                    [
                        'question' => 'Como verifico se há uma atualização disponível para a loja?',
                        'answer' => 'O responsável pela hospedagem pode consultar a versão estável mais recente com bash deploy.sh --check. A consulta não inicia a instalação.',
                        'module_label' => 'Histórico de Versões',
                        'module_route' => 'admin.releases.index',
                        'manual_chapter_id' => 'atualizacoes-da-loja',
                        'manual_chapter_label' => 'Capítulo 12 — Atualizações da Loja',
                    ],
                    [
                        'question' => 'Como atender pedidos de acesso ou exclusão de dados?',
                        'answer' => 'Use o canal de privacidade, confirme a titularidade de forma proporcional e verifique as obrigações de guarda antes de excluir qualquer registro. Não solicite senha nem CPF por chat.',
                        'module_label' => 'Contato da loja',
                        'module_route' => 'legal.contato',
                        'manual_chapter_id' => 'configuracoes',
                        'manual_chapter_label' => 'Capítulo 11 — Configurações',
                    ],
                ],
            ],
        ];
    }
}
