<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Family extends Model
{
    protected $fillable = [
        'name',
        'phone',
        'notification_email',
    ];

    public function students(): HasMany
    {
        return $this->hasMany(User::class, 'family_id');
    }

    public function notificationEmail(): ?string
    {
        $email = trim((string) ($this->notification_email ?? ''));

        return $email !== '' ? $email : null;
    }
}
