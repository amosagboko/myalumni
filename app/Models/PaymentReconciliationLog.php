<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PaymentReconciliationLog extends Model
{
    protected $fillable = [
        'alumni_id',
        'transaction_id',
        'actor_user_id',
        'previous_status',
        'resulting_status',
        'credo_reference',
        'provider_response',
    ];

    protected $casts = [
        'provider_response' => 'array',
    ];

    public function alumni(): BelongsTo
    {
        return $this->belongsTo(Alumni::class);
    }

    public function transaction(): BelongsTo
    {
        return $this->belongsTo(Transaction::class);
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_user_id');
    }
}
