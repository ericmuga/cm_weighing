<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class KitchenReceiver extends Model
{
    protected $fillable = [
        'name',
        'employee_number',
        'identity_hash',
        'active',
    ];

    protected $hidden = [
        'identity_hash',
    ];

    protected $casts = [
        'active' => 'boolean',
    ];

    public static function normalizeIdentifier(string $identifier): string
    {
        return strtoupper(preg_replace('/\s+/', '', trim($identifier)));
    }

    public static function canManage(?string $username): bool
    {
        return $username !== null
            && in_array(strtolower($username), config('kitchen.receiver_admin_users', []), true);
    }

    public function transfers()
    {
        return $this->hasMany(Transfer::class);
    }
}
