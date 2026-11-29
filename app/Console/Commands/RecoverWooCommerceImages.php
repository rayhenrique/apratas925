<?php

namespace App\Console\Commands;

use App\Services\WooCommerceImageRecovery;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use RuntimeException;
use Throwable;

class RecoverWooCommerceImages extends Command
{
    protected $signature = 'catalog:recover-woocommerce-images
        {--csv= : CSV original da importação}
        {--xml= : XML original do WordPress}
        {--report= : Relatório privado da última retomada ou recuperação}
        {--uploads= : Raiz privada da cópia opcional de wp-content/uploads}
        {--limit= : Limita a quantidade de pendências processadas}
        {--apply : Grava apenas as fotos recuperadas}';

    protected $description = 'Inspeciona ou recupera somente fotos pendentes de produtos WooCommerce já importados';

    public function handle(WooCommerceImageRecovery $recovery): int
    {
        try {
            $limit = $this->option('limit');
            if ($limit !== null) {
                $limit = filter_var($limit, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
                if ($limit === false) {
                    throw new InvalidArgumentException('--limit deve ser um inteiro positivo.');
                }
            }
            $apply = (bool) $this->option('apply');
            if ($apply && (app()->isProduction() || config('app.env') === 'production')
                && (! $this->input->isInteractive() || ! $this->confirm('Recuperar fotos neste banco de produção ('.DB::connection()->getDatabaseName().')?'))) {
                $this->warn('A recuperação em produção exige confirmação interativa.');

                return self::FAILURE;
            }

            $result = $recovery->run(
                (string) $this->option('csv'), (string) $this->option('xml'), (string) $this->option('report'),
                $this->option('uploads'), $limit, $apply,
            );
            $this->line(json_encode($result, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));

            return $result['unrecoverable'] > 0 ? self::FAILURE : self::SUCCESS;
        } catch (InvalidArgumentException|RuntimeException $exception) {
            $this->error(in_array($exception::class, [InvalidArgumentException::class, RuntimeException::class], true)
                ? $exception->getMessage()
                : 'Falha na recuperação. Confira o relatório privado.');
        } catch (Throwable) {
            $this->error('Falha na recuperação. Confira o relatório privado.');
        }

        return self::FAILURE;
    }
}
