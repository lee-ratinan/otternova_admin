<?php

use CodeIgniter\Router\RouteCollection;

/** @var RouteCollection $routes */
// the pages before sign-in: an under construction page instead while STATUS_LIVE is 0; see App\Filters\LiveFilter
$routes->group('', ['filter' => 'live'], static function ($routes) {
    $routes->get('/', 'Home::index');
    $routes->post('login', 'Home::login');
    $routes->post('verify-otp', 'Home::verifyOtp');
    $routes->post('change-password', 'Home::changePassword');
    $routes->get('forgot-password', 'Home::forgotPassword');
    $routes->post('forgot-password', 'Home::submitForgotPassword');
    $routes->get('reset-password', 'Home::resetPassword');
    $routes->post('reset-password', 'Home::submitResetPassword');
});
$routes->get('logout', 'Home::logout');

$routes->group('admin', ['filter' => 'auth'], static function($routes) {
    // Dashboard
    $routes->get('/', 'Admin::dashboard');
    $routes->get('dashboard', 'Admin::dashboard');
    // Users
    $routes->get('accounts', 'Admin::accounts');
    $routes->post('accounts', 'Admin::accountsList');
    $routes->get('accounts/create', 'Admin::accountsEdit/create');
    $routes->get('accounts/edit/(:any)', 'Admin::accountsEdit/$1');
    $routes->post('accounts/save', 'Admin::accountsEditPost');
    $routes->post('accounts/delete', 'Admin::accountsDelete');
    $routes->get('profile', 'Admin::profile');
    $routes->post('profile/save', 'Admin::profileEditPost');
    $routes->post('profile/password', 'Admin::profilePasswordPost');
    // the sizes the image cropper makes (themes/client/js/image-cropper.js), from v1/staff/image-sizes
    $routes->get('image-sizes', 'Admin::imageSizes');
    $routes->post('image-upload', 'Admin::imageUpload');
    $routes->post('image-delete', 'Admin::imageDelete');
    // Businesses
    $routes->get('businesses', 'Admin::businesses');
    $routes->get('business-types', 'Admin::businessTypes');
    $routes->post('business-types', 'Admin::businessTypesList');
    $routes->get('business-types/create', 'Admin::businessTypesEdit/create');
    $routes->get('business-types/edit/(:segment)', 'Admin::businessTypesEdit/$1');
    $routes->post('business-types/save', 'Admin::businessTypesEditPost');
    // the signed-in staff member's notifications, by public_id; see App\Controllers\Notifications
    $routes->get('notifications', 'Notifications::index');
    $routes->post('notifications/latest', 'Notifications::latest');
    $routes->post('notifications/list', 'Notifications::list');
    $routes->get('notifications/open/(:segment)', 'Notifications::open/$1');
    $routes->post('notifications/read-all', 'Notifications::readAll');
    $routes->post('notifications/delete', 'Notifications::delete');
    $routes->post('notifications/delete-read', 'Notifications::deleteRead');
    // every staff member's public profile, by uid; see App\Controllers\Admin::publicProfiles()
    $routes->get('public-profiles', 'Admin::publicProfiles');
    $routes->get('public-profile/(:segment)', 'Admin::publicProfile/$1');
    // the contact form's messages, by their id; see App\Controllers\Admin::inbox()
    $routes->get('inbox', 'Admin::inbox');
    $routes->post('inbox', 'Admin::inboxList');
    $routes->get('inbox/view/(:num)', 'Admin::inboxView/$1');
    $routes->post('inbox/status', 'Admin::inboxStatus');
    $routes->post('inbox/category', 'Admin::inboxCategory');
    // the website's and the marketplace's traffic, from the tracker; the page's cards load through traffic/data/*; see App\Controllers\Traffic
    $routes->get('traffic', 'Traffic::index');
    $routes->get('traffic/(www|mart)', 'Traffic::show/$1');
    $routes->post('traffic/data/(overview|breakdown|visits|businesses)', 'Traffic::data/$1');
    // every business in the system, by business_slug; see App\Controllers\ClientBusinesses
    $routes->get('clients/businesses', 'ClientBusinesses::businesses');
    $routes->post('clients/businesses', 'ClientBusinesses::businessesList');
    $routes->get('clients/businesses/view/(:segment)', 'ClientBusinesses::businessView/$1');
    // its products and services, by their public_id
    $routes->post('clients/businesses/view/(:segment)/artifacts', 'ClientBusinesses::artifactsList/$1');
    $routes->get('clients/businesses/view/(:segment)/artifacts/(:segment)', 'ClientBusinesses::artifactView/$1/$2');
    // the staff's internal notes on it: any staff member adds one; the API lets only the writer edit it
    $routes->post('clients/businesses/view/(:segment)/notes', 'ClientBusinesses::addNote/$1');
    $routes->post('clients/businesses/notes/edit', 'ClientBusinesses::editNote');
    // Settings Controller
    $routes->get('settings/languages', 'Settings::languages'); // complete
    $routes->get('settings/countries', 'Settings::countries'); // complete
    $routes->get('settings/countries/view/(:alpha)', 'Settings::countriesView/$1');

    // JSON lookups for the pages' scripts; see App\Controllers\ApiList
    $routes->post('api/telephone-format-e164', 'ApiList::telephoneFormatE164');
    $routes->match(['GET', 'POST'], 'api/subdivisions', 'ApiList::subdivisions');
    $routes->match(['GET', 'POST'], 'api/currencies', 'ApiList::currencies');
});

// A staff member's salary history and bank account, on their account page: the Executive Office only (the API checks
// the same); see App\Controllers\StaffSalaries
$routes->group('admin/accounts/salary', ['filter' => ['auth', 'department:EXE']], static function($routes) {
    $routes->post('add', 'StaffSalaries::add');
    $routes->post('edit', 'StaffSalaries::edit');
    $routes->post('pay-account', 'StaffSalaries::payAccount');
});

// Review and moderation of a business, its products and services and their variants: approve, flag, block and unblock
// for the Executive Office and Client Experience (MODERATION_DEPARTMENTS), removing for good for the Executive Office only
// (MODERATION_REMOVE_DEPARTMENTS); the API checks the same. See App\Controllers\ClientBusinesses::moderate()
$routes->group('admin/clients/businesses', ['filter' => ['auth', 'department:EXE,CXD']], static function($routes) {
    $routes->post('moderate', 'ClientBusinesses::moderate');
    $routes->post('report', 'ClientBusinesses::resolveReport'); // a mart visitor's report: new, spam, dismissed or actioned
});
$routes->group('admin/clients/businesses', ['filter' => ['auth', 'department:EXE']], static function($routes) {
    $routes->post('moderate/remove', 'ClientBusinesses::moderateRemove');
});

// The org chart, the staff's reporting lines: the Executive Office and Human Resources only (ORG_CHART_DEPARTMENTS;
// the API checks the same); see App\Controllers\Admin::orgChart()
$routes->group('admin', ['filter' => ['auth', 'department:EXE,HRD']], static function($routes) {
    $routes->get('org-chart', 'Admin::orgChart');
});

// Plans, prices, payment methods, discounts and the businesses' subscriptions: staff of the Executive Office and Finance only (PLAN_DEPARTMENTS; the API checks the same)
$routes->group('admin', ['filter' => ['auth', 'department:EXE,FIN']], static function($routes) {
    // plans are in the URL by plan_code, payment methods by method_code, prices and discounts by public_id
    $routes->get('plans', 'Plans::plans');
    $routes->post('plans', 'Plans::plansList');
    $routes->get('plans/create', 'Plans::plansEdit/create');
    $routes->get('plans/edit/(:segment)', 'Plans::plansEdit/$1');
    $routes->post('plans/save', 'Plans::plansEditPost');
    $routes->get('plan-prices', 'Plans::prices');
    $routes->post('plan-prices', 'Plans::pricesList');
    $routes->get('plan-prices/create', 'Plans::pricesEdit/create');
    $routes->get('plan-prices/view/(:segment)', 'Plans::pricesEdit/$1');
    $routes->post('plan-prices/save', 'Plans::pricesEditPost');
    $routes->post('plan-prices/cancel', 'Plans::pricesCancel');
    $routes->get('payment-methods', 'Plans::paymentMethods');
    $routes->post('payment-methods', 'Plans::paymentMethodsList');
    $routes->get('payment-methods/create', 'Plans::paymentMethodsEdit/create');
    $routes->get('payment-methods/edit/(:segment)', 'Plans::paymentMethodsEdit/$1');
    $routes->post('payment-methods/save', 'Plans::paymentMethodsEditPost');
    $routes->get('discounts', 'Plans::discounts');
    $routes->post('discounts', 'Plans::discountsList');
    $routes->get('discounts/create', 'Plans::discountsEdit/create');
    $routes->get('discounts/edit/(:segment)', 'Plans::discountsEdit/$1');
    $routes->post('discounts/save', 'Plans::discountsEditPost');
    // the businesses' subscriptions, invoices and payments, by public_id; see App\Controllers\ClientBilling
    $routes->get('clients/subscriptions', 'ClientBilling::subscriptions');
    $routes->post('clients/subscriptions', 'ClientBilling::subscriptionsList');
    $routes->get('clients/subscriptions/view/(:segment)', 'ClientBilling::subscriptionView/$1');
    $routes->post('clients/subscriptions/status', 'ClientBilling::setStatus');
    // an invoice or receipt page as the business gets it, by its INV-/RCT- number; ?download=1 saves it
    $routes->get('clients/documents/(invoice|receipt)/(:segment)', 'ClientBilling::document/$1/$2');
    $routes->get('clients/invoices', 'ClientBilling::invoices');
    $routes->post('clients/invoices', 'ClientBilling::invoicesList');
    $routes->get('clients/invoices/view/(:segment)', 'ClientBilling::invoiceView/$1');
    $routes->get('clients/invoices/slip/(:segment)', 'ClientBilling::slip/$1');
    $routes->post('clients/invoices/payment/approve', 'ClientBilling::approvePayment');
    $routes->post('clients/invoices/payment/reject', 'ClientBilling::rejectPayment');
    $routes->get('clients/withholding', 'ClientBilling::withholding');
    $routes->post('clients/withholding/review', 'ClientBilling::reviewWithholding');
    $routes->post('clients/withholding/certificate/accept', 'ClientBilling::acceptCertificate');
    $routes->post('clients/withholding/certificate/reject', 'ClientBilling::rejectCertificate');
    $routes->get('clients/withholding/certificate/(:segment)', 'ClientBilling::certificateFile/$1');
});

// The Terms of Service and Privacy Policy versions and who accepted them: the Executive Office and Client Experience
// (LEGAL_DEPARTMENTS); publishing and cancelling a version: the Executive Office only. The API checks the same.
// A version is in the URL by its public_id; see App\Controllers\LegalDocuments
$routes->group('admin/legal', ['filter' => ['auth', 'department:EXE']], static function($routes) {
    $routes->get('versions/create', 'LegalDocuments::create');
    $routes->post('versions/save', 'LegalDocuments::save');
    $routes->post('versions/cancel', 'LegalDocuments::cancel');
});
$routes->group('admin/legal', ['filter' => ['auth', 'department:EXE,CXD']], static function($routes) {
    $routes->get('versions', 'LegalDocuments::versions');
    $routes->post('versions', 'LegalDocuments::versionsList');
    $routes->get('versions/view/(:segment)', 'LegalDocuments::view/$1');
    $routes->get('acceptances', 'LegalDocuments::acceptances');
    $routes->post('acceptances', 'LegalDocuments::acceptancesList');
});

// The announcements shown at the top of the marketplace's own pages or the Client app: ANNOUNCEMENT_DEPARTMENTS only
// (the API checks the same). An announcement is in the URL by its public_id; see App\Controllers\Announcements
$routes->group('admin/announcements', ['filter' => ['auth', 'department:EXE,CXD']], static function($routes) {
    $routes->get('/', 'Announcements::index');
    $routes->post('/', 'Announcements::list');
    $routes->get('create', 'Announcements::create');
    $routes->get('view/(:segment)', 'Announcements::view/$1');
    $routes->post('save', 'Announcements::save');
    $routes->post('delete', 'Announcements::delete');
});

// Who asked on the website to be notified of something: NOTIFY_ME_DEPARTMENTS only (the API checks the same); see App\Controllers\NotifyMe
$routes->group('admin/notify-me', ['filter' => ['auth', 'department:EXE,CXD']], static function($routes) {
    $routes->get('/', 'NotifyMe::index');
    $routes->post('/', 'NotifyMe::list');
});

// The activity log: staff of the Executive Office and Engineering only (LOG_DEPARTMENTS; the API checks the same)
$routes->group('admin/logs', ['filter' => ['auth', 'department:EXE,ENG']], static function($routes) {
    // ?table=plan_master&id=12&search=PLUS links to one record's history; see App\Controllers\Logs
    $routes->get('activities', 'Logs::activities');
    $routes->post('activities', 'Logs::activitiesList');
});

// The support queue: the tickets the businesses open in otternova_client, by their public_id; SUPPORT_DEPARTMENTS only
// (the API checks the same, and narrows Finance and Engineering to their own tickets); see App\Controllers\Support
$routes->group('admin/support', ['filter' => ['auth', 'department:EXE,CXD,FIN,ENG']], static function($routes) {
    $routes->get('/', 'Support::index');
    $routes->post('/', 'Support::list');
    $routes->get('view/(:segment)', 'Support::ticket/$1');
    $routes->post('(reply|note|status|priority|assign|transfer)', 'Support::act/$1');
});

// The email log: staff of the Executive Office, Client Experience and Engineering only (EMAIL_LOG_DEPARTMENTS; the API checks the same)
$routes->group('admin/logs', ['filter' => ['auth', 'department:EXE,CXD,ENG']], static function($routes) {
    // ?search=ann@example.com links to one address's emails; see App\Controllers\Logs
    $routes->get('emails', 'Logs::emails');
    $routes->post('emails', 'Logs::emailsList');
});

// The apps' error logs, read from the folders in .env (ERROR_LOG_PATH_*): staff of the Executive Office and Engineering only (ERROR_LOG_DEPARTMENTS)
$routes->group('admin/logs/errors', ['filter' => ['auth', 'department:EXE,ENG']], static function($routes) {
    // pick an app, then one of its log-YYYY-MM-DD.log files; ?download=1 saves it; see App\Controllers\ErrorLogs
    $routes->get('/', 'ErrorLogs::sites');
    $routes->get('(api|admin|client|mart)', 'ErrorLogs::files/$1');
    $routes->get('(api|admin|client|mart)/(:segment)', 'ErrorLogs::file/$1/$2');
});

// The ledger: staff of the Executive Office and Finance only (LEDGER_DEPARTMENTS; the API checks the same)
$routes->group('admin/ledger', ['filter' => ['auth', 'department:EXE,FIN']], static function($routes) {
    $routes->get('/', 'Ledger::entries');
    $routes->post('/', 'Ledger::entriesList');
    $routes->get('entries/create', 'Ledger::entriesEdit/create');
    $routes->get('entries/edit/(:segment)', 'Ledger::entriesEdit/$1');
    $routes->post('entries/save', 'Ledger::entriesEditPost');
    $routes->post('entries/receipt-upload', 'Ledger::receiptUpload');
    $routes->post('entries/receipt-delete', 'Ledger::receiptDelete');
    $routes->get('entries/receipt/(:segment)', 'Ledger::receipt/$1');
    // every record is in the URL by its public_id; entities, accounts, categories and counterparties share one set of pages
    $routes->get('(entities|accounts|tax-codes|posting-rules|categories|counterparties)', 'Ledger::records/$1');
    $routes->post('(entities|accounts|tax-codes|posting-rules|categories|counterparties)', 'Ledger::recordsList/$1');
    $routes->get('(entities|accounts|tax-codes|posting-rules|categories|counterparties)/create', 'Ledger::recordsEdit/$1/create');
    $routes->get('(entities|accounts|tax-codes|posting-rules|categories|counterparties)/edit/(:segment)', 'Ledger::recordsEdit/$1/$2');
    $routes->post('(entities|accounts|tax-codes|posting-rules|categories|counterparties)/save', 'Ledger::recordsEditPost/$1');
    $routes->get('reports', 'LedgerReports::index');
    $routes->get('reports/(trial-balance|profit-loss|balance-sheet|general-ledger|vat|wht|revenue-register|expense-register)', 'LedgerReports::report/$1');
    $routes->get('reports/(trial-balance|profit-loss|balance-sheet|general-ledger|vat|wht|revenue-register|expense-register)/csv', 'LedgerReports::csv/$1');
    $routes->get('reports/tax-pack', 'LedgerReports::taxPack');
    $routes->get('periods', 'LedgerReports::periods');
    $routes->post('periods/close', 'LedgerReports::close');
    $routes->post('periods/reopen', 'LedgerReports::reopen');
    $routes->post('posting/sync', 'LedgerReports::syncPosting');
    $routes->get('periods/(:segment)/(PL|PY|BS|TB|GL|VT|WT|RR|ER)', 'LedgerReports::snapshot/$1/$2');
    $routes->get('periods/(:segment)/(PL|PY|BS|TB|GL|VT|WT|RR|ER)/csv', 'LedgerReports::snapshotCsv/$1/$2');
    $routes->get('periods/(:segment)/tax-pack', 'LedgerReports::snapshotTaxPack/$1');
});
