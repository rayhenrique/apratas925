# Seleção e publicação do catálogo WooCommerce

A loja vende exclusivamente joias em Prata 925 com preço fixo por unidade. Use o CSV de produtos simples WooCommerce em UTF-8 e o XML do WordPress da mesma loja. Se houver cópia de `wp-content/uploads`, mantenha a estrutura de pastas.

## Implantação direta da v0.2.0 para a v0.3.1

A v0.2.0 foi implantada pelo proprietário. Siga as verificações e o backup com restauração testada do [guia de deploy](../DEPLOY.md). Entre como o usuário exclusivo do site, preserve o `.env` e a `APP_KEY` e confira `CHECKOUT_MERCADO_PAGO_ENABLED=false`. Na raiz da aplicação, execute os comandos em ordem. Interrompa a atualização em caso de erro.

```bash
git status --short
git fetch --tags origin
git cat-file -t v0.3.1
/usr/bin/php8.4 artisan down
git switch --detach v0.3.1
/usr/bin/php8.4 "$(command -v composer)" install --no-dev --optimize-autoloader --no-interaction
npm ci
npm run build
/usr/bin/php8.4 artisan migrate --force
/usr/bin/php8.4 artisan config:cache
/usr/bin/php8.4 artisan route:cache
/usr/bin/php8.4 artisan view:cache
/usr/bin/php8.4 artisan up
```

A saída de `git status --short` deve estar vazia e o tipo da tag deve ser `tag`. As duas migrations de importação são aplicadas diretamente nesse processo.

## Transferência privada

Mantenha os arquivos fora de `public` e do Git. Substitua os nomes de exemplo antes de executar a partir da máquina que tem os backups.

```bash
ssh USUARIO_DO_SITE@VPS 'umask 077 && mkdir -p ~/woocommerce-private && chmod 700 ~/woocommerce-private'
scp produtos.csv wordpress.xml USUARIO_DO_SITE@VPS:woocommerce-private/
# Somente quando houver uma cópia local das fotos:
scp -r uploads USUARIO_DO_SITE@VPS:woocommerce-private/
```

## Simulação e piloto no Windows

Use o banco `apratas925_testing` e o armazenamento de fotos de uma cópia descartável da aplicação.

```powershell
$env:Path = "C:\wamp64\bin\php\php8.4.15;$env:Path"
$fontes = @('--env=testing', '--csv=C:/Backups/privado/produtos.csv', '--xml=C:/Backups/privado/wordpress.xml', '--curated')
php artisan migrate --env=testing
php artisan catalog:import-woocommerce @fontes --dry-run
php artisan catalog:import-woocommerce @fontes --apply --limit=20
php artisan catalog:import-woocommerce @fontes --apply --limit=20 --resume
```

Quando disponível, acrescente `--uploads=C:/Backups/privado/uploads` em todas as execuções. Em `--curated`, `--limit` conta itens selecionados, incluindo os já importados nessa modalidade. A simulação confere fontes de fotos pelos arquivos locais e pelos anexos do XML, sem consultar servidores remotos. O piloto confere o conteúdo real.

## Seleção completa em produção

Faça a simulação, leia o relatório e mantenha os backups estáveis durante a importação. Os comandos usam Bash na raiz da aplicação. Se houver cópia privada dos uploads, acrescente `--uploads="$HOME/woocommerce-private/uploads"` ao array `wc_fontes` antes das três execuções.

```bash
wc_fontes=(
  --curated
  --csv="$HOME/woocommerce-private/produtos.csv"
  --xml="$HOME/woocommerce-private/wordpress.xml"
)
/usr/bin/php8.4 artisan catalog:import-woocommerce "${wc_fontes[@]}" --dry-run
/usr/bin/php8.4 artisan catalog:import-woocommerce "${wc_fontes[@]}" --apply --batch-size=50
/usr/bin/php8.4 artisan catalog:import-woocommerce "${wc_fontes[@]}" --apply --resume
```

A gravação em produção exige confirmação interativa. Ao retomar, mantenha `--curated` e as mesmas fontes. O comando tenta fotos pendentes de produtos compatíveis ainda inativos. Cadastros preexistentes, inclusive os criados no modo anterior, são preservados. Conclua a retomada antes de editar as galerias. `--skip-images` prepara apenas os cadastros, mantendo a necessidade de foto principal antes de publicar.

O catálogo selecionado conserva o preço regular, o saldo informado, o SKU, a identificação legada, as medidas descritas e a classificação original no registro privado. A consolidação usa Anéis, Brincos, Correntes, Pulseiras, Pingentes, Conjuntos, Berloques, Tornozeleiras, Colares e Gargantilhas. Coletâneas mistas exigem evidência do tipo no nome. A seleção exclui comercialização por peso, preço por grama ou tabela vigente, material incompatível ou sem evidência de Prata 925, dados inválidos, preço ou saldo zero, duplicidades e conflitos. Peso descritivo permanece na descrição.

O relatório em `storage/app/private/woocommerce-import` conta cada registro como selecionado, excluído ou separado para revisão. Mostra o motivo principal, distribuição, faixa de preços e fontes de fotos. Revise estoque a partir de 1.000 unidades, preço abaixo de R$ 10 ou a partir de R$ 1.000, promoção legada, categoria ambígua e falta de fonte de foto. A estimativa usa 280 kB por referência com fonte, arredondados a partir do piloto anterior. Tipo, conteúdo, dimensões e tamanho reais são validados no processamento. Um original acima de 5 MB pode ser substituído por uma cópia adequada em uploads. As fotos aprovadas ficam em WebP no armazenamento persistente.

## Publicação administrativa

1. Em **Categorias**, ative as coleções revisadas.
2. Em **Produtos**, abra **Publicação em lote**. Revise preço fixo por unidade, material, variação, saldo e fotos.
3. Marque as joias da página, assinale **Revisei as joias marcadas e confirmo a publicação** e clique em **Publicar joias selecionadas**.
4. Confira o resultado e corrija as pendências. O painel ativa o produto e sua variação original se a categoria estiver ativa, o material for Prata 925, o preço e o saldo forem positivos, a única variação corresponder ao SKU original e a imagem principal estiver disponível. Peças com alterações na composição das variações exigem revisão individual.
5. Confira as joias publicadas na vitrine. Mantenha relatórios, backups e fotos originais na área privada.

Use `--curated` no fluxo comercial. A sondagem legada `--probe-images` roda separadamente.

## Recuperação seletiva de fotos

Use o relatório privado da última retomada que ainda liste as fotos pendentes, junto com o CSV e o XML originais. O comando inspeciona somente os itens identificados por linha, ID legado, SKU e posição. A inspeção baixa e valida os originais em sequência e grava um relatório privado. Para armazenar as imagens aprovadas, acrescente `--apply` após o backup do banco e do armazenamento.

```bash
/usr/bin/php8.4 artisan catalog:recover-woocommerce-images \
  --csv="$HOME/woocommerce-private/produtos.csv" \
  --xml="$HOME/woocommerce-private/wordpress.xml" \
  --report="$HOME/woocommerce-private/pendencias.jsonl" --limit=20

/usr/bin/php8.4 artisan catalog:recover-woocommerce-images \
  --csv="$HOME/woocommerce-private/produtos.csv" \
  --xml="$HOME/woocommerce-private/wordpress.xml" \
  --report="$HOME/woocommerce-private/pendencias.jsonl" --apply
```

No WampServer, substitua `/usr/bin/php8.4` por `C:/wamp64/bin/php/php8.4.15/php.exe`. Para um piloto isolado, use `--env=testing` com `apratas925_testing`, cópia dos cadastros vinculados e um disco de fotos separado. Acrescente `--uploads` para preferir a cópia local dos anexos. Em produção, a gravação exige confirmação interativa.

A recuperação exclusiva aceita até 16 MiB no original, 8.192 px por lado e 12,5 megapixels, respeitando também o limite configurado de pixels quando for menor. O download HTTPS tem até 18 s e a imagem só é gravada se a preparação couber em 25 s. A decodificação continua sujeita ao orçamento estimado de memória (teto de 112 MiB e memória disponível no PHP). O redimensionamento mantém a proporção e reduz a maior dimensão para até 1.600 px antes de gerar o WebP. O limite da importação comum e dos uploads administrativos continua em 5 MiB. Os originais remotos continuam restritos ao servidor HTTPS permitido, com DNS validado e endereço fixado para a transferência.

O relatório de recuperação fica em `storage/app/private/woocommerce-import`. Ele registra cada foto recuperada, preservada ou ainda indisponível e os bloqueios reproduzidos. Quando a rejeição anterior era genérica e não se repete, a causa histórica permanece indeterminada. Uma galeria com caminho ou posição alterados fica para revisão. A recuperação não substitui fotos, não muda a principal existente e não altera preço, estoque ou status. Uma foto recuperada para um produto inativo pode passar a ser sua primeira imagem principal. A publicação continua sendo uma decisão no painel.

Um produto ativo com variação inativa pode aparecer na vitrine e permanece indisponível para compra. O lote de publicação reporta esse caso para revisão manual.
