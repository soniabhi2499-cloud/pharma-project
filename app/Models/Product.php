<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use App\Models\Concerns\BelongsToWorkspace;
use App\Models\Concerns\HasActiveStatus;
use App\Support\CodeGenerator;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class Product extends Model
{
    use Auditable, BelongsToWorkspace, HasActiveStatus, HasFactory;

    public const CODE_PREFIX = 'PR';

    /** GST slabs accepted, including pre-2025 slabs so older price lists still import. */
    public const GST_RATES = ['0', '0.25', '3', '5', '12', '18', '28', '40'];

    /** Suggestions only; any unit text is allowed. */
    public const UNITS = ['Strip', 'Bottle', 'Box', 'Tube', 'Vial', 'Ampoule', 'Sachet', 'Jar', 'Pack', 'Piece'];

    protected $fillable = [
        'code', 'name', 'composition', 'category', 'pack_size', 'unit', 'hsn_code',
        'mrp', 'stockist_rate', 'retailer_rate', 'gst_rate', 'scheme',
    ];

    protected function casts(): array
    {
        return [
            'mrp' => 'decimal:2',
            'stockist_rate' => 'decimal:2',
            'retailer_rate' => 'decimal:2',
            'gst_rate' => 'decimal:2',
            'is_active' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (Product $product) {
            if (blank($product->code)) {
                $product->code = CodeGenerator::next(static::class, self::CODE_PREFIX, $product->workspace_id);
            }
        });
    }

    public function doctors(): BelongsToMany
    {
        return $this->belongsToMany(Doctor::class)->withTimestamps();
    }

    public function displayName(): string
    {
        return $this->name.($this->pack_size ? ' '.$this->pack_size : '').' ('.$this->code.')';
    }

    /** "18" or "0.25": GST rate without trailing zeros, matching GST_RATES. */
    public function gstValue(): string
    {
        return rtrim(rtrim(number_format((float) $this->gst_rate, 2, '.', ''), '0'), '.');
    }

    public function gstLabel(): string
    {
        return $this->gstValue().'%';
    }

    /** @return array<string, string> */
    public static function gstOptions(): array
    {
        return array_combine(self::GST_RATES, array_map(fn ($r) => $r.'%', self::GST_RATES));
    }
}
