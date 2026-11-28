<?php

namespace App\Logging;

use Illuminate\Log\Logger;
use Monolog\Formatter\FormatterInterface;
use Monolog\Handler\FormattableHandlerInterface;
use Monolog\Level;
use Monolog\LogRecord;

class CustomizeSanitizedLogger
{
    public function __invoke(Logger $logger): void
    {
        $processor = new SanitizeSensitiveLogProcessor;
        $logger->pushProcessor($processor);

        foreach ($logger->getHandlers() as $handler) {
            if ($handler instanceof FormattableHandlerInterface) {
                $innerFormatter = $handler->getFormatter();
                $handler->setFormatter(new class($innerFormatter, $processor) implements FormatterInterface
                {
                    public function __construct(
                        private readonly FormatterInterface $inner,
                        private readonly SanitizeSensitiveLogProcessor $processor,
                    ) {}

                    public function format(LogRecord $record): mixed
                    {
                        $formatted = $this->inner->format($record);

                        if (! is_string($formatted)) {
                            return $formatted;
                        }

                        $redactReset = $record->level->value >= Level::Warning->value
                            || ! app()->environment('local');

                        return $this->processor->sanitizeText($formatted, $redactReset);
                    }

                    public function formatBatch(array $records): mixed
                    {
                        $formatted = $this->inner->formatBatch($records);

                        if (is_string($formatted)) {
                            return $this->processor->sanitizeText($formatted, ! app()->environment('local'));
                        }

                        return $formatted;
                    }
                });
            }
        }
    }
}
