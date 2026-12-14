<?php

namespace App\Support;

use App\Enums\UserRole;

/**
 * Single source of truth for permission names and which role gets which.
 * After changing this file run: php artisan db:seed --class=RolesAndPermissionsSeeder
 */
final class Permissions
{
    public const USERS_MANAGE = 'users.manage';
    public const SETTINGS_MANAGE = 'settings.manage';
    public const AUDIT_VIEW = 'audit.view';

    public const MASTERS_VIEW = 'masters.view';
    public const MASTERS_MANAGE = 'masters.manage';
    public const MASTERS_IMPORT = 'masters.import';

    public const VISITS_VIEW = 'visits.view';
    public const VISITS_MANAGE = 'visits.manage';

    public const ORDERS_VIEW = 'orders.view';
    public const ORDERS_MANAGE = 'orders.manage';

    /** Dispatches, delivery, invoices, returns and credit notes. */
    public const FULFILMENT_VIEW = 'fulfilment.view';
    public const FULFILMENT_MANAGE = 'fulfilment.manage';
    /** Confirming a credit note reduces what the customer owes, so it is a separate right. */
    public const CREDIT_NOTES_CONFIRM = 'credit_notes.confirm';

    /** Receipts, allocation, customer ledger, outstanding and ageing. */
    public const PAYMENTS_VIEW = 'payments.view';
    public const PAYMENTS_MANAGE = 'payments.manage';

    /** Follow-up tasks and reports. */
    public const TASKS_MANAGE = 'tasks.manage';
    public const REPORTS_VIEW = 'reports.view';

    /** Targets and expenses. */
    public const TARGETS_MANAGE = 'targets.manage';
    public const EXPENSES_MANAGE = 'expenses.manage';
    public const EXPENSES_APPROVE = 'expenses.approve';

    /** @return list<string> */
    public static function all(): array
    {
        return [
            self::USERS_MANAGE,
            self::SETTINGS_MANAGE,
            self::AUDIT_VIEW,
            self::MASTERS_VIEW,
            self::MASTERS_MANAGE,
            self::MASTERS_IMPORT,
            self::VISITS_VIEW,
            self::VISITS_MANAGE,
            self::ORDERS_VIEW,
            self::ORDERS_MANAGE,
            self::FULFILMENT_VIEW,
            self::FULFILMENT_MANAGE,
            self::CREDIT_NOTES_CONFIRM,
            self::PAYMENTS_VIEW,
            self::PAYMENTS_MANAGE,
            self::TASKS_MANAGE,
            self::REPORTS_VIEW,
            self::TARGETS_MANAGE,
            self::EXPENSES_MANAGE,
            self::EXPENSES_APPROVE,
        ];
    }

    /** @return array<string, list<string>> role value => permission names */
    public static function matrix(): array
    {
        return [
            UserRole::Admin->value => self::all(),
            UserRole::Executive->value => [
                self::MASTERS_VIEW, self::MASTERS_MANAGE, self::MASTERS_IMPORT,
                self::VISITS_VIEW, self::VISITS_MANAGE,
                self::ORDERS_VIEW, self::ORDERS_MANAGE,
                self::FULFILMENT_VIEW, self::FULFILMENT_MANAGE,
                self::PAYMENTS_VIEW, self::PAYMENTS_MANAGE,
                self::TASKS_MANAGE, self::REPORTS_VIEW,
                self::EXPENSES_MANAGE,
            ],
            UserRole::BackOffice->value => [
                self::MASTERS_VIEW, self::VISITS_VIEW, self::ORDERS_VIEW,
                self::FULFILMENT_VIEW, self::FULFILMENT_MANAGE, self::CREDIT_NOTES_CONFIRM,
                self::PAYMENTS_VIEW, self::PAYMENTS_MANAGE,
                self::TASKS_MANAGE, self::REPORTS_VIEW,
                self::EXPENSES_MANAGE, self::EXPENSES_APPROVE,
            ],
        ];
    }
}
