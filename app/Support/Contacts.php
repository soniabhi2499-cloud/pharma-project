<?php

namespace App\Support;

use App\Enums\ContactType;
use App\Models\Customer;
use App\Models\Doctor;
use Illuminate\Database\Eloquent\Model;

/**
 * Contacts are doctors or customers (stockists / chemists). Forms refer to one with a key
 * such as "doctor:12" or "customer:5" so a single select can offer all of them.
 */
final class Contacts
{
    public static function key(Model $contact): string
    {
        return ($contact instanceof Doctor ? 'doctor:' : 'customer:').$contact->getKey();
    }

    /** Resolves a key within the signed-in workspace; null when it is malformed or not found. */
    public static function find(?string $key): Doctor|Customer|null
    {
        if ($key === null || ! preg_match('/^(doctor|customer):(\d+)$/', $key, $m)) {
            return null;
        }

        return $m[1] === 'doctor' ? Doctor::find($m[2]) : Customer::find($m[2]);
    }

    public static function type(Doctor|Customer $contact): ContactType
    {
        return $contact instanceof Doctor ? ContactType::Doctor : ContactType::from($contact->type->value);
    }

    /** @return array{doctor_id: ?int, customer_id: ?int, contact_type: string} */
    public static function columns(Doctor|Customer $contact): array
    {
        return [
            'doctor_id' => $contact instanceof Doctor ? $contact->id : null,
            'customer_id' => $contact instanceof Customer ? $contact->id : null,
            'contact_type' => self::type($contact)->value,
        ];
    }

    public static function name(Doctor|Customer $contact): string
    {
        return $contact instanceof Doctor ? $contact->name : $contact->firm_name;
    }

    /**
     * Active contacts grouped for a select with optgroups, plus any extra keys (e.g. an archived
     * contact already on the record being edited).
     *
     * @param  list<string>  $include
     * @return array<string, array<string, string>>
     */
    public static function options(array $include = []): array
    {
        $includeIds = fn (string $prefix) => array_map(
            fn ($k) => (int) substr($k, strlen($prefix) + 1),
            array_filter($include, fn ($k) => str_starts_with((string) $k, $prefix.':')),
        );

        $doctors = Doctor::query()
            ->where(fn ($q) => $q->where('is_active', true)->orWhereIn('id', $includeIds('doctor')))
            ->orderBy('name')->get(['id', 'name', 'speciality', 'clinic_name', 'city']);

        $customers = Customer::query()
            ->where(fn ($q) => $q->where('is_active', true)->orWhereIn('id', $includeIds('customer')))
            ->orderBy('firm_name')->get(['id', 'type', 'firm_name', 'city']);

        $groups = ['Doctors' => [], 'Stockists' => [], 'Chemists' => []];
        foreach ($doctors as $d) {
            $groups['Doctors']['doctor:'.$d->id] = collect([$d->name, $d->speciality, $d->clinic_name, $d->city])->filter()->implode(' · ');
        }
        foreach ($customers as $c) {
            $group = $c->type->value === 'stockist' ? 'Stockists' : 'Chemists';
            $groups[$group]['customer:'.$c->id] = collect([$c->firm_name, $c->city])->filter()->implode(' · ');
        }

        return array_filter($groups);
    }

    /** Google Maps search link for a contact's address, or null without an address. */
    public static function directionsUrl(Doctor|Customer $contact): ?string
    {
        $parts = array_filter([
            $contact instanceof Doctor ? $contact->clinic_name : $contact->firm_name,
            $contact->address, $contact->city, $contact->pincode,
        ]);

        return $contact->address || $contact->city
            ? 'https://www.google.com/maps/search/?api=1&query='.rawurlencode(implode(', ', $parts))
            : null;
    }
}
