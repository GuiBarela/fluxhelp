<?php

namespace App\Services;

use App\Models\Monitor;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Throwable;

/** O teste de rede em si (ping, porta ou site). Separado para os testes automáticos poderem simular. */
class MonitorProbe
{
    /** @return array{ok: bool, latency: ?int, error: ?string} */
    public function probe(Monitor $monitor): array
    {
        $start = hrtime(true);

        try {
            // O ping devolve o tempo de ida e volta na rede que ele mesmo mediu; os outros, o tempo cronometrado aqui.
            $measured = match ($monitor->type) {
                'ping' => $this->ping($monitor->target),
                'porta' => $this->port($monitor->target, (int) $monitor->port),
                'site' => $this->site($monitor->target),
            };

            return ['ok' => true, 'latency' => $measured ?? (int) round((hrtime(true) - $start) / 1e6), 'error' => null];
        } catch (Throwable $e) {
            return ['ok' => false, 'latency' => null, 'error' => mb_substr($e->getMessage(), 0, 250)];
        }
    }

    /**
     * Devolve o tempo de resposta informado pelo próprio ping (ms), sem contar o tempo de abrir o
     * programa — no Windows isso soma 30 a 50 ms e faria a rede parecer mais lenta do que é.
     */
    private function ping(string $host): ?int
    {
        // Só nomes/IPs válidos chegam aqui (validação do formulário); escapeshellarg por garantia.
        $cmd = PHP_OS_FAMILY === 'Windows'
            ? 'ping -n 1 -w 2000 '.escapeshellarg($host)
            : 'ping -c 1 -W 2 '.escapeshellarg($host);

        exec($cmd, $output, $code);

        // No Windows, "Destination host unreachable" volta código 0: confere o "TTL=" da resposta.
        if ($code !== 0 || (PHP_OS_FAMILY === 'Windows' && ! str_contains(strtoupper(implode("\n", $output)), 'TTL='))) {
            throw new RuntimeException('não respondeu ao ping');
        }

        return self::pingTime($output);
    }

    /**
     * Lê o tempo da resposta: "time=12ms", "tempo=12ms", "time<1ms" (Windows, em inglês ou português)
     * ou "time=0.512 ms" (Linux). "<1 ms" vira 0.
     *
     * @param  list<string>  $output
     */
    public static function pingTime(array $output): ?int
    {
        if (! preg_match('/(?:time|tempo)\s*([=<])\s*([\d.,]+)\s*ms/i', implode("\n", $output), $m)) {
            return null;
        }

        return $m[1] === '<' ? 0 : (int) round((float) str_replace(',', '.', $m[2]));
    }

    private function port(string $host, int $port): ?int
    {
        $socket = @fsockopen($host, $port, $errno, $errstr, 5);
        if (! $socket) {
            throw new RuntimeException(trim($errstr) ?: "porta {$port} fechada");
        }
        fclose($socket);

        return null;
    }

    private function site(string $url): ?int
    {
        // Só disponibilidade: não confere o certificado (sites internos usam a CA da empresa).
        $response = Http::timeout(10)->withOptions(['verify' => false])->get($url);

        if ($response->serverError()) {
            throw new RuntimeException("respondeu com erro {$response->status()}");
        }

        return null;
    }
}
