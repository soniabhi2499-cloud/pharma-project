<?php

namespace App\Models\Concerns;

use App\Enums\ContactType;
use App\Models\Customer;
use App\Models\Doctor;
use App\Support\Contacts;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** For records about one contact: doctor_id or customer_id, plus contact_type. */
trait HasContact
{
    public function doctor(): BelongsTo
    {
        return $this->belongsTo(Doctor::class);
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function contact(): Doctor|Customer|null
    {
        return $this->doctor_id ? $this->doctor : $this->customer;
    }

    public function contactName(): string
    {
        $contact = $this->contact();

        return $contact ? Contacts::name($contact) : '—';
    }

    public function contactKey(): ?string
    {
        return match (true) {
            $this->doctor_id !== null => 'doctor:'.$this->doctor_id,
            $this->customer_id !== null => 'customer:'.$this->customer_id,
            default => null,
        };
    }

    public function contactRoute(): ?string
    {
        return match (true) {
            $this->doctor_id !== null => route('doctors.show', $this->doctor_id),
            $this->customer_id !== null => route('customers.show', $this->customer_id),
            default => null,
        };
    }

    public function scopeForContact(Builder $query, Doctor|Customer $contact): Builder
    {
        return $contact instanceof Doctor
            ? $query->where($this->qualifyColumn('doctor_id'), $contact->id)
            : $query->where($this->qualifyColumn('customer_id'), $contact->id);
    }

    public function contactTypeEnum(): ContactType
    {
        return ContactType::from($this->contact_type);
    }
}
