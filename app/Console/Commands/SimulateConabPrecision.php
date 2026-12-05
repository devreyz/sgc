<?php

namespace App\Console\Commands;

use App\Services\Accounting\ConabPrecisionSimulation;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Symfony\Component\Console\Output\OutputInterface;

final class SimulateConabPrecision extends Command
{
    protected $signature = 'precision:simulate
        {reference? : Arquivo JSON local com a referência pseudonimizada}
        {--tenant= : ID da organização para comparação de projeto}
        {--project= : ID do projeto autorizado para comparação}
        {--from= : Data inicial AAAA-MM-DD}
        {--to= : Data final AAAA-MM-DD}
        {--customer= : ID opcional do cliente}';

    protected $description = 'Compara estratégias decimais e externas em modo somente leitura';

    public function handle(ConabPrecisionSimulation $simulation): int
    {
        $path = $this->argument('reference');
        try {
            if ($path !== null) {
                foreach (['tenant', 'project', 'from', 'to', 'customer'] as $option) {
                    if ($this->option($option) !== null) {
                        throw ValidationException::withMessages(['scope' => 'Use um arquivo de referência ou um escopo de projeto por vez.']);
                    }
                }
                if (! is_file($path) || ($content = file_get_contents($path)) === false) {
                    throw ValidationException::withMessages(['reference' => 'O arquivo de referência local está indisponível.']);
                }
                $result = $simulation->run(json_decode($content, true, flags: JSON_THROW_ON_ERROR));
            } else {
                $scope = Validator::make($this->options(), [
                    'tenant' => 'required|integer|min:1', 'project' => 'required|integer|min:1',
                    'from' => 'required|date_format:Y-m-d', 'to' => 'required|date_format:Y-m-d|after_or_equal:from',
                    'customer' => 'nullable|integer|min:1',
                ])->validate();
                $result = $simulation->compareProject((int) $scope['tenant'], (int) $scope['project'], $scope['from'], $scope['to'],
                    isset($scope['customer']) ? (int) $scope['customer'] : null);
            }
            $this->output->writeln(json_encode($result, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE), OutputInterface::OUTPUT_RAW);
        } catch (ValidationException $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        } catch (\JsonException|\InvalidArgumentException|\ErrorException|\TypeError) {
            $this->error('A referência está incompleta ou contém valores inválidos.');

            return self::FAILURE;
        }

        return self::SUCCESS;
    }
}
