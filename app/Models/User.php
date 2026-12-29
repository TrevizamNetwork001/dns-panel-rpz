<?php

namespace App\Models;

use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

#[Fillable(['name', 'email', 'password', 'role', 'empresa_id', 'avatar'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'last_login_at' => 'datetime',
        ];
    }

    public function empresa(): BelongsTo
    {
        return $this->belongsTo(Empresa::class);
    }

    public function isAdmin(): bool
    {
        return $this->role === 'admin';
    }

    public function isCliente(): bool
    {
        return $this->role === 'cliente';
    }

    public static function generateTemporaryPassword(): string
    {
        $alphabet = 'ABCDEFGHJKLMNPQRSTUVWXYZabcdefghijkmnopqrstuvwxyz23456789';
        $password = '';
        $max = strlen($alphabet) - 1;

        for ($i = 0; $i < 20; $i++) {
            $password .= $alphabet[random_int(0, $max)];
        }

        return substr($password, 0, 5).'-'.substr($password, 5, 5).'-'.substr($password, 10, 5).'-'.substr($password, 15, 5);
    }

    public static function avatarOptions(): array
    {
        return [
            // Opcoes profissionais primeiro (maior destaque na grade do perfil).
            'operador' => ['label' => 'Operador', 'symbol' => '🖱️'],
            'tecnico' => ['label' => 'Flamingo', 'symbol' => '🦩'],
            'engenheiro' => ['label' => 'Engenheiro', 'symbol' => '👷'],
            'rede' => ['label' => 'Rede', 'symbol' => '🌐'],
            // As chaves originais preservam as escolhas salvas nos perfis.
            'servidor' => ['label' => 'Ninja', 'symbol' => '🥷'],
            'escudo' => ['label' => 'Atleta', 'symbol' => '🏋️'],
            'ceo' => ['label' => 'CEO', 'symbol' => '🧑‍💼'],
            // Opcoes adicionais de avatar.
            'raposa' => ['label' => 'Raposa', 'symbol' => '🦊'],
            'lobo' => ['label' => 'Lobo', 'symbol' => '🐺'],
            'coruja' => ['label' => 'Coruja', 'symbol' => '🦉'],
            'gato' => ['label' => 'Gato', 'symbol' => '🐱'],
            'aguia' => ['label' => 'Águia', 'symbol' => '🦅'],
            'robo' => ['label' => 'Robô', 'symbol' => '🤖'],
            'astronauta' => ['label' => 'Astronauta', 'symbol' => '🧑‍🚀'],
            'boi' => ['label' => 'Boi', 'symbol' => '🐂'],
        ];
    }

    public function avatarSymbol(): ?string
    {
        $options = self::avatarOptions();

        return $options[$this->avatar]['symbol'] ?? null;
    }
}
