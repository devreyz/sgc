<?php

namespace App\Console\Commands;

use App\Services\Accounting\ConabPrecisionSimulation;
use Illuminate\Console\Command;

final class SimulateConabPrecision extends Command
{
    protected $signature = 'precision:simulate {reference : Caminho do arquivo JSON local com a referência pseudonimizada}';

    protected $description = 'Compara estratégias decimais e externas sem consultar ou gravar dados financeiros';

    public function handle(ConabPrecisionSimulation $simulation): int
    {
        $path = $this->argument('reference');
        if (! is_file($path) || ($content = file_get_contents($path)) === false) {
            $this->error('O arquivo de referência local está indisponível.');

            return self::FAILURE;
        }

        try {
            $reference = json_decode($content, true, flags: JSON_THROW_ON_ERROR);
            $result = $simulation->run($reference);
            $this->output->writeln(json_encode($result, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE), \Symfony\Component\Console\Output\OutputInterface::OUTPUT_RAW);
        } catch (\JsonException|\InvalidArgumentException|\ErrorException|\TypeError) {
            $this->error('A referência está incompleta ou contém valores inválidos.');

            return self::FAILURE;
        }

        return self::SUCCESS;
    }
}
