<?php

namespace App\Support;

use App\Models\Role;

final class PermissionCatalog
{
    /** slug => [label, group] */
    public const PERMISSIONS = [
        'dashboard.view' => ['View home dashboard', 'General'],
        'users.manage' => ['Manage user accounts', 'Administration'],
        'roles.configure' => ['Configure role permissions', 'Administration'],
        'audit.view' => ['View audit trail', 'Administration'],
        'backups.manage' => ['Back up and download records', 'Administration'],
        'beneficiaries.view' => ['View beneficiary profiles', 'Beneficiaries'],
        'beneficiaries.manage' => ['Add and edit beneficiary profiles', 'Beneficiaries'],
        'rsbsa.register' => ['Add beneficiaries', 'Beneficiaries'],
        'beneficiaries.approve' => ['Approve walk-in registrations', 'Beneficiaries'],
        'interventions.view' => ['View the DA intervention list', 'Interventions'],
        'interventions.view_lgu' => ['View the LGU intervention list', 'Interventions'],
        'interventions.validate' => ['Change eligibility status (e.g. Deceased, Duplicate)', 'Interventions'],
        'interventions.claim' => ['Process intervention claims', 'Interventions'],
        'interventions.archive' => ['Archive and restore intervention records', 'Interventions'],
        'intervention_records.manage' => ['Encode intervention records', 'Interventions'],
        'intervention_records.create' => ['Add intervention records (DA)', 'Interventions'],
        'cycles.manage' => ['Manage distribution cycles', 'Interventions'],
        'programs.manage' => ['Manage DA and LGU programs', 'Interventions'],
        'requests.create' => ['File assistance requests', 'Interventions'],
        'requests.view' => ['View assistance requests', 'Interventions'],
        'claiming.view' => ['View the claiming calendar', 'Interventions'],
        'requests.decide' => ['Approve or deny assistance requests', 'Interventions'],
        'inventory.view' => ['View inventory', 'Inventory'],
        'inventory.manage' => ['Record stock movements', 'Inventory'],
        'stocks.view' => ['View the available stocks of the programs', 'Inventory'],
        'damage.view' => ['View agricultural damage reports', 'Damage Recording'],
        'damage.create' => ['File agricultural damage reports', 'Damage Recording'],
        'damage.validate' => ['Validate agricultural damage reports', 'Damage Recording'],
        'damage.configure' => ['Manage crises and crop reference values', 'Damage Recording'],
        'import.run' => ['Import Excel files', 'Data'],
        'export.run' => ['Export beneficiary lists', 'Data'],
        'reports.generate' => ['Generate reports', 'Reports'],
        // The process between offices (panel, Dec 4). Which step an account may take also depends on its office.
        'requests.forward' => ['Check requests and send them on to LGU or DA (OMAG)', 'Process'],
        'requests.confirm_lgu' => ['Confirm whether LGU has the program (LGU)', 'Process'],
        'ar.view' => ['View acknowledgment receipts', 'Process'],
        'ar.sign' => ['Sign acknowledgment receipts for the office', 'Process'],
        'ar.receive' => ['Receive signed acknowledgment receipts (DA or LGU)', 'Process'],
        'messages.post' => ['Write messages on requests and receipts', 'Process'],
        'rsbsa_requests.view' => ['View RSBSA number requests', 'Process'],
        'needs.view' => ['View the farmer needs survey', 'Process'],
        'needs.manage' => ['Record the farmer needs survey', 'Process'],
    ];

    /**
     * Not given to the Administrator by default (group, Dec 3): only DA keeps and adds the intervention records, and the
     * RSBSA No. requests are set aside (no role has them; the Administrator can turn them back on under Roles).
     */
    public const NOT_FOR_ADMIN = ['intervention_records.manage', 'intervention_records.create', 'rsbsa_requests.view'];

    /** Every role keeps its landing page; without it login ends on a 403. */
    public const ALWAYS_GRANTED = ['dashboard.view'];

    /** Permissions the Administrator role can never lose (prevents lock-out). */
    public const LOCKED_FOR_ADMIN = ['users.manage', 'roles.configure'];

    private const AGRITECH_DEFAULTS = [
        'dashboard.view', 'beneficiaries.view',
        'interventions.view', 'interventions.view_lgu', 'interventions.validate', 'interventions.claim', 'claiming.view',
        'damage.view', 'damage.create', 'damage.validate', 'reports.generate', 'requests.create', 'requests.view',
        'requests.forward', 'ar.view', 'ar.sign', 'messages.post', 'needs.view', 'needs.manage', 'stocks.view',
        'inventory.view', 'inventory.manage',
    ];

    private const ENCODER_DEFAULTS = [
        'dashboard.view', 'beneficiaries.view', 'beneficiaries.manage', 'rsbsa.register',
        'interventions.claim', 'claiming.view',
        'inventory.view', 'inventory.manage', 'stocks.view',
        'damage.view', 'damage.create', 'reports.generate', 'requests.create', 'ar.view', 'messages.post', 'needs.view', 'needs.manage',
    ];

    /**
     * The other offices (Canva "Users", Dec 4; group, Nov 30 and Dec 2): only OMAG exports, and only DA uploads its own
     * masterlist, which decides the requests waiting at DA. DA decides the requests LGU cannot give, keeps the intervention
     * records, sees its stocks and the needs survey, records its stock in the inventory, and receives the AR; APCO only
     * signs the AR; LGU confirms its programs and receives its ARs; a barangay secretary sees its farmers and the schedule,
     * files requests, signs the AR for their own barangay and updates the inventory (group, Dec 3 and 4).
     */
    private const OFFICE_DEFAULTS = [
        Role::DA => ['dashboard.view', 'beneficiaries.view', 'import.run', 'interventions.view', 'intervention_records.manage', 'intervention_records.create', 'claiming.view', 'requests.view', 'requests.decide',
            'damage.view', 'ar.view', 'ar.receive', 'messages.post', 'stocks.view', 'needs.view', 'inventory.view', 'inventory.manage'],
        Role::APCO => ['dashboard.view', 'beneficiaries.view', 'ar.view', 'ar.sign', 'messages.post'],
        Role::LGU => ['dashboard.view', 'beneficiaries.view', 'interventions.view_lgu', 'claiming.view', 'requests.view',
            'requests.confirm_lgu', 'ar.view', 'ar.receive', 'messages.post', 'needs.view', 'stocks.view'],
        Role::BARANGAY => ['dashboard.view', 'beneficiaries.view', 'interventions.view', 'interventions.view_lgu', 'claiming.view', 'requests.view',
            'interventions.claim', 'requests.create', 'ar.view', 'ar.sign', 'messages.post', 'inventory.view', 'inventory.manage'],
    ];

    /** @return array<string, list<string>> role slug => permission slugs */
    public static function defaults(): array
    {
        return [
            Role::ADMIN => array_values(array_diff(array_keys(self::PERMISSIONS), self::NOT_FOR_ADMIN)),
            Role::AGRITECH => self::AGRITECH_DEFAULTS,
            Role::ENCODER => self::ENCODER_DEFAULTS,
            Role::AGRITECH_ENCODER => array_values(array_unique([...self::AGRITECH_DEFAULTS, ...self::ENCODER_DEFAULTS])),
            ...self::OFFICE_DEFAULTS,
        ];
    }
}
