<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RecursiveDnsServer extends Model
{
    protected $fillable = [
        'empresa_id', 'name', 'hostname', 'ipv4', 'ipv6', 'ssh_family', 'ssh_port', 'ssh_user',
        'ssh_fingerprint', 'ssh_password', 'diagnostic', 'diagnosed_at',
    ];

    protected $hidden = ['ssh_password', 'password_hint'];

    protected function casts(): array
    {
        return ['ssh_password' => 'encrypted', 'password_hint' => 'encrypted', 'diagnostic' => 'array', 'diagnosed_at' => 'datetime'];
    }

    public function empresa(): BelongsTo
    {
        return $this->belongsTo(Empresa::class);
    }

    public function canInstall(): bool
    {
        return isset($this->diagnostic['recommended'])
            && ($this->diagnostic['unbound'] ?? null) === '1'
            && ($this->diagnostic['active'] ?? null) !== '0'
            && ($this->diagnostic['port_53'] ?? null) === '0';
    }

    public function sshAddress(): string
    {
        return $this->ssh_family == 6 ? $this->ipv6 : $this->ipv4;
    }
}
