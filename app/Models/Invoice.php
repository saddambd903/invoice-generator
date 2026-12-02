<?php

namespace App\Models;

use App\Models\Concerns\HasPublicId;
use App\Models\Concerns\HasVerifyToken;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Invoice extends Model
{
    use HasPublicId, HasVerifyToken;

    public const TYPES = ['onetime' => 'One time', 'monthly' => 'Monthly'];

    /** Draft invoices can be changed any time; final ones lock (see LOCK_AFTER_DAYS). */
    public const STAGES = ['draft' => 'Draft', 'final' => 'Final'];

    /** A final invoice can be edited or deleted for this many days after it was made final. */
    public const LOCK_AFTER_DAYS = 5;

    /** Only final invoices: drafts are never counted in billed / collected / outstanding totals. */
    public function scopeFinal(\Illuminate\Database\Eloquent\Builder $query): void
    {
        $query->whereNotNull('finalized_at');
    }

    public function isDraft(): bool
    {
        return $this->finalized_at === null;
    }

    public function isFinal(): bool
    {
        return ! $this->isDraft();
    }

    /** draft | final */
    public function stage(): string
    {
        return $this->isDraft() ? 'draft' : 'final';
    }

    /** When editing and deleting stop being allowed. Null for a draft: drafts never lock. */
    public function locksAt(): ?\Illuminate\Support\Carbon
    {
        return $this->finalized_at?->copy()->addDays(self::LOCK_AFTER_DAYS);
    }

    public function isLocked(): bool
    {
        return $this->isFinal() && now()->greaterThanOrEqualTo($this->locksAt());
    }

    public const CURRENCIES = [
        'BDT' => ['name' => 'Bangladeshi Taka', 'symbol' => '৳'],
        'USD' => ['name' => 'US Dollar', 'symbol' => '$'],
        'EUR' => ['name' => 'Euro', 'symbol' => '€'],
        'GBP' => ['name' => 'British Pound', 'symbol' => '£'],
        'INR' => ['name' => 'Indian Rupee', 'symbol' => '₹'],
    ];

    protected $fillable = [
        'vendor_id', 'vendor_name', 'vendor_phone', 'vendor_email', 'vendor_address', 'number', 'type', 'invoice_date', 'due_date', 'billing_month',
        'currency', 'subtotal', 'discount_type', 'discount_value', 'discount_amount', 'tax_label', 'tax_type', 'tax_rate', 'tax_amount', 'shipping',
        'total', 'before_pay', 'now_pay', 'due', 'comment', 'finalized_at',
    ];

    protected function casts(): array
    {
        return [
            'invoice_date' => 'date',
            'due_date' => 'date',
            'finalized_at' => 'datetime',
            'subtotal' => 'decimal:2',
            'discount_value' => 'decimal:2',
            'discount_amount' => 'decimal:2',
            'tax_rate' => 'decimal:2',
            'tax_amount' => 'decimal:2',
            'shipping' => 'decimal:2',
            'total' => 'decimal:2',
            'before_pay' => 'decimal:2',
            'now_pay' => 'decimal:2',
            'paid_later' => 'decimal:2',
            'due' => 'decimal:2',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function vendor(): BelongsTo
    {
        return $this->belongsTo(Vendor::class);
    }

    public const DISCOUNT_TYPES = ['fixed' => 'Amount', 'percent' => '%'];

    /**
     * total = subtotal − discount + tax + shipping.
     * A % tax is charged on (subtotal − discount); a fixed tax is added as typed. Shipping is not taxed.
     *
     * @return array{subtotal: float, discount_amount: float, tax_amount: float, total: float}
     */
    public static function calculateTotals(float $subtotal, string $discountType, float $discountValue, float $taxRate, float $shipping, string $taxType = 'percent'): array
    {
        $subtotal = round($subtotal, 2);
        $discount = $discountType === 'percent'
            ? round($subtotal * min(max($discountValue, 0), 100) / 100, 2)
            : round(min(max($discountValue, 0), $subtotal), 2);
        $tax = $taxType === 'fixed'
            ? round(max($taxRate, 0), 2)
            : round(($subtotal - $discount) * min(max($taxRate, 0), 100) / 100, 2);

        return [
            'subtotal' => $subtotal,
            'discount_amount' => $discount,
            'tax_amount' => $tax,
            'total' => round($subtotal - $discount + $tax + max($shipping, 0), 2),
        ];
    }

    /** True when the invoice has any discount, tax or shipping (otherwise only "Total amount" is printed). */
    public function hasExtras(): bool
    {
        return (float) $this->discount_amount > 0 || (float) $this->tax_amount > 0 || (float) $this->shipping > 0;
    }

    /** "Discount (10%)" or "Discount". */
    public function discountLabel(): string
    {
        return $this->discount_type === 'percent'
            ? 'Discount ('.rtrim(rtrim(number_format((float) $this->discount_value, 2), '0'), '.').'%)'
            : 'Discount';
    }

    /** "VAT (15%)" for a % tax, just "VAT" for a fixed amount. */
    public function taxLabel(): string
    {
        $name = $this->tax_label ?: 'Tax';

        return $this->tax_type === 'fixed'
            ? $name
            : $name.' ('.rtrim(rtrim(number_format((float) $this->tax_rate, 2), '0'), '.').'%)';
    }

    /** Payments recorded after the invoice was issued, oldest first. */
    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class)->orderBy('paid_on')->orderBy('id');
    }

    /** Everything received: Before pay + Now pay on the invoice, plus every recorded payment. */
    public function totalPaid(): float
    {
        return round((float) $this->before_pay + (float) $this->now_pay + (float) $this->paid_later, 2);
    }

    /** Re-add the recorded payments and recalculate what is still due. Call after a payment is added or removed. */
    public function refreshPayments(): void
    {
        $this->paid_later = round((float) $this->payments()->sum('amount'), 2);
        $this->due = round((float) $this->total - $this->totalPaid(), 2);
        $this->save();
    }

    /** Payments can be recorded on final invoices that still have something due (even after the edit lock). */
    public function canTakePayment(): bool
    {
        return $this->isFinal() && (float) $this->due > 0.004;
    }

    public function items(): HasMany
    {
        return $this->hasMany(InvoiceItem::class)->orderBy('sl');
    }

    /**
     * Who the invoice was billed to, exactly as it was when the invoice was saved.
     * Falls back to the vendor record for any invoice saved before this was recorded.
     *
     * @return array{name: string, phone: ?string, email: ?string, address: ?string}
     */
    public function billTo(): array
    {
        $v = $this->vendor;

        return [
            'name' => $this->vendor_name ?? $v?->name ?? '',
            'phone' => $this->vendor_name !== null ? $this->vendor_phone : $v?->phone,
            'email' => $this->vendor_name !== null ? $this->vendor_email : $v?->email,
            'address' => $this->vendor_name !== null ? $this->vendor_address : $v?->address,
        ];
    }

    public function billToName(): string
    {
        return $this->billTo()['name'];
    }

    public function isMonthly(): bool
    {
        return $this->type === 'monthly';
    }

    public function symbol(): string
    {
        return self::CURRENCIES[$this->currency]['symbol'] ?? $this->currency.' ';
    }

    public function money(float|string|null $value): string
    {
        return $this->symbol().number_format((float) $value, 2);
    }

    /** paid | partial | unpaid */
    public function status(): string
    {
        if ((float) $this->due <= 0.004) {
            return 'paid';
        }

        return $this->totalPaid() > 0 ? 'partial' : 'unpaid';
    }

    public function statusLabel(): string
    {
        return ['paid' => 'Paid', 'partial' => 'Partly paid', 'unpaid' => 'Unpaid'][$this->status()];
    }

    public function billingMonthLabel(): ?string
    {
        return $this->billing_month
            ? \Carbon\Carbon::createFromFormat('Y-m-d', $this->billing_month.'-01')->format('F Y')
            : null;
    }
}
