# A. Pratas 925

**Loja virtual de joias em Prata 925, com vitrine editorial e atendimento pelo WhatsApp.**

[![Versão v0.7.0](https://img.shields.io/badge/vers%C3%A3o-v0.7.0-303036)](CHANGELOG.md)
![PHP 8.4 · Laravel 13](https://img.shields.io/badge/PHP%208.4-Laravel%2013-52525b)
![MySQL · Blade](https://img.shields.io/badge/MySQL-Blade-52525b)
[![Software proprietário](https://img.shields.io/badge/software-propriet%C3%A1rio-303036)](LICENSE)

A A. Pratas 925 reúne catálogo, sacola e gestão de pedidos em uma plataforma feita para vender joias em Prata 925 por unidade, com preço fixo. A cliente escolhe a peça e a variação na loja. A equipe acompanha estoque, pedidos e entregas em um painel administrativo.

## O que a loja oferece

- Vitrine responsiva, coleções, busca, filtros e galerias de fotografias.
- Variações por tamanho ou modelo, preço por unidade e estoque controlado no servidor.
- Sacola, criação do pedido, reserva temporária de estoque e acompanhamento por link.
- Administração de categorias, fotos, variações, estoque, pagamentos confirmados pela equipe e expedição.
- Seleção do catálogo antigo WooCommerce, revisão de inconsistências e publicação em lote.
- Atualizações por tags estáveis, com simulação, confirmação e cópia de segurança.

## Como funciona a compra

A cliente coloca as joias na sacola e envia o pedido pela loja. O sistema valida os itens, registra o pedido e reserva o estoque. A cliente segue para o WhatsApp para combinar o pagamento e concluir o atendimento. A equipe confirma o pagamento e registra o envio pelo painel. O checkout funciona exclusivamente pelo WhatsApp. A integração com Mercado Pago segue prevista para depois da homologação com o proprietário.

## Capturas da aplicação

Capturas da v0.4.0 em um ambiente demonstrativo isolado, sem dados pessoais, pedidos ou catálogo de produção.

| Vitrine da loja | Central de Ajuda administrativa |
| --- | --- |
| ![Vitrine da A. Pratas 925 na tela inicial](docs/screenshots/vitrine.webp) | ![Central de Ajuda da A. Pratas 925 em uma sessão demonstrativa](docs/screenshots/ajuda-administrativa.webp) |

## Arquitetura

Laravel 13 e PHP 8.4 renderizam a interface no servidor com Blade. O MySQL armazena os dados da operação. Os serviços de domínio concentram as regras de venda, estoque e pedidos. Requisições validadas e políticas de autorização protegem as ações administrativas. Tailwind CSS v4 mantém o sistema visual, Alpine.js cuida do estado das interações, GSAP anima a vitrine e Vite gera os arquivos do frontend.

| Caminho | Responsabilidade |
| --- | --- |
| `app/` | Domínio, serviços, modelos, políticas e controladores |
| `database/` | Esquema versionado e dados de desenvolvimento |
| `resources/` | Telas Blade, estilos, interações e novidades administrativas |
| `routes/` | Rotas da loja e do painel |
| `tests/` | Testes automatizados da aplicação e do deploy |
| `docs/` | Arquitetura, operação e evolução do projeto |

## Documentação

- [Implantação e atualizações](DEPLOY.md)
- [Importação e revisão do catálogo WooCommerce](docs/WOOCOMMERCE-IMPORT.md)
- [Decisões de arquitetura](docs/ARCHITECTURE-DECISIONS.md)
- [Esquema do banco](docs/DATABASE-SCHEMA.md)
- [Sistema de design](docs/DESIGN-SYSTEM.md)
- [Privacidade, documentos e SEO](docs/PRIVACIDADE-SEO.md)
- [Identidade visual](docs/IDENTIDADE-VISUAL.md)
- [Roadmap completo](docs/TASKS.md) e [histórico técnico](CHANGELOG.md)
- [Regras de colaboração e validação](AGENTS.md)

### Desenvolvimento local

Use PHP 8.4, MySQL 8, Composer e Node.js compatível com o Vite. Instale as dependências com `composer install` e `npm ci`. Configure os ambientes local e de testes a partir de [.env.example](.env.example) e [.env.testing.example](.env.testing.example), com bancos e usuários dedicados distintos. Em uma instalação local nova, gere a chave com `php artisan key:generate`, aplique `php artisan migrate` e execute `npm run build`. Inicie a aplicação com `php artisan serve`.

Prepare o esquema de testes com `php artisan migrate --env=testing` e rode `php artisan test`. No painel autenticado ficam o Manual do Sistema, a Central de Ajuda e o Histórico de Versões.

## Roadmap

| Etapa | Status |
| --- | --- |
| Loja, pedidos, catálogo WooCommerce e publicação em lote | Entregues |
| v0.4.0 · Identidade institucional e operação por releases | Entregue |
| v0.5.0 · Nova identidade visual e gerenciamento de fotografias | Entregue |
| v0.5.1 · Refinamento visual da faixa de benefícios | Entregue |
| v0.6.0 · Privacidade, transparência e experiência de compra | Publicada no GitHub. Homologação jurídica e CNPJ pendentes |
| v0.7.0 · Estatísticas de audiência e refinamento de privacidade | Publicada no GitHub. Medição desativada até homologação |
| Mercado Pago | Previsto após homologação com o proprietário |
| v1.0.0 · Homologação final e lançamento comercial | Em planejamento |

## Créditos e propriedade intelectual

[Desenvolvido por KL Tecnologia](https://kltecnologia.com)

O código próprio da aplicação é software proprietário. Valem os direitos do cliente previstos em contrato, os direitos assegurados pela legislação e os termos aplicáveis do GitHub. Componentes de terceiros mantêm seus próprios avisos e licenças. Consulte a [licença do projeto](LICENSE) e as [atribuições de terceiros](docs/THIRD-PARTY.md).
