<?php

namespace App\Models\Concerns;

use Illuminate\Support\Str;

/**
 * A random code (24 letters/digits) for the public "is this document real?" page.
 * Printed on the document as a QR code; it only shows that one document's summary.
 */
trait HasVerifyToken
{
    public const VERIFY_TOKEN_PATTERN = '[A-Za-z0-9]{24}';

    protected static function bootHasVerifyToken(): void
    {
        static::creating(function ($model) {
            if (empty($model->verify_token)) {
                $model->verify_token = Str::random(24);
            }
        });
    }

    public function verifyUrl(): string
    {
        return route('verify.show', $this->verify_token);
    }
}
