# Importação do catálogo WooCommerce

A rotina prepara o catálogo antigo para revisão no painel. Trabalhe com um CSV de produtos WooCommerce em UTF-8 e a exportação XML do WordPress da mesma loja. Se houver uma cópia de `wp-content/uploads`, mantenha sua estrutura de pastas. A importação fica restrita a produtos simples.

## Transferência privada

Na atualização manual, siga o [guia de deploy](../DEPLOY.md). Depois de conferir o acesso do usuário exclusivo do site, crie uma área privada fora de `public`, permita acesso apenas ao proprietário dessa conta e transfira os arquivos por SSH. Os nomes abaixo são exemplos.

```bash
ssh USUARIO_DO_SITE@VPS 'umask 077 && mkdir -p ~/woocommerce-private && chmod 700 ~/woocommerce-private'
scp produtos.csv wordpress.xml USUARIO_DO_SITE@VPS:woocommerce-private/
# Quando houver uma cópia local das fotos:
scp -r uploads USUARIO_DO_SITE@VPS:woocommerce-private/
```

Mantenha os backups estáveis durante a operação. Guarde exportações, relatórios e fotos fora do Git e fora das pastas públicas. Apenas as imagens tratadas ficam no diretório persistente já usado pela loja, `storage/app/public/products`, servido via `public/storage`.

## Simulação e piloto local

No PowerShell, selecione o PHP do WampServer e aponte para a área privada local.

```powershell
$env:Path = "C:\wamp64\bin\php\php8.4.15;$env:Path"
$fontes = @('--env=testing', '--csv=C:/Backups/privado/produtos.csv', '--xml=C:/Backups/privado/wordpress.xml')
php artisan migrate --env=testing
php artisan catalog:import-woocommerce @fontes --dry-run
php artisan catalog:import-woocommerce @fontes --probe-images=10
php artisan catalog:import-woocommerce @fontes --apply --limit=10
php artisan catalog:import-woocommerce @fontes --apply --limit=10 --resume
```

Acrescente `--uploads=C:/Backups/privado/uploads` quando houver cópia local. Confirme que o ambiente usa `apratas925_testing`. Para homologar imagens, use uma cópia local descartável da aplicação com seu próprio `storage/app/public`, link `public/storage` e ambiente de testes. A suíte pode reconstruir o banco de testes, então execute-a antes do piloto se quiser inspecionar os itens pelo navegador.

A simulação é o modo padrão. Ela só consulta o catálogo e grava um relatório privado. A opção separada `--probe-images` faz requisições HEAD a até 20 originais distintos da amostra, sem baixar o corpo. Resultados positivos indicam HTTP 200, tipo declarado conhecido e tamanho aceitável quando informado. O piloto é quem valida o conteúdo real. Em erro de confiança TLS, verifique a instalação de certificados do sistema ou o `curl.cainfo` do PHP.

## Importação completa e retomada

Faça backup do banco e dos arquivos persistentes. Na raiz da aplicação, use o PHP 8.4 e confira o relatório da simulação antes de confirmar a gravação. Estes comandos são para o proprietário executar durante a operação manual.

```bash
/usr/bin/php8.4 artisan catalog:import-woocommerce \
  --csv="$HOME/woocommerce-private/produtos.csv" --xml="$HOME/woocommerce-private/wordpress.xml" --dry-run

/usr/bin/php8.4 artisan catalog:import-woocommerce \
  --csv="$HOME/woocommerce-private/produtos.csv" --xml="$HOME/woocommerce-private/wordpress.xml" \
  --uploads="$HOME/woocommerce-private/uploads" --apply --batch-size=50

/usr/bin/php8.4 artisan catalog:import-woocommerce \
  --csv="$HOME/woocommerce-private/produtos.csv" --xml="$HOME/woocommerce-private/wordpress.xml" \
  --uploads="$HOME/woocommerce-private/uploads" --apply --resume
```

Remova `--uploads` quando não houver uma cópia local. `--apply` em produção exige confirmação interativa. A opção `--skip-images` permite preparar só os cadastros. Quando as fotos estiverem disponíveis, rode `--apply --resume` com as mesmas fontes e sem essa opção. `--limit` limita os primeiros registros lidos, incluindo os ignorados. Remova o limite ao retomar o catálogo inteiro. O tamanho do lote padrão é 50 e pode ir de 1 a 500.

Os checkpoints são gravados por produto na mesma transação do cadastro. O comando verifica o identificador legado, o SKU e o slug, inclusive cadastros na lixeira. A retomada percorre novamente o CSV, mantém cadastros existentes e tenta preencher somente fotos pendentes dos produtos importados que ainda estão inativos. Uma falha de foto aparece no relatório e devolve código de saída diferente de zero. Prefira recuperar as fotos antes de fazer alterações manuais na galeria.

A rotina procura o caminho relativo do anexo na cópia local e, na sua ausência, tenta o original HTTPS de `assets.rediredi.com` registrado no XML. Cada foto é tratada individualmente. O limite de entrada é 5 MB, além dos limites de dimensão e memória do painel. Fotos aceitas viram WebP, com ordem da galeria preservada. Para formatos que exigem conversão ou arquivos que excedem o limite, prepare uma cópia adequada no diretório de uploads e retome.

## Revisão e publicação pelo painel

O relatório JSONL fica em `storage/app/private/woocommerce-import`. Cada ocorrência traz número do registro CSV, identificação legada e SKU quando disponíveis. Uma foto é identificada pela posição na galeria, começando em zero. A linha final registra totais, tempo, pico de memória PHP, consultas e bytes de imagem gravados. Restrinja o acesso a essa pasta e preserve os relatórios da operação em local privado.

- Em **Produtos**, filtre por inativos e revise o cadastro, o destaque e a galeria. A categoria principal é a primeira da origem, com o caminho hierárquico no nome. As demais classificações ficam preservadas no registro privado de importação.
- Confira as ocorrências de preço abaixo de R$ 10 ou a partir de R$ 1.000, estoque a partir de mil unidades, promoções legadas, possíveis vendas por peso e material. Corrija na origem os preços sem precisão válida e os estoques ausentes antes de tentar importar os registros pulados. A rotina usa o preço regular e mantém as promoções para revisão.
- Confirme a Prata 925 e o preço final por unidade antes de ativar. Peças vendidas por peso ou com material incompatível devem permanecer inativas enquanto a revisão estiver pendente. Confira saldo e medida da variação padrão.
- Ative a categoria, a variação e o produto revisado. Abra a vitrine para conferir busca, filtros, galeria e disponibilidade. A publicação é individual no painel.
