<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class Servidor extends Model
{
    use HasFactory;

    protected $table = 'servidores';

    protected $fillable = [
        'empresa_id',
        'nome',
        'status',
        'ip_restriction_enabled',
        'tipo_dns',
        'bloqueio_modo',
        'ip_v4',
        'ip_v6',
    ];

    protected $casts = [
        'last_synced_at' => 'datetime',
        'inatividade_avisada_em' => 'datetime',
        'ip_restriction_enabled' => 'boolean',
    ];

    protected static function booted(): void
    {
        static::creating(function (Servidor $servidor) {
            if (empty($servidor->token)) {
                $servidor->token = Str::random(48);
            }
        });
    }

    public function empresa(): BelongsTo
    {
        return $this->belongsTo(Empresa::class);
    }

    public function listas(): BelongsToMany
    {
        return $this->belongsToMany(Lista::class, 'lista_servidor')->withTimestamps();
    }

    public function allowedIps(): HasMany
    {
        return $this->hasMany(ServerAllowedIp::class);
    }

    public function syncLogs(): HasMany
    {
        return $this->hasMany(ServerSyncLog::class);
    }

    public function scopeComPendenciaOperacional(Builder $query): Builder
    {
        return $query->where('status', 'active')->where(function (Builder $q) {
            $q->whereNull('last_synced_at')
                ->orWhere('last_synced_at', '<=', now()->subDays(2))
                ->orWhereHas('allowedIps', fn ($ips) => $ips->where('status', 'pending'));
        });
    }

    public function diasSemSincronizar(): ?int
    {
        if (! $this->last_synced_at) {
            return null;
        }

        return (int) $this->last_synced_at->diffInDays(now());
    }

    /**
     * Versão do Unbound extraída do User-Agent da última sincronização
     * (ele já se identifica sozinho, ex.: "unbound/1.22.0") — nada
     * precisa ser instalado ou configurado no cliente pra isso funcionar.
     */
    public function unboundVersion(): ?string
    {
        if ($this->last_user_agent === null) {
            return null;
        }

        return preg_match('/unbound\/(\d+\.\d+(?:\.\d+)?)/i', $this->last_user_agent, $m) === 1 ? $m[1] : null;
    }

    /**
     * Sinaliza versões anteriores à referência de segurança upstream revisada.
     * É um aviso de revisão, não diagnóstico de falha de atualização:
     * versões antigas também podem atualizar normalmente (ver RUNBOOK).
     */
    public function unboundVersionAfetada(): bool
    {
        $versao = $this->unboundVersion();

        return $versao !== null && version_compare($versao, '1.26.2', '<');
    }

    public function legacyRpzEndpointUrl(): string
    {
        return \App\Services\RpzFeedUrl::make($this->token);
    }

    public function preferredRpzEndpointUrl(): string
    {
        return $this->empresa->rpzEndpointUrl() ?? $this->legacyRpzEndpointUrl();
    }

    public function legacyMikrotikEndpointUrl(): string
    {
        return url('/mikrotik/'.$this->token.'.hosts');
    }

    public function preferredMikrotikEndpointUrl(): string
    {
        return $this->empresa->mikrotikEndpointUrl() ?? $this->legacyMikrotikEndpointUrl();
    }

    public function ipAllowed(string $ip): bool
    {
        $rules = $this->allowedIps()->where('status', 'active')->pluck('ip_cidr');

        // Sem nenhum IP cadastrado, o servidor não recebe o zonefile de jeito
        // nenhum — o toggle "restrição de IP" só controla se a lista de IPs
        // cadastrados é aplicada ou não, não serve mais de bypass total.
        if ($rules->isEmpty()) {
            return false;
        }

        if (! $this->ip_restriction_enabled) {
            return true;
        }

        foreach ($rules as $cidr) {
            if (self::ipMatchesCidr($ip, $cidr)) {
                return true;
            }
        }

        return false;
    }

    public static function ipMatchesCidr(string $ip, string $cidr): bool
    {
        $cidr = trim($cidr);
        if ($cidr === '') {
            return false;
        }

        if (! str_contains($cidr, '/')) {
            $ipBinary = @inet_pton($ip);
            $ruleBinary = @inet_pton($cidr);

            return $ipBinary !== false && $ruleBinary !== false && hash_equals($ruleBinary, $ipBinary);
        }

        [$subnet, $maskLength] = array_pad(explode('/', $cidr, 2), 2, null);
        if ($subnet === null || $maskLength === null || ! ctype_digit($maskLength)) {
            return false;
        }

        $ipBinary = @inet_pton($ip);
        $subnetBinary = @inet_pton($subnet);
        if ($ipBinary === false || $subnetBinary === false || strlen($ipBinary) !== strlen($subnetBinary)) {
            return false;
        }

        $maskLength = (int) $maskLength;
        if ($maskLength < 0 || $maskLength > strlen($ipBinary) * 8) {
            return false;
        }
        $bytes = intdiv($maskLength, 8);
        $bits = $maskLength % 8;

        if ($bytes > 0 && substr($ipBinary, 0, $bytes) !== substr($subnetBinary, 0, $bytes)) {
            return false;
        }

        if ($bits > 0) {
            $mask = chr((0xFF << (8 - $bits)) & 0xFF);
            if ((substr($ipBinary, $bytes, 1) & $mask) !== (substr($subnetBinary, $bytes, 1) & $mask)) {
                return false;
            }
        }

        return true;
    }

    public static function validIpOrCidr(string $value): bool
    {
        [$ip, $mask] = array_pad(explode('/', trim($value), 2), 2, null);
        $binary = @inet_pton($ip);
        if ($binary === false) {
            return false;
        }

        return $mask === null || (ctype_digit($mask) && (int) $mask <= strlen($binary) * 8);
    }
}
