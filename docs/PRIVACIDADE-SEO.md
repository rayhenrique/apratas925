# Privacidade, documentos e indexação

Os sete documentos institucionais têm versão própria e data de atualização. Antes da aprovação, aparecem como minutas com `noindex` e ficam fora do sitemap. Preencha os dados autorizados em **Administração → Configurações da Loja → Dados empresariais**. Os campos preenchidos alimentam o rodapé, o contato, as minutas e os dados estruturados da Home conforme aplicável. O CNPJ em branco gera uma pendência apenas no painel.

## Homologação jurídica e comercial

- Manter o CNPJ em branco até obter o número oficial. Depois, preencher o campo em **Dados empresariais** e conferir a identificação publicada. O campo aceita os formatos numérico e alfanumérico. O contato usa o WhatsApp existente. O e-mail da loja recebe solicitações de privacidade. [Receita Federal](https://www.gov.br/receitafederal/pt-br/acesso-a-informacao/acoes-e-programas/programas-e-atividades/cnpj-alfanumerico)
- Confirmar escopo de atendimento, entrega, devoluções, reembolsos, obrigações fiscais, prazos de guarda, prestadores e eventual transferência internacional. Formalizar os critérios de retenção e como responder às solicitações dos titulares.
- Conferir a redação com o [CDC](https://www.planalto.gov.br/ccivil_03/leis/l8078compilado.htm), o [Decreto do Comércio Eletrônico](https://www.planalto.gov.br/ccivil_03/_ato2011-2014/2013/decreto/d7962.htm), a [LGPD](https://www2.camara.leg.br/legin/fed/lei/2018/lei-13709-14-agosto-2018-787077-normaatualizada-pl.html), a [Lei de Direitos Autorais](https://www.planalto.gov.br/ccivil_03/leis/l9610.htm) e o [guia de cookies da ANPD](https://www.gov.br/anpd/pt-br/centrais-de-conteudo/materiais-educativos-e-publicacoes/guia_orientativo_cookies_e_protecao_de_dados_pessoais).
- Manter `STORE_LEGAL_APPROVED=false` até concluir a homologação jurídica e comercial. Ao aprovar as minutas, habilitar a configuração e recarregar o cache. O cadastro e o checkout passam a registrar separadamente a versão e a data de aceite dos termos e de ciência da política. Contas e pedidos existentes conservam campos nulos. Uma alteração material exige revisar a versão e a data em `LegalDocuments`.
- A coleta de CPF segue adiada, com finalidade ainda indefinida. Avaliar futuramente se houver necessidade fiscal, logística ou de integração com Mercado Pago. A compra como visitante continua pelo WhatsApp.
- Confirmar por escrito as autorizações comerciais para as fotografias do fornecedor, incluindo canais, período e permissão de edição. Manter a referência comercial e as autorizações em arquivo privado. A loja preserva o acervo existente e não atribui fabricação própria sem comprovação.

## Inventário técnico

- **Dispensa do aviso:** clicar em **Entendi** grava somente `apratas925.cookie-notice.v1` no armazenamento local do navegador, até que os dados do site sejam limpos. Nenhum dado é enviado ao servidor para dispensar o aviso.
- **Scripts:** Alpine.js e GSAP para interface, fontes empacotadas pelo Vite no build de produção. A navegação para o WhatsApp acontece sob ação do usuário. Conferir no ambiente publicado se a hospedagem e os serviços externos introduzem scripts ou cookies adicionais. Qualquer futura finalidade opcional exige controle granular e bloqueio antes da autorização.
- **SEO:** títulos, descrições, canonical, Open Graph, sitemap e dados estruturados usam rotas e dados existentes. Páginas sensíveis e combinações de busca e ordenação continuam fora do índice. Para propriedade de prefixo de URL, informe somente o código da meta tag em `GOOGLE_SITE_VERIFICATION`. Consulte a [documentação do Google Search Console](https://support.google.com/webmasters/answer/9008080).
- **Nomes comerciais:** manter registros, SKUs e slugs atuais. Em revisão manual de catálogo, use o nome visível para identificar a joia e a variação; prefira SKU ou campo interno para lotes e referências. Se a loja precisar de um nome público independente, homologue o novo campo e preserve slugs, URLs e históricos de pedido.

### Cookies e produção

Em 30/11/2026, a auditoria local em Chrome com os arquivos compilados registrou 188 requisições, todas para a própria aplicação. Foram exercitados vitrine, sacola, checkout como visitante, páginas legais, login com e sem a opção de lembrar e painel administrativo. O único item observado no armazenamento local foi o registro de dispensa do aviso. Os cabeçalhos confirmaram `Secure`, `SameSite=Lax`, caminho `/` e ausência de atributo `Domain` para os três cookies abaixo.

| Identificador | Finalidade | Validade configurada | HttpOnly |
| --- | --- | --- | --- |
| Cookie de sessão Laravel | Navegação, autenticação e sacola | 120 minutos, renováveis enquanto a sessão estiver ativa | Sim |
| `XSRF-TOKEN` | Proteção de formulários contra falsificação de requisições | 120 minutos | Não, o mecanismo admite leitura pelo cliente |
| `remember_web_*` | Login persistente quando solicitado | Até 400 dias pelo Laravel, sujeito às regras do navegador | Sim |

Em produção, usar HTTPS com `SESSION_SECURE_COOKIE=true`, `SESSION_HTTP_ONLY=true`, `SESSION_SAME_SITE=lax`, `SESSION_LIFETIME=120`, `SESSION_PATH=/` e `SESSION_DOMAIN=null` para limitar os cookies ao host da loja. Após ajustar a configuração, recarregar o cache e conferir os cabeçalhos `Set-Cookie` com navegador limpo, também após marcar **Lembrar de mim**. Inspecionar rede e armazenamento novamente antes de homologar a política no ambiente publicado.
