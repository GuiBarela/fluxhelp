<?php

namespace App\Models\Concerns;

use App\Models\AuditLog;
use BackedEnum;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Model;

/**
 * Grava no registro de auditoria quem criou, alterou ou excluiu o modelo, com o "antes → depois"
 * de cada campo. Senhas, chaves e códigos nunca são gravados: aparecem só como "(alterada)".
 *
 * O modelo pode definir:
 *  - auditName(): nome do tipo (ex.: "Usuário");
 *  - auditLabel(): como identificar o registro (ex.: nome e e-mail);
 *  - $auditSecret: campos sensíveis (só registra que mudaram).
 */
trait Auditable
{
    /** Campos que nunca entram no registro (mudam sozinhos ou não interessam). */
    private static array $auditIgnore = ['updated_at', 'created_at', 'remember_token', 'email_verified_at'];

    /** Sempre tratados como segredo. */
    private static array $auditAlwaysSecret = ['password', 'license_key'];

    public static function bootAuditable(): void
    {
        static::created(fn (Model $m) => $m->writeAudit('criado', $m->auditValues($m->getAttributes(), null)));
        static::updated(function (Model $m) {
            $changes = $m->auditValues($m->getChanges(), $m->getOriginal());
            if ($changes) {
                $m->writeAudit('alterado', $changes);
            }
        });
        static::deleted(fn (Model $m) => $m->writeAudit('excluido', null));
    }

    public function auditName(): string
    {
        return class_basename($this);
    }

    public function auditLabel(): string
    {
        return (string) ($this->name ?? $this->title ?? $this->getKey());
    }

    private function writeAudit(string $event, ?array $changes): void
    {
        AuditLog::record($event, $this->auditName(), is_numeric($this->getKey()) ? (int) $this->getKey() : null, $this->auditLabel(), $changes);
    }

    /**
     * @param  array<string, mixed>  $new
     * @param  array<string, mixed>|null  $old  null = criação
     * @return array<string, array{0: mixed, 1: mixed}>
     */
    private function auditValues(array $new, ?array $old): array
    {
        $secret = array_merge(self::$auditAlwaysSecret, $this->auditSecret ?? []);
        $ignore = array_merge(self::$auditIgnore, $this->auditIgnoreFields ?? []);
        $out = [];

        foreach ($new as $field => $value) {
            if (in_array($field, $ignore, true) || $field === $this->getKeyName()) {
                continue;
            }

            if (in_array($field, $secret, true)) {
                $out[$field] = [$old === null ? null : '(oculta)', $value === null ? null : '(alterada)'];

                continue;
            }

            $before = $old === null ? null : $this->auditScalar($old[$field] ?? null);
            $after = $this->auditScalar($this->getAttribute($field));
            if ($old === null && $after === null) {
                continue;
            }
            $out[$field] = [$before, $after];
        }

        return $out;
    }

    private function auditScalar(mixed $value): mixed
    {
        return match (true) {
            $value instanceof BackedEnum => $value->value,
            $value instanceof DateTimeInterface => $value->format('Y-m-d H:i'),
            is_bool($value) => $value ? 'sim' : 'não',
            is_array($value) => json_encode($value, JSON_UNESCAPED_UNICODE),
            is_string($value) => mb_substr($value, 0, 500),
            default => $value,
        };
    }
}
