<?php

namespace App\Console\Commands;

use App\Services\WooCommerceImportService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use RuntimeException;
use Throwable;

class ImportWooCommerceCatalog extends Command
{
    protected $signature = 'catalog:import-woocommerce
        {--csv= : Caminho local da exportação CSV}
        {--xml= : Caminho local da exportação WordPress}
        {--uploads= : Raiz privada com o conteúdo de wp-content/uploads}
        {--dry-run : Simula a importação, modo padrão}
        {--apply : Grava produtos e imagens}
        {--curated : Seleciona joias em Prata 925 com preço fixo por unidade}
        {--limit= : Limita os registros da origem ou, com --curated, os itens selecionados}
        {--batch-size=50 : Registros consultados por lote (1 a 500)}
        {--skip-images : Não processa arquivos de imagem}
        {--resume : Retoma imagens pendentes dos produtos já importados}
        {--probe-images= : Verifica até N originais por HTTPS, sem baixar o corpo}';

    protected $description = 'Simula ou importa o catálogo WooCommerce com revisão antes da publicação';

    public function handle(WooCommerceImportService $importer): int
    {
        try {
            $apply = (bool) $this->option('apply');
            $curated = (bool) $this->option('curated');
            $resume = (bool) $this->option('resume');
            $probe = $this->optionInteger('probe-images', 20);
            if (($apply && ($this->option('dry-run') || $probe !== null)) || ($resume && ! $apply)
                || ($probe !== null && ($curated || $this->option('dry-run') || $this->option('skip-images')))) {
                throw new InvalidArgumentException('Opções incompatíveis. A sondagem de fotos é um modo separado e --resume exige --apply.');
            }

            $limit = $this->optionInteger('limit', PHP_INT_MAX);
            $batch = $this->optionInteger('batch-size', 500);
            if ($batch === null) {
                throw new InvalidArgumentException('--batch-size exige um valor.');
            }

            if ($apply && (app()->isProduction() || config('app.env') === 'production')) {
                $database = DB::connection()->getDatabaseName();
                if (! $this->input->isInteractive() || ! $this->confirm("Importar neste banco de produção ({$database})?")) {
                    $this->warn('Importação cancelada. A produção exige confirmação interativa.');

                    return self::FAILURE;
                }
            }

            $result = $importer->run(
                (string) $this->option('csv'),
                (string) $this->option('xml'),
                $this->option('uploads'),
                $apply,
                $limit,
                $batch,
                (bool) $this->option('skip-images'),
                $resume,
                $probe,
                $curated,
            );

            $this->line(json_encode($result, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));

            return $result['image_failures'] > 0 || $result['probes_failed'] > 0 ? self::FAILURE : self::SUCCESS;
        } catch (InvalidArgumentException|RuntimeException $exception) {
            // Database and filesystem exceptions can contain SQL bindings or private paths.
            if ($exception::class === InvalidArgumentException::class || $exception::class === RuntimeException::class) {
                $this->error($exception->getMessage());
            } else {
                $this->error('Falha durante a importação. Consulte o relatório privado antes de retomar.');
            }
        } catch (Throwable) {
            $this->error('Falha durante a importação. Consulte o relatório privado antes de retomar.');
        }

        return self::FAILURE;
    }

    private function optionInteger(string $option, int $max): ?int
    {
        $value = $this->option($option);
        if ($value === null && ! $this->input->hasParameterOption("--{$option}")) {
            return null;
        }

        $integer = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => $max]]);
        if ($integer === false) {
            throw new InvalidArgumentException("--{$option} fora do intervalo válido.");
        }

        return $integer;
    }
}
