<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Product
    |--------------------------------------------------------------------------
    */

    'name' => 'Skooline',
    'version' => '0.5.0',
    'company' => 'AivraSol',
    'company_url' => 'https://aivrasol.com',
    'support_email' => env('SKOOLINE_SUPPORT_EMAIL', 'info@aivrasol.com'),
    'sales_email' => env('SKOOLINE_SALES_EMAIL', 'sales@aivrasol.com'),
    'currency' => env('SKOOLINE_CURRENCY', 'PKR'),

    /*
    |--------------------------------------------------------------------------
    | School addresses
    |--------------------------------------------------------------------------
    |
    | Each school is served at APP_URL/{slug}, e.g. skooline.com/greenfield.
    | These slugs can't be used because they clash with platform pages.
    |
    */

    'reserved_slugs' => [
        'admin', 'login', 'logout', 'register', 'setup', 'install', 'demo-request', 'up', 'build',
        'storage', 'assets', 'api', 'app', 'www', 'mail', 'support', 'help', 'docs', 'blog',
        'status', 'billing', 'invoice', 'invoices', 'dashboard', 'demo', 'pricing', 'about', 'contact', 'terms', 'privacy',
        'favicon', 'robots', 'skooline', 'aivrasol', 'test', 'staging', 'dev', 'stripe', 'sitemap', 'images', 'fonts',
    ],

    /*
    |--------------------------------------------------------------------------
    | Subscriptions
    |--------------------------------------------------------------------------
    */

    // Days a school keeps access after its subscription end date.
    'grace_days' => (int) env('SKOOLINE_GRACE_DAYS', 7),

    'default_trial_days' => (int) env('SKOOLINE_TRIAL_DAYS', 14),

    // Billing model => [label, cycle length in months (null = never renews)]
    'billing_models' => [
        'monthly' => ['label' => 'Monthly', 'months' => 1],
        'quarterly' => ['label' => 'Quarterly', 'months' => 3],
        'half_yearly' => ['label' => 'Half-yearly', 'months' => 6],
        'yearly' => ['label' => 'Yearly', 'months' => 12],
        'lifetime' => ['label' => 'Lifetime', 'months' => null],
        'per_student' => ['label' => 'Per student / month', 'months' => 1],
    ],

    /*
    |--------------------------------------------------------------------------
    | Modules
    |--------------------------------------------------------------------------
    |
    | Every school feature belongs to a module. Plans switch modules on/off.
    |
    */

    'modules' => [
        'students' => ['label' => 'Students & SIS', 'icon' => 'users', 'description' => 'Profiles, families, guardians, promotions'],
        'admissions' => ['label' => 'Admissions & Enquiries', 'icon' => 'clipboard', 'description' => 'Enquiries, follow-ups, new admissions'],
        'attendance' => ['label' => 'Attendance', 'icon' => 'check-circle', 'description' => 'Students & staff, absence alerts'],
        'fees' => ['label' => 'Fees & Invoices', 'icon' => 'banknotes', 'description' => 'Invoices, late fees, discounts, receipts'],
        'exams' => ['label' => 'Exams & Report Cards', 'icon' => 'academic-cap', 'description' => 'Marks, GPA, positions, report cards'],
        'timetable' => ['label' => 'Timetable', 'icon' => 'calendar', 'description' => 'Class & teacher timetables, substitutions'],
        'homework' => ['label' => 'Homework & Diary', 'icon' => 'book-open', 'description' => 'Daily diary, assignments'],
        'lms' => ['label' => 'LMS & Online Quizzes', 'icon' => 'play', 'description' => 'Study material, online classes, quizzes', 'soon' => true],
        'communication' => ['label' => 'Messages & Notices', 'icon' => 'chat', 'description' => 'Notices, circulars, parent–teacher messages'],
        'hr_payroll' => ['label' => 'HR & Payroll', 'icon' => 'briefcase', 'description' => 'Salaries and payslips', 'soon' => true],
        'accounts' => ['label' => 'Accounts', 'icon' => 'calculator', 'description' => 'Ledgers and profit & loss', 'soon' => true],
        'library' => ['label' => 'Library', 'icon' => 'library', 'description' => 'Catalog, issue/return, fines', 'soon' => true],
        'transport' => ['label' => 'Transport', 'icon' => 'truck', 'description' => 'Routes, vehicles, transport fees', 'soon' => true],
        'hostel' => ['label' => 'Hostel', 'icon' => 'home', 'description' => 'Rooms, allotment, mess', 'soon' => true],
        'inventory' => ['label' => 'Inventory', 'icon' => 'cube', 'description' => 'Stock, assets, uniform & book sales', 'soon' => true],
        'certificates' => ['label' => 'ID Cards & Certificates', 'icon' => 'identification', 'description' => 'Leaving, character and ID cards'],
        'reports' => ['label' => 'Reports & Analytics', 'icon' => 'chart', 'description' => 'Dashboards and exportable reports'],
        'multi_branch' => ['label' => 'Multi-branch', 'icon' => 'building', 'description' => 'Several campuses under one school', 'soon' => true],
        'mobile_apps' => ['label' => 'Mobile Access', 'icon' => 'phone', 'description' => 'Teacher & parent portal on phones'],
        'ai' => ['label' => 'AI Assistant', 'icon' => 'sparkles', 'description' => 'Answers questions about your school, helps set it up'],
    ],

];
