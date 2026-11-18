<?php

namespace App\Services\Import;

/**
 * Resultado de uma importação. Se houver qualquer erro, nada é gravado
 * (o arquivo é corrigido e enviado de novo) — a planilha nunca fica "meio importada".
 */
class ImportResult
{
    /** @var array<int, list<string>> linha => mensagens */
    public array $errors = [];

    /** @var array<int, list<string>> linha => avisos (não impedem a importação) */
    public array $warnings = [];

    public int $created = 0;

    public int $updated = 0;

    public int $skipped = 0;

    public function error(int $line, string $message): void
    {
        $this->errors[$line][] = $message;
    }

    public function warn(int $line, string $message): void
    {
        $this->warnings[$line][] = $message;
    }

    public function failed(): bool
    {
        return $this->errors !== [];
    }

    public function toArray(): array
    {
        ksort($this->errors);
        ksort($this->warnings);

        return [
            'errors' => $this->errors,
            'warnings' => $this->warnings,
            'created' => $this->created,
            'updated' => $this->updated,
            'skipped' => $this->skipped,
        ];
    }
}
