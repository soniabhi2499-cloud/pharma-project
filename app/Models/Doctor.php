<?php

namespace App\Models;

use App\Enums\DoctorCategory;
use App\Models\Concerns\Auditable;
use App\Models\Concerns\BelongsToWorkspace;
use App\Models\Concerns\HasActiveStatus;
use App\Support\CodeGenerator;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Doctor extends Model
{
    use Auditable, BelongsToWorkspace, HasActiveStatus, HasFactory;

    public const CODE_PREFIX = 'DR';

    public const WEEKDAYS = [
        'mon' => 'Mon', 'tue' => 'Tue', 'wed' => 'Wed', 'thu' => 'Thu',
        'fri' => 'Fri', 'sat' => 'Sat', 'sun' => 'Sun',
    ];

    /** Suggestions only; any speciality text is allowed. */
    public const SPECIALITIES = [
        'General Physician', 'Cardiologist', 'Dermatologist', 'Diabetologist', 'ENT Specialist',
        'Gastroenterologist', 'Gynaecologist', 'Nephrologist', 'Neurologist', 'Oncologist',
        'Ophthalmologist', 'Orthopaedic', 'Paediatrician', 'Psychiatrist', 'Pulmonologist',
        'Surgeon', 'Urologist', 'Dentist',
    ];

    protected $fillable = [
        'code', 'name', 'speciality', 'qualification', 'clinic_name', 'phone', 'email',
        'address', 'city', 'pincode', 'territory_id', 'category', 'visit_frequency',
        'visiting_days', 'visit_time_from', 'visit_time_to', 'preferred_stockist_id', 'notes',
    ];

    /** Visit statistics are maintained by the visits module and kept out of the change history. */
    protected array $auditExclude = ['last_visit_at', 'next_visit_date'];

    public function visits(): HasMany
    {
        return $this->hasMany(Visit::class);
    }

    protected function casts(): array
    {
        return [
            'category' => DoctorCategory::class,
            'visit_frequency' => 'integer',
            'visiting_days' => 'array',
            'last_visit_at' => 'datetime',
            'next_visit_date' => 'date',
            'is_active' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (Doctor $doctor) {
            if (blank($doctor->code)) {
                $doctor->code = CodeGenerator::next(static::class, self::CODE_PREFIX, $doctor->workspace_id);
            }
        });
    }

    public function territory(): BelongsTo
    {
        return $this->belongsTo(Territory::class);
    }

    public function preferredStockist(): BelongsTo
    {
        return $this->belongsTo(Customer::class, 'preferred_stockist_id');
    }

    /** Products promoted to this doctor. */
    public function products(): BelongsToMany
    {
        return $this->belongsToMany(Product::class)->withTimestamps();
    }

    public function visitingDaysLabel(): string
    {
        $days = array_intersect_key(self::WEEKDAYS, array_flip($this->visiting_days ?? []));

        return $days ? implode(', ', $days) : '—';
    }

    public function visitingTimeLabel(): ?string
    {
        if (! $this->visit_time_from && ! $this->visit_time_to) {
            return null;
        }

        $format = fn (?string $t) => $t ? date('h:i A', strtotime($t)) : '…';

        return $format($this->visit_time_from).' – '.$format($this->visit_time_to);
    }
}
