<?php

// Settings for the admin area and the roles in the system.
return [
    // Name shown in the admin sidebar (set ADMIN_BRAND in .env to change it)
    'brand' => env('ADMIN_BRAND', 'folio'),

    // The roles an account can have. The label is the text shown on screen.
    // Citizen and Administrator are the ones in use; Member and Viewer are left over from the first design.
    'roles' => [
        'staff' => ['label' => 'Staff', 'description' => 'Reviews and manages community concerns.'],
        'sb_member' => ['label' => 'SB Member', 'description' => 'Sangguniang Bayan staff who review concerns and ordinance matches.'],
        'citizen' => ['label' => 'Citizen',       'description' => 'Submits and tracks community concerns.'],
        'admin'  => ['label' => 'Administrator', 'description' => 'Reviews the audit trail, checks accounts, and removes accounts.'],
        'member' => ['label' => 'Member',        'description' => 'Works in the workspace with the access you allow.'],
        'viewer' => ['label' => 'Viewer',        'description' => 'Read-only access with the permissions you allow.'],
    ],

    // Permissions a role can be given (only used for Member and Viewer; admins always can do everything).
    'permissions' => [
        'manage_members'    => ['label' => 'Manage members',          'description' => 'Invite, remove, and change member roles.'],
        'edit_settings'     => ['label' => 'Edit workspace settings', 'description' => 'Update account and workspace preferences.'],
        'view_audit'        => ['label' => 'View audit trail & history', 'description' => 'Review activity and account changes.'],
        'deactivate_account'=> ['label' => 'Deactivate account',      'description' => 'Disable account access while keeping history.'],
    ],

    // Starting permissions for the editable roles (the admin role is always allowed everything).
    'defaults' => [
        'member' => ['manage_members' => false, 'edit_settings' => true,  'view_audit' => true,  'deactivate_account' => false],
        'viewer' => ['manage_members' => false, 'edit_settings' => false, 'view_audit' => false, 'deactivate_account' => false],
    ],

    'committees' => [
        'environmental_protection' => [
            'name' => 'Committee on Environmental Protection, Natural Resources, and Solid Waste Management',
            'focus' => 'Illegal dumping, uncollected garbage, littering, open burning, and waterway obstruction.',
        ],
        'public_works' => [
            'name' => 'Committee on Public Works, Infrastructure, and Flood Control',
            'focus' => 'Clogged drainage systems, street flooding, road repairs, and public infrastructure improvements.',
        ],
        'health_sanitation' => [
            'name' => 'Committee on Health, Sanitation, and Social Services',
            'focus' => 'Public hygiene, sanitation hazards, wastewater, and community health ordinances.',
        ],
        'rules_ordinances' => [
            'name' => 'Committee on Rules, Ordinances, Legal Matters, and Good Governance',
            'focus' => 'Reviewing ordinance gaps, drafting new municipal ordinances, and enforcing existing local laws.',
        ],
        'peace_order' => [
            'name' => 'Committee on Peace and Order, Public Safety, and Disaster Risk Reduction',
            'focus' => 'Hazardous burning, public safety threats, flood response, and barangay-level enforcement.',
        ],
    ],
    'environment_decision_committee' => 'environmental_protection',
];
