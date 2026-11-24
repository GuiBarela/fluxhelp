<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;

/**
 * Configurações editáveis pelas telas (expediente, automações...), em chave/valor.
 * Use Setting::get('chave', padrão) e Setting::put('chave', valor).
 */
#[Fillable(['key', 'value'])]
class Setting extends Model
{
    use Auditable;

    public function auditName(): string
    {
        return 'Configuração';
    }

    public function auditLabel(): string
    {
        return (string) ($this->key);
    }

    public const CACHE_KEY = 'settings.all';

    protected $primaryKey = 'key';

    public $incrementing = false;

    protected $keyType = 'string';

    protected function casts(): array
    {
        return ['value' => 'json'];
    }

    public static function get(string $key, mixed $default = null): mixed
    {
        $all = Cache::rememberForever(self::CACHE_KEY, fn () => static::query()->pluck('value', 'key')->all());

        return array_key_exists($key, $all) ? $all[$key] : $default;
    }

    /** @param  array<string, mixed>  $values */
    public static function putMany(array $values): void
    {
        foreach ($values as $key => $value) {
            static::query()->updateOrCreate(['key' => $key], ['value' => $value]);
        }

        Cache::forget(self::CACHE_KEY);
    }

    public static function put(string $key, mixed $value): void
    {
        static::putMany([$key => $value]);
    }
}
