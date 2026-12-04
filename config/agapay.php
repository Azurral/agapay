<?php

use App\Models\Role;

return [
    // The release shown on screen; bumped with every release (the commit is named after it, e.g. "v0.9.3").
    // Data Privacy Act (RA 10173) wording, shown on the landing page, the privacy notice and the consent checkboxes.
    'privacy_notice' => 'AGAPAY keeps the personal information of farmers registered with the Office of the Municipal Agriculturist, Bontoc, only to manage agricultural programs and assistance, in line with the Data Privacy Act of 2012 (RA 10173). Only authorized OMAG staff can access it, and every change is recorded.',
    'consent_text' => 'The farmer has given consent for OMAG to record and use their personal information for agricultural programs and assistance, as stated in the privacy notice.',
    'import_consent_text' => 'The farmers in this file gave consent for OMAG to record and use their personal information for agricultural programs and assistance (for example on their RSBSA forms), as stated in the privacy notice.',

    'version' => '0.24.0',

    // In-app updates of the office copy ("AGAPAY for Windows"): the Administrator sees "Update available" when GitHub
    // has a newer release. Off in a development copy, which is updated from the source code.
    'updates' => [
        'enabled' => (bool) env('AGAPAY_UPDATES', false),
        'repository' => env('AGAPAY_UPDATE_REPOSITORY', 'Azurral/agapay'),
    ],

    // 'office' = AGAPAY for Windows on one laptop (installer, tools\backup.ps1, in-app updates);
    // 'cloud' = one online server shared by every staff laptop (Backups page with 3-2-1 encrypted backups).
    // Colour themes (resources/css/app.css, html[data-palette]): the side panel offers them; each user's choice is
    // saved on the account. Navy & Gold follows the LGU Bontoc site, Green & Cream the Department of Agriculture's.
    'themes' => [
        'navy' => ['label' => 'Navy & Gold', 'swatch' => ['#1b2f6b', '#f5c518']],
        'green' => ['label' => 'Green & Cream', 'swatch' => ['#11692e', '#efe7d1']],
        'violet' => ['label' => 'Violet & Blue', 'swatch' => ['#5a5de3', '#00fff2']],
    ],
    'default_theme' => 'navy',

    'edition' => env('AGAPAY_EDITION', 'office'),

    // Geolocation (panel): every farm has GPS coordinates; each damage photo must carry its own GPS position (EXIF)
    // taken within max_km of the farm, or the report is refused. check_photos is off only in the old automated tests.
    'geo' => [
        'check_photos' => (bool) env('AGAPAY_GEO_CHECK', true),
        'max_km' => (float) env('AGAPAY_GEO_MAX_KM', 2),
    ],

    // Proof checks (panel): the printed name and number on ID photos and validation proofs are read with Tesseract
    // OCR when it is installed (binary: its full path, or found on PATH / C:\Program Files\Tesseract-OCR). Without it
    // the checks say "not read" and the Administrator compares by eye.
    'ocr' => [
        'enabled' => (bool) env('AGAPAY_OCR', true),
        'binary' => env('AGAPAY_OCR_BINARY', ''),
        'timeout' => (int) env('AGAPAY_OCR_TIMEOUT', 30),
    ],

    // Where damage photos and generated reports are kept: 'local' (storage/app/private; on the cloud server a persistent
    // volume) or 's3' (any S3-compatible object storage, set with the AWS_* variables).
    'files_disk' => env('AGAPAY_FILES_DISK', 'local'),

    // Evaluation copy for the panel (AGAPAY-Setup-Evaluation.exe or the Mac copy): sample records only. Every page says
    // so, and the sign-in page lists the test accounts.
    'evaluation' => (bool) env('AGAPAY_EVALUATION', false),

    // Development/demo password for seeded accounts. Change in .env for any real deployment.
    'seed_password' => env('AGAPAY_SEED_PASSWORD', 'Agapay@2026'),

    // Pins only the header date (e.g. the Figma "Wed, July 22") for `npm run visual`.
    // Never freeze the global clock: session cookie expiry is computed from it.
    'frozen_now' => env('APP_ENV') === 'production' ? null : env('AGAPAY_FROZEN_NOW'),

    // Sidebar (panel, Dec 4): one menu in the order of the process for every role, under group headings. Each item is
    // filtered by its permission, so a role simply does not see what it may not open. `match` adds query values that
    // must also match for the item to be highlighted (the Requests tab of the LGU page).
    'nav' => [
        ['label' => null, 'items' => [
            ['label' => 'Home', 'route' => 'dashboard', 'icon' => 'home', 'permission' => 'dashboard.view'],
        ]],
        ['label' => 'Farmers', 'items' => [
            ['label' => 'Beneficiary Profiles', 'route' => 'beneficiaries.index', 'icon' => 'profile', 'permission' => 'beneficiaries.manage'],
            ['label' => 'Add Beneficiary', 'route' => 'beneficiaries.create', 'icon' => 'plus', 'permission' => 'rsbsa.register'],
            ['label' => 'Upload Excel', 'route' => 'import.index', 'icon' => 'newly-registered', 'permission' => 'import.run'],
            ['label' => 'Walk-in Approvals', 'route' => 'beneficiaries.approvals', 'icon' => 'validation', 'permission' => 'beneficiaries.approve'],
            ['label' => 'RSBSA No. Requests', 'route' => 'rsbsa-requests.index', 'icon' => 'task', 'permission' => 'rsbsa_requests.view'],
        ]],
        ['label' => 'Requests & Programs', 'items' => [
            ['label' => 'New Request', 'route' => 'assistance-requests.create', 'icon' => 'plus', 'permission' => 'requests.create'],
            ['label' => 'Intervention Requests', 'route' => 'assistance-requests.index', 'icon' => 'task', 'permission' => 'requests.view'],
            ['label' => 'DA Intervention', 'route' => 'interventions.da', 'icon' => 'report', 'permission' => 'interventions.view'],
            ['label' => 'LGU Intervention', 'route' => 'interventions.lgu', 'match' => ['tab' => null], 'icon' => 'report', 'permission' => 'interventions.view_lgu'],
            ['label' => 'Intervention Records', 'route' => 'intervention-records.index', 'icon' => 'report', 'permission' => 'intervention_records.manage'],
            ['label' => 'Programs', 'route' => 'interventions.index', 'icon' => 'task', 'permission' => 'programs.manage'],
            ['label' => 'Farmer Needs Survey', 'route' => 'farmer-needs.index', 'icon' => 'report', 'permission' => 'needs.view'],
        ]],
        ['label' => 'Claiming', 'items' => [
            ['label' => 'Claiming Calendar', 'route' => 'claiming.index', 'icon' => 'calendar-nav', 'permission' => 'claiming.view'],
            ['label' => 'Receipts (AR)', 'route' => 'receipts.index', 'icon' => 'validation', 'permission' => 'ar.view'],
        ]],
        ['label' => 'Crisis', 'items' => [
            ['label' => 'Crisis Reports', 'route' => 'damage.index', 'icon' => 'disaster', 'permission' => 'damage.view'],
            ['label' => 'File Crisis Report', 'route' => 'damage.create', 'icon' => 'plus', 'permission' => 'damage.create'],
        ]],
        ['label' => 'Supplies & Reports', 'items' => [
            ['label' => 'Available Stocks', 'route' => 'stocks.index', 'icon' => 'inventory', 'permission' => 'stocks.view'],
            ['label' => 'Inventory', 'route' => 'inventory.index', 'icon' => 'inventory', 'permission' => 'inventory.view'],
            ['label' => 'Download Reports', 'route' => 'reports.index', 'icon' => 'audit', 'permission' => 'reports.generate'],
            ['label' => 'Export List', 'route' => 'export.index', 'icon' => 'report', 'permission' => 'export.run'],
        ]],
        ['label' => 'Administration', 'items' => [
            ['label' => 'User Management', 'route' => 'users.index', 'icon' => 'user-mgmt', 'permission' => 'users.manage'],
            ['label' => 'Audit Trail', 'route' => 'audit.index', 'icon' => 'audit', 'permission' => 'audit.view'],
            ['label' => 'Backups', 'route' => 'backups.index', 'icon' => 'inventory', 'permission' => 'backups.manage', 'edition' => 'cloud'],
        ]],
        ['label' => 'Help', 'items' => [
            ['label' => 'How it works', 'route' => 'how-it-works', 'icon' => 'task', 'permission' => 'dashboard.view'],
        ]],
    ],

    // Beneficiary rows in the distribution report PDF (DomPDF memory); the Excel workbook lists everyone.
    'report_pdf_max_rows' => 1000,

    // Rows in the damage report PDF table (DomPDF needs ~0.4 MB per row); the Excel export has no cap.
    'damage_pdf_max_rows' => 1000,

    // Excel import limits (php.ini must allow uploads this large: upload_max_filesize 25M, post_max_size 30M, memory_limit 512M).
    'import' => [
        'max_kilobytes' => 25 * 1024,
        'max_rows' => 20000,
    ],
];
