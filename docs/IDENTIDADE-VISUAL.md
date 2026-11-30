# Identidade visual da A. Pratas 925

A identidade combina tipografia editorial, superfícies claras e fotografias das joias. A loja dá destaque a material, preço, medidas e disponibilidade. O painel mantém a hierarquia de navegação, formulários e ações da equipe.

## Paleta e tipografia

| Cor | Hex | Uso |
| --- | --- | --- |
| Preto ônix | `#171717` | Texto principal, ações e navegação escura |
| Marfim | `#F4F2EE` | Hero, superfícies editoriais e marca clara |
| Branco | `#FFFFFF` | Superfícies de formulários, navegação e objetos |
| Prata mineral | `#BFC3C7` | Acentos e sublinhados |
| Azul petróleo | `#263840` | Área de atendimento na Home |
| Cinza grafite | `#626262` | Textos auxiliares em superfícies claras |
| Bordas | `#E4E1DC` | Separadores e contornos ornamentais |
| Fundo secundário | `#F8F7F5` | Vitrine e fundos de mídia |

Os valores vivem em `resources/css/app.css` e são reutilizados pela loja, conta, checkout e painel. Playfair Display permanece nos títulos por combinar com o contraste do logotipo. Inter permanece em preços, rótulos, botões e textos longos. Preços usam algarismos tabulares.

## Recursos oficiais

| Recurso | Origem e aplicação |
| --- | --- |
| `logo-escuro.webp` e `logo-claro.webp` | **Logotipo Elegante A. PRATAS 925.png**. Logotipo completo em ônix ou marfim para fundos contrastantes. |
| `logo-compacto.webp` | A mesma assinatura em 320 px, usada na navegação, autenticação e checkout. |
| `monograma-escuro.webp` e `monograma-claro.webp` | **Monograma A. 925 em Preto.png**. Marca reduzida para composição tipográfica e ausência de foto. |
| `simbolo-a.webp` | **Monograma A. Minimalista em Alto Contraste.png**. Símbolo isolado, também usado para construir os ícones. |
| `favicon.ico`, `favicon-16.png`, `favicon-32.png` e `favicon-48.png` | Símbolo em marfim sobre ônix. O ICO reúne as três resoluções. |
| `apple-touch-icon.png` e `icon-{192,512,1024}.png` | Ícones em 180, 192, 512 e 1024 px. |
| `compartilhamento.jpg` | Cartão de marca de 1200 × 630 para compartilhamento quando a página não tem imagem própria. |

Os derivados estão em [`public/images/brand/`](../public/images/brand/). Os originais em `img/` foram preservados. O tratamento removeu os fundos, recortou o espaço excedente e recoloriu as máscaras mantendo o desenho. O símbolo foi extraído da versão de alto contraste porque a composição transparente serifada apresentava resíduos. A família mantém os arquivos raster em seus formatos nativos.

Use o componente `x-ui.brand-mark` e preserve a proporção. Um logotipo que identifica uma navegação leva o texto alternativo “A. Pratas 925”. Elementos decorativos têm alternativa vazia. Os ícones funcionais seguem a linguagem linear existente. Controles por ícone precisam de nome acessível e área de toque de 44 px.

## Fotografia e vitrine

A Home procura primeiro uma joia destacada, disponível e com foto principal. Pode recorrer à foto de uma joia disponível em uma coleção ativa. Quando nenhuma atende aos critérios, mantém uma composição de marca. O destaque principal tem prioridade de carregamento. As fotos das coleções e dos cartões usam carregamento tardio.

No painel, a capa da coleção é opcional. Envie uma foto real em JPEG, PNG ou WebP de até 5 MB e use 5:4 como referência de enquadramento. O arquivo é validado e convertido para WebP no armazenamento público da loja. Ao remover uma capa, a página usa a foto de uma joia disponível da coleção ou uma composição com a marca.

## Tom de voz

Use português brasileiro direto e acolhedor. Prefira “Todas as joias”, “Ver detalhes” e “Falar pelo WhatsApp”. Apoie cada chamada em uma regra comercial ou em informação cadastrada. Mantenha preços, condições de envio e disponibilidade nas superfícies relevantes e preserve os textos legais e o crédito institucional.
