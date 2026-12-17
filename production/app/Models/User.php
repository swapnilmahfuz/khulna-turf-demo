<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

#[Hidden(['password', 'remember_token', 'pin_hash'])]
class User extends Authenticatable
{
    use HasFactory, Notifiable;

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'password' => 'hashed',
            'is_active' => 'boolean',
            'pin_locked_until' => 'datetime',
            'last_login_at' => 'datetime',
        ];
    }

    /** Address of the profile picture, or null when there is none. */
    public function avatarUrl(): ?string
    {
        return $this->avatar_path ? asset('uploads/'.$this->avatar_path) : null;
    }

    /** Up to two letters for the round badge when there is no picture. */
    public function initials(): string
    {
        $words = preg_split('/\s+/', trim((string) $this->name)) ?: [];

        return mb_strtoupper(implode('', array_map(fn ($w) => mb_substr($w, 0, 1), array_slice(array_filter($words), 0, 2))));
    }

    public function isOwner(): bool
    {
        return $this->role === 'owner';
    }

    /** The Owner or a Managing partner: both can do everything except set the void PIN (R78). */
    public function isOwnerLike(): bool
    {
        return in_array($this->role, ['owner', 'partner'], true);
    }

    /** The name a screen shows for a role. */
    public static function roleLabel(string $role): string
    {
        return match ($role) {
            'partner' => 'Managing partner',
            'pos_operator' => 'POS operator',
            default => ucfirst($role),
        };
    }

    public function isStaff(): bool
    {
        return $this->role === 'staff';
    }
}
