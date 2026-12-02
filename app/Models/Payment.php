<?php

namespace App\Models;

use App\Models\Concerns\HasPublicId;
use App\Models\Concerns\HasVerifyToken;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Money received against an invoice after it was issued.
 * The invoice keeps its number; each payment gets its own receipt number (RCPT-0001, RCPT-0002, …).
 */
class Payment extends Model
{
    use HasPublicId, HasVerifyToken;

    public const METHODS = ['Cash', 'bKash', 'Nagad', 'Rocket', 'Bank transfer', 'Cheque', 'Card', 'Other'];

    /** A payment can be deleted (to fix a mistake) for this many days after it was recorded. */
    public const DELETE_WITHIN_DAYS = 5;

    protected $fillable = ['invoice_id', 'receipt_number', 'paid_on', 'amount', 'method', 'note'];

    protected function casts(): array
    {
        return [
            'paid_on' => 'date',
            'amount' => 'decimal:2',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }

    public function deletableUntil(): \Illuminate\Support\Carbon
    {
        return ($this->created_at ?? now())->copy()->addDays(self::DELETE_WITHIN_DAYS);
    }

    public function isDeletable(): bool
    {
        return now()->lessThan($this->deletableUntil());
    }
}
