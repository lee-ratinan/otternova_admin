<?php
/**
 * One business's business_master details and everything under it, in tabs: its staff, its stores, and its products
 * and services; see App\Controllers\ClientBusinesses::businessView()
 * @var array $business       From LINK_INTERNAL_API v1/staff/businesses/business; tax_id is null for staff outside the
 *                            Executive Office and Finance
 * @var array $staff          {rows, error}: rows from v1/staff/businesses/staff
 * @var array $stores         {rows, error}: rows from v1/staff/businesses/stores
 * @var array $history        {rows, error}: rows from v1/staff/businesses/moderation, newest first
 * @var array $reports        {rows, error}: rows from v1/staff/businesses/reports, the mart visitors' reports, newest first
 * @var array $notes          {rows, error}: rows from v1/staff/businesses/notes, the staff's internal notes, newest first;
 *                            is_mine on the ones the signed-in staff member wrote, the only ones they may edit
 * @var array $artifactConfig Table Builder configuration of the products and services
 */

use App\Controllers\ClientBilling as B;
use App\Controllers\ClientBusinesses as CB;

$this->extend('_layout');
helper(['list', 'auth', 'table']);
$b        = $business;
$currency = (string) ($b['currency_code'] ?? '');
$none     = '<span class="text-muted">&mdash;</span>';
$text     = static fn (mixed $v): string => null === $v || '' === (string) $v ? $none : esc((string) $v);
$long     = static fn (mixed $v): string => null === $v || '' === (string) $v ? $none : nl2br(esc((string) $v));
$enum     = static fn (array $map, mixed $v): string => null === $v || '' === (string) $v ? $none : esc($map[(string) $v] ?? (string) $v);
$amount   = static fn (mixed $v, mixed $unit): string => 'P' === $unit ? esc(rtrim(rtrim((string) $v, '0'), '.') . '%') : esc(B::money($currency, $v));
$notice   = static function (mixed $unit, mixed $value, mixed $time) use ($none): string {
    if (null === $value) {
        return $none;
    }
    return 'D' === $unit
        ? esc((int) $value . ' day(s) before, by ' . substr((string) $time, 0, 5))
        : esc((int) $value . ' minute(s) before the start');
};
$countries    = listSupportedCountries();
$country      = (string) ($b['country_code'] ?? '');
$subdivisions = listSupportedSubdivisions($country);
$languages    = listLanguages();
$audience     = [
    'lgbt_audience'     => ['FNDLY' => 'LGBT-friendly', 'LGBT' => 'LGBT only', 'GAY' => 'Gay only', 'LES' => 'Lesbian only', 'GEN' => 'General public'],
    'naturist_audience' => ['OPT' => 'Clothing-optional', 'NUD' => 'Nudity required in some areas', 'NAT' => 'Naturist only', 'GEN' => 'General public'],
    'age_restricted'    => ['Y' => 'Adults only', 'N' => 'General public'],
];
$periods  = ['W' => 'Weekly', 'S' => 'Semi-monthly', 'M' => 'Monthly'];
$datePart = ['N' => 'None', 'Y' => 'Year', 'M' => 'Year and month', 'D' => 'Year, month and day'];
$reset    = ['N' => 'Never', 'Y' => 'Yearly', 'M' => 'Monthly', 'D' => 'Daily'];

$address = array_filter([
    $b['contact_address_line_1'] ?? null,
    $b['contact_address_line_2'] ?? null,
    trim(($b['contact_city'] ?? '') . ' ' . ($b['contact_postal_code'] ?? '')),
    $subdivisions[$b['contact_subdivision_code'] ?? ''] ?? ($b['contact_subdivision_code'] ?? null),
], static fn ($line): bool => null !== $line && '' !== trim((string) $line));

// the subscription page is for the Executive Office and Finance only; see App\Filters\DepartmentFilter
$subscriptionStatus = $b['subscription_status'] ?? CB::NO_SUBSCRIPTION;
$subscription       = B::badge(CB::subscriptionStatuses(), $subscriptionStatus)
    . (empty($b['plan_code']) ? '' : ' <span class="text-secondary">· ' . esc((string) $b['plan_code']) . '</span>');
if (! empty($b['subscription_public_id']) && inDepartment(PLAN_DEPARTMENTS)) {
    $subscription .= ' <a class="ms-2" href="' . esc(base_url('admin/clients/subscriptions/view/' . $b['subscription_public_id']), 'attr') . '">View subscription <i class="bi bi-arrow-right"></i></a>';
}
$website = empty($b['contact_website']) ? $none
    : '<a href="' . esc((string) $b['contact_website'], 'attr') . '" target="_blank" rel="noopener noreferrer">' . esc((string) $b['contact_website']) . '</a>';
$email = empty($b['contact_email_address']) ? $none
    : '<a href="mailto:' . esc((string) $b['contact_email_address'], 'attr') . '">' . esc((string) $b['contact_email_address']) . '</a>';
$ratingCount = (int) ($b['rating_count'] ?? 0);

$sections = [
    'Business' => [
        'Business Name'   => $text($b['business_name'] ?? null),
        'Business URL Name' => '<code>' . esc((string) ($b['business_slug'] ?? '')) . '</code>',
        'Business Type'   => $text($b['type_code'] ?? null),
        'Description'     => $long($b['business_description'] ?? null),
        'Mood and Tone'   => $long($b['business_mood_and_tone'] ?? null),
        'LGBT Audience'   => $enum($audience['lgbt_audience'], $b['lgbt_audience'] ?? null),
        'Naturist Audience' => $enum($audience['naturist_audience'], $b['naturist_audience'] ?? null),
        'Age Restriction' => $enum($audience['age_restricted'], $b['age_restricted'] ?? null),
    ],
    'Status' => [
        'Marketplace'  => B::badge(CB::OPEN_STATUSES, $b['is_business_open'] ?? null),
        'Subscription' => $subscription,
        'Withholding'  => B::badge(B::WHT_STATUSES, $b['wht_status'] ?? null)
            . (empty($b['wht_rule_code']) ? '' : ' <span class="text-secondary">· ' . esc((string) $b['wht_rule_code']) . '</span>'),
        'Withholding Reviewed' => empty($b['wht_reviewed_at']) ? $none
            : B::time($b['wht_reviewed_at']) . (empty($b['wht_reviewed_by_name']) ? '' : ' <span class="text-secondary">by ' . esc((string) $b['wht_reviewed_by_name']) . '</span>'),
        'Rating'       => 0 === $ratingCount ? '<span class="text-secondary">No ratings yet</span>'
            : esc(number_format((float) ($b['rating_average'] ?? 0), 2) . ' / 5 from ' . $ratingCount . ' rating(s)'),
    ],
    'Contact' => [
        'Contact Person' => $text($b['contact_person_name'] ?? null),
        'Email Address'  => $email,
        'Phone Number'   => $text($b['contact_phone_number'] ?? null),
        'Website'        => $website,
        'Address'        => [] === $address ? $none : implode('<br>', array_map(static fn ($line): string => esc((string) $line), $address)),
    ],
    'Country & Tax' => [
        'Country'         => '<span class="fi fi-' . esc(strtolower($country), 'attr') . ' me-1"></span>' . esc($countries[$country] ?? $country),
        'Currency'        => esc($currency . ' - ' . mapCurrencyCode($currency)),
        'Legal Name'      => $text($b['legal_name'] ?? null),
        'Tax ID'          => inDepartment(PLAN_DEPARTMENTS) ? $text($b['tax_id'] ?? null)
            : '<span class="text-secondary">Shown to the Executive Office and Finance only</span>',
        'Tax Branch Code' => $text($b['tax_branch_code'] ?? null),
    ],
    'Tips & Charges' => [
        'Tipping'        => $enum(['D' => 'Disabled', 'OFF' => 'Off-system', 'O' => 'Optional at checkout', 'M' => 'Required at checkout'], $b['tip_policy'] ?? null),
        'Tip'            => 'D' === ($b['tip_policy'] ?? 'D') ? $none
            : $amount($b['tip_value'] ?? null, $b['tip_unit'] ?? null) . ' <span class="text-secondary">· ' . esc('M' === ($b['tip_value_kind'] ?? '') ? 'minimum' : 'suggested') . '</span>',
        'Service Charge' => $amount($b['service_charge_value'] ?? null, $b['service_charge_unit'] ?? null) . ' <span class="text-secondary">· on services</span>',
        'Commission'     => 'A' === ($b['commission_status'] ?? 'I')
            ? esc(($periods[$b['commission_period'] ?? ''] ?? '') . ', above ' . B::money($currency, $b['commission_threshold'] ?? null))
            : '<span class="text-secondary">Inactive</span>',
    ],
    'Booking & Cancellation' => [
        'Book Up To'         => esc((int) ($b['booking_horizon_days'] ?? 0) . ' day(s) ahead'),
        'Booking Notice'     => $notice($b['booking_notice_unit'] ?? null, $b['booking_notice_value'] ?? null, $b['booking_notice_time'] ?? null),
        'Free Cancellation'  => $notice($b['cancel_notice_unit'] ?? null, $b['cancel_notice_value'] ?? null, $b['cancel_notice_time'] ?? null),
        'Late Cancellation'  => 'Y' === ($b['late_cancel_allowed'] ?? 'Y')
            ? 'Allowed, with a fee of ' . $amount($b['late_cancel_fee_value'] ?? null, $b['late_cancel_fee_unit'] ?? null)
            : 'Not allowed online: contact the business',
        'No-Show Fee'        => $amount($b['no_show_fee_value'] ?? null, $b['no_show_fee_unit'] ?? null),
    ],
    'Order Numbers' => [
        'Prefix'      => '' === (string) ($b['order_prefix'] ?? '') ? $none : '<code>' . esc((string) $b['order_prefix']) . '</code>',
        'Date Part'   => $enum($datePart, $b['order_date_part'] ?? null),
        'Starts Again' => $enum($reset, $b['order_reset'] ?? null),
        'Digits'      => $text($b['order_digits'] ?? null),
    ],
    'Record' => [
        'Created' => B::time($b['created_at'] ?? null),
        'Updated' => B::time($b['updated_at'] ?? null),
    ],
];
$translations = (array) ($b['translations'] ?? []);
if ([] !== $translations) {
    $names = [];
    foreach ($translations as $language => $name) {
        $names[$languages[$language] ?? $language] = esc((string) $name);
    }
    $sections['Business'] = array_slice($sections['Business'], 0, 1, true) + ['Other Names' => implode('<br>', array_map(
        static fn (string $language, string $name): string => $name . ' <span class="text-secondary">· ' . esc($language) . '</span>', array_keys($names), $names))]
        + array_slice($sections['Business'], 1, null, true);
}
?>
<?php
$staffRows   = (array) ($staff['rows'] ?? []);
$historyRows = (array) ($history['rows'] ?? []);
$reportRows  = (array) ($reports['rows'] ?? []);
$noteRows    = (array) ($notes['rows'] ?? []);
$openReports = count(array_filter($reportRows, static fn (array $r): bool => 'N' === ($r['report_status'] ?? '')));
$canResolve  = inDepartment(MODERATION_DEPARTMENTS);
$slugOf      = (string) ($b['business_slug'] ?? '');
$reviewOf    = (string) ($b['review_status'] ?? 'U');
$moderatedAs = (string) ($b['moderation_status'] ?? 'N');
// what the business was last told about itself: its last flag, block or removal
$notice = null;
foreach ($historyRows as $event) {
    if ('B' === ($event['subject_type'] ?? '') && in_array($event['event_action'] ?? '', ['FL', 'BL', 'RM'], true)) {
        $notice = $event;
        break;
    }
}
$artifactUrl = static fn (string $publicId): string => base_url('admin/clients/businesses/view/' . rawurlencode($slugOf) . '/artifacts/' . rawurlencode($publicId));
$storeRows = (array) ($stores['rows'] ?? []);
$days      = [0 => 'Sunday', 1 => 'Monday', 2 => 'Tuesday', 3 => 'Wednesday', 4 => 'Thursday', 5 => 'Friday', 6 => 'Saturday'];
$names     = static fn (array $list): string => [] === $list ? '<span class="text-muted">&mdash;</span>' : implode('<br>', array_map(static fn ($n): string => esc((string) $n), $list));
$loadError = static fn (?string $error): string => null === $error ? ''
    : '<div class="alert alert-warning mb-0"><i class="bi bi-exclamation-triangle me-1"></i>' . esc($error) . '</div>';
$tabs = [
    'overview' => ['Overview', 'bi-info-circle', null],
    'staff'    => ['Staff', 'bi-people', count($staffRows)],
    'stores'   => ['Stores', 'bi-shop', count($storeRows)],
    'products' => ['Products & Services', 'bi-box-seam', null],
    'history'  => ['Moderation History', 'bi-clock-history', count($historyRows)],
    'reports'  => ['Reports', 'bi-flag', $openReports],
    'notes'    => ['Internal Notes', 'bi-journal-text', count($noteRows)],
];
?>
<?= $this->section('content') ?>
    <section class="section">
        <ul class="nav nav-tabs mb-4" id="businessTabs" role="tablist">
            <?php foreach ($tabs as $id => [$label, $icon, $count]): ?>
                <li class="nav-item" role="presentation">
                    <button class="nav-link<?= 'overview' === $id ? ' active' : '' ?>" id="tab-<?= $id ?>" data-bs-toggle="tab" data-bs-target="#pane-<?= $id ?>"
                            data-tab="<?= $id ?>" type="button" role="tab" aria-controls="pane-<?= $id ?>" aria-selected="<?= 'overview' === $id ? 'true' : 'false' ?>">
                        <i class="bi <?= $icon ?> me-1"></i><?= esc($label) ?>
                        <?php if (null !== $count): ?><span class="badge bg-light text-dark border ms-1"><?= $count ?></span><?php endif ?>
                    </button>
                </li>
            <?php endforeach ?>
        </ul>

        <div class="tab-content">
            <div class="tab-pane fade show active" id="pane-overview" role="tabpanel" aria-labelledby="tab-overview">
                <div class="row g-4">
                    <div class="col-12">
                        <div class="card<?= 'N' === $moderatedAs ? '' : ' border-danger' ?>">
                            <div class="card-header">
                                <h5 class="card-title">Review &amp; Moderation</h5>
                            </div>
                            <div class="card-body">
                                <div class="row mb-3">
                                    <div class="col-sm-2 text-sm-end text-secondary">Review</div>
                                    <div class="col-sm-10"><?= B::badge(CB::REVIEW_STATUSES, $reviewOf) ?></div>
                                </div>
                                <div class="row mb-3">
                                    <div class="col-sm-2 text-sm-end text-secondary">Moderation</div>
                                    <div class="col-sm-10"><?= B::badge(CB::MODERATION_STATUSES, $moderatedAs) ?></div>
                                </div>
                                <?php if (null !== $notice): ?>
                                    <div class="row mb-3">
                                        <div class="col-sm-2 text-sm-end text-secondary">Told the Business</div>
                                        <div class="col-sm-10">
                                            <?= B::badge(CB::MODERATION_ACTIONS, $notice['event_action']) ?>
                                            <span class="text-secondary ms-1"><?= esc(CB::MODERATION_REASONS[$notice['reason_code'] ?? ''] ?? (string) ($notice['reason_code'] ?? '')) ?> · <?= B::time($notice['created_at'] ?? null) ?></span>
                                            <div class="mt-1"><?= $long($notice['client_message'] ?? null) ?></div>
                                        </div>
                                    </div>
                                <?php endif ?>
                                <div class="row">
                                    <div class="col-sm-10 offset-sm-2">
                                        <?= CB::moderationButtons('business', '', 'this business', $reviewOf, $moderatedAs) ?>
                                        <a class="btn btn-link px-0" href="#history" data-show-tab="history">See the history <i class="bi bi-arrow-right"></i></a>
                                        <?php if ($openReports > 0): ?>
                                            <a class="btn btn-link text-warning px-0 ms-3" href="#reports" data-show-tab="reports"><i class="bi bi-flag me-1"></i><?= $openReports ?> open report<?= 1 === $openReports ? '' : 's' ?></a>
                                        <?php endif ?>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                    <?php foreach ($sections as $title => $rows): ?>
                        <div class="col-12 col-xl-6">
                            <div class="card h-100">
                                <div class="card-header">
                                    <h5 class="card-title"><?= esc($title) ?></h5>
                                </div>
                                <div class="card-body">
                                    <?php foreach ($rows as $label => $html): ?>
                                        <div class="row mb-3">
                                            <div class="col-sm-4 text-sm-end text-secondary"><?= esc($label) ?></div>
                                            <div class="col-sm-8"><?= $html ?></div>
                                        </div>
                                    <?php endforeach ?>
                                </div>
                            </div>
                        </div>
                    <?php endforeach ?>
                </div>
            </div>

            <div class="tab-pane fade" id="pane-staff" role="tabpanel" aria-labelledby="tab-staff">
                <div class="card">
                    <div class="card-header">
                        <h5 class="card-title">Staff</h5>
                        <p class="text-secondary mb-0">Everyone ever linked to the business, with the stores they work in now and the services they give</p>
                    </div>
                    <div class="card-body">
                        <?= $loadError($staff['error'] ?? null) ?>
                        <?php if (null === ($staff['error'] ?? null) && [] === $staffRows): ?>
                            <p class="text-secondary mb-0">No one is linked to this business.</p>
                        <?php elseif ([] !== $staffRows): ?>
                            <div class="table-responsive">
                                <table class="table table-hover align-middle">
                                    <thead>
                                    <tr>
                                        <th>Name</th><th>Role</th><th>Status</th><th>Account</th><th>Started</th><th>Left</th><th>Stores</th><th>Services</th>
                                    </tr>
                                    </thead>
                                    <tbody>
                                    <?php foreach ($staffRows as $person): ?>
                                        <tr>
                                            <td>
                                                <div class="fw-semibold"><?= esc((string) ($person['full_name'] ?? '')) ?></div>
                                                <?php if (! empty($person['email_address'])): ?>
                                                    <a class="small" href="mailto:<?= esc((string) $person['email_address'], 'attr') ?>"><?= esc((string) $person['email_address']) ?></a>
                                                <?php endif ?>
                                            </td>
                                            <td><?= B::badge(CB::STAFF_ROLES, $person['client_role'] ?? null) ?></td>
                                            <td><?= B::badge(CB::STAFF_STATUSES, $person['client_status'] ?? null) ?></td>
                                            <td><?= B::badge(CB::ACCOUNT_STATUSES, $person['account_status'] ?? null) ?></td>
                                            <td><?= $text($person['start_date'] ?? null) ?></td>
                                            <td><?= $text($person['termination_date'] ?? null) ?></td>
                                            <td><?= $names((array) ($person['stores'] ?? [])) ?></td>
                                            <td><?= $names((array) ($person['services'] ?? [])) ?></td>
                                        </tr>
                                    <?php endforeach ?>
                                    </tbody>
                                </table>
                            </div>
                        <?php endif ?>
                    </div>
                </div>
            </div>

            <div class="tab-pane fade" id="pane-stores" role="tabpanel" aria-labelledby="tab-stores">
                <?= $loadError($stores['error'] ?? null) ?>
                <?php if (null === ($stores['error'] ?? null) && [] === $storeRows): ?>
                    <div class="card"><div class="card-body"><p class="text-secondary mb-0">The business has no stores.</p></div></div>
                <?php endif ?>
                <div class="row g-4">
                    <?php foreach ($storeRows as $store):
                        $storeAddress = array_filter([
                            $store['store_address_line_1'] ?? null,
                            $store['store_address_line_2'] ?? null,
                            trim(($store['store_city'] ?? '') . ' ' . ($store['store_postal_code'] ?? '')),
                            $subdivisions[$store['store_subdivision_code'] ?? ''] ?? ($store['store_subdivision_code'] ?? null),
                        ], static fn ($line): bool => null !== $line && '' !== trim((string) $line));
                        $hours = [];
                        foreach ((array) ($store['weekly_hours'] ?? []) as $slot) {
                            $hours[(int) $slot['day_of_week']][] = esc($slot['open_time'] . '–' . $slot['close_time']);
                        }
                        ?>
                        <div class="col-12 col-xl-6">
                            <div class="card h-100">
                                <div class="card-header">
                                    <h5 class="card-title mb-0">
                                        <?= esc((string) ($store['store_name'] ?? '')) ?>
                                        <span class="badge <?= 'O' === ($store['store_type'] ?? '') ? 'bg-info text-dark' : 'bg-light text-dark border' ?> ms-1"><?= 'O' === ($store['store_type'] ?? '') ? 'Online' : 'Physical' ?></span>
                                    </h5>
                                </div>
                                <div class="card-body">
                                    <div class="row mb-3">
                                        <div class="col-sm-4 text-sm-end text-secondary">Timezone</div>
                                        <div class="col-sm-8"><?= $text($store['store_timezone'] ?? null) ?></div>
                                    </div>
                                    <div class="row mb-3">
                                        <div class="col-sm-4 text-sm-end text-secondary">Phone Number</div>
                                        <div class="col-sm-8"><?= $text($store['store_phone_number'] ?? null) ?></div>
                                    </div>
                                    <div class="row mb-3">
                                        <div class="col-sm-4 text-sm-end text-secondary">Address</div>
                                        <div class="col-sm-8"><?= [] === $storeAddress ? $none : implode('<br>', array_map(static fn ($line): string => esc((string) $line), $storeAddress)) ?></div>
                                    </div>
                                    <?php if (! empty($store['google_maps_url'])): ?>
                                        <div class="row mb-3">
                                            <div class="col-sm-4 text-sm-end text-secondary">Map</div>
                                            <div class="col-sm-8"><a href="<?= esc((string) $store['google_maps_url'], 'attr') ?>" target="_blank" rel="noopener noreferrer">Google Maps <i class="bi bi-box-arrow-up-right"></i></a></div>
                                        </div>
                                    <?php endif ?>
                                    <div class="row mb-3">
                                        <div class="col-sm-4 text-sm-end text-secondary">Weekly Hours</div>
                                        <div class="col-sm-8">
                                            <?php if ([] === $hours): ?>
                                                <?= $none ?>
                                            <?php else: ?>
                                                <?php foreach ($days as $day => $dayName): ?>
                                                    <div><span class="text-secondary d-inline-block" style="min-width: 7rem"><?= $dayName ?></span><?= isset($hours[$day]) ? implode(', ', $hours[$day]) : '<span class="text-muted">Closed</span>' ?></div>
                                                <?php endforeach ?>
                                            <?php endif ?>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    <?php endforeach ?>
                </div>
            </div>

            <div class="tab-pane fade" id="pane-products" role="tabpanel" aria-labelledby="tab-products">
                <?= lb_render($artifactConfig) ?>
            </div>

            <div class="tab-pane fade" id="pane-history" role="tabpanel" aria-labelledby="tab-history">
                <div class="card">
                    <div class="card-header">
                        <h5 class="card-title">Moderation History</h5>
                        <p class="text-secondary mb-0">Every review and moderation of the business and its items, and every change the business made to what was flagged, newest first</p>
                    </div>
                    <div class="card-body">
                        <?= $loadError($history['error'] ?? null) ?>
                        <?php if (null === ($history['error'] ?? null) && [] === $historyRows): ?>
                            <p class="text-secondary mb-0">Nothing has been reviewed yet.</p>
                        <?php elseif ([] !== $historyRows): ?>
                            <div class="table-responsive">
                                <table class="table table-hover align-middle">
                                    <thead>
                                    <tr><th>When</th><th>What</th><th>Action</th><th>Reason</th><th>Message to the Business</th><th>Internal Note</th><th>By</th></tr>
                                    </thead>
                                    <tbody>
                                    <?php foreach ($historyRows as $event):
                                        $what = match ($event['subject_type'] ?? '') {
                                            'A'     => '<a href="' . esc($artifactUrl((string) $event['artifact_public_id']), 'attr') . '">' . esc((string) ($event['artifact_name'] ?? '')) . '</a>',
                                            'V'     => '<a href="' . esc($artifactUrl((string) $event['artifact_public_id']), 'attr') . '">' . esc((string) ($event['artifact_name'] ?? '')) . '</a>'
                                                . ' <span class="text-secondary">· variant ' . esc((string) ($event['variant_sku'] ?? $event['variant_public_id'] ?? '')) . '</span>',
                                            default => '<span class="text-secondary">The business</span>',
                                        };
                                        ?>
                                        <tr>
                                            <td class="text-nowrap"><?= B::time($event['created_at'] ?? null) ?></td>
                                            <td><?= $what ?></td>
                                            <td><?= B::badge(CB::MODERATION_ACTIONS, $event['event_action'] ?? null) ?></td>
                                            <td><?= empty($event['reason_code']) ? $none : esc(CB::MODERATION_REASONS[$event['reason_code']] ?? (string) $event['reason_code']) ?></td>
                                            <td><?= $long($event['client_message'] ?? null) ?></td>
                                            <td><?= $long($event['internal_note'] ?? null) ?></td>
                                            <td>
                                                <?= $text($event['created_by_name'] ?? null) ?>
                                                <?php if ('C' === ($event['created_by_type'] ?? null)): ?><span class="badge bg-light text-dark border ms-1">Business</span><?php endif ?>
                                            </td>
                                        </tr>
                                    <?php endforeach ?>
                                    </tbody>
                                </table>
                            </div>
                        <?php endif ?>
                    </div>
                </div>
            </div>

            <div class="tab-pane fade" id="pane-reports" role="tabpanel" aria-labelledby="tab-reports">
                <div class="card">
                    <div class="card-header">
                        <h5 class="card-title">Reports from Visitors</h5>
                        <p class="text-secondary mb-0">What visitors to the marketplace reported about the business or its items, newest first. The business is never told.
                            Reports about who the business declared it welcomes (LGBTQ+, naturist, adults only) are filtered as spam, except child-safety ones.
                            Act on a report with the moderation buttons, then mark it here.</p>
                    </div>
                    <div class="card-body">
                        <?= $loadError($reports['error'] ?? null) ?>
                        <?php if (null === ($reports['error'] ?? null) && [] === $reportRows): ?>
                            <p class="text-secondary mb-0">No one has reported this business.</p>
                        <?php elseif ([] !== $reportRows): ?>
                            <div class="table-responsive">
                                <table class="table table-hover align-middle" id="reportsTable">
                                    <thead>
                                    <tr><th>When</th><th>About</th><th>Reason</th><th>Details</th><th>Reporter</th><th>Status</th><th>Reviewed</th><?php if ($canResolve): ?><th></th><?php endif ?></tr>
                                    </thead>
                                    <tbody>
                                    <?php foreach ($reportRows as $report):
                                        $status = (string) ($report['report_status'] ?? 'N');
                                        ?>
                                        <tr data-report="<?= esc((string) $report['public_id'], 'attr') ?>"<?= 'CHILD_SAFETY' === ($report['reason_code'] ?? '') && 'N' === $status ? ' class="table-danger"' : '' ?>>
                                            <td class="text-nowrap"><?= B::time($report['created_at'] ?? null) ?></td>
                                            <td><?= empty($report['artifact_public_id'])
                                                    ? '<span class="text-secondary">The business</span>'
                                                    : '<a href="' . esc($artifactUrl((string) $report['artifact_public_id']), 'attr') . '">' . esc((string) ($report['artifact_name'] ?? '')) . '</a>' ?></td>
                                            <td><?= $enum(CB::REPORT_REASONS, $report['reason_code'] ?? null) ?></td>
                                            <td style="max-width: 28rem;"><?= $long($report['details'] ?? null) ?></td>
                                            <td>
                                                <?= $text($report['reporter_email'] ?? null) ?>
                                                <div class="small text-secondary" title="Reports with the same sender came from one address">Sender <?= esc((string) ($report['sender_key'] ?? '')) ?> · <?= esc((string) ($report['locale'] ?? '')) ?></div>
                                            </td>
                                            <td>
                                                <?= B::badge(CB::REPORT_STATUSES, $status) ?>
                                                <?php if (! empty($report['filter_reason'])): ?>
                                                    <div class="small text-secondary"><?= esc(CB::REPORT_FILTERS[$report['filter_reason']] ?? (string) $report['filter_reason']) ?></div>
                                                <?php endif ?>
                                            </td>
                                            <td>
                                                <?php if (! empty($report['reviewed_at'])): ?>
                                                    <?= $text($report['reviewed_by_name'] ?? null) ?>
                                                    <div class="small text-secondary"><?= B::time($report['reviewed_at']) ?></div>
                                                    <?php if (! empty($report['staff_note'])): ?><div class="small"><?= $long($report['staff_note']) ?></div><?php endif ?>
                                                <?php else: ?>
                                                    <?= $none ?>
                                                <?php endif ?>
                                            </td>
                                            <?php if ($canResolve): ?>
                                                <td class="text-nowrap">
                                                    <?php foreach (['A' => ['Actioned', 'btn-outline-success', 'bi-check2-circle'], 'D' => ['Dismiss', 'btn-outline-secondary', 'bi-x-circle'],
                                                                       'S' => ['Spam', 'btn-outline-dark', 'bi-trash3'], 'N' => ['Reopen', 'btn-outline-warning', 'bi-arrow-counterclockwise']] as $to => [$label, $class, $icon]):
                                                        if ($to === $status) {
                                                            continue;
                                                        } ?>
                                                        <button type="button" class="btn btn-sm <?= $class ?> me-1 mb-1" data-report-resolve="<?= $to ?>"
                                                                data-public-id="<?= esc((string) $report['public_id'], 'attr') ?>" data-label="<?= esc($label, 'attr') ?>"><i class="bi <?= $icon ?> me-1"></i><?= $label ?></button>
                                                    <?php endforeach ?>
                                                </td>
                                            <?php endif ?>
                                        </tr>
                                    <?php endforeach ?>
                                    </tbody>
                                </table>
                            </div>
                        <?php endif ?>
                    </div>
                </div>
            </div>

            <div class="tab-pane fade" id="pane-notes" role="tabpanel" aria-labelledby="tab-notes">
                <div class="card">
                    <div class="card-header">
                        <h5 class="card-title">Internal Notes</h5>
                        <p class="text-secondary mb-0">Notes for the Otternova staff, newest first. Every staff member who can see this business reads them; the business never does.
                            Only the staff member who wrote a note can edit it.</p>
                    </div>
                    <div class="card-body">
                        <form id="noteAddForm" class="mb-4" novalidate>
                            <?= csrf_field() ?>
                            <div class="alert alert-danger d-none" data-note-error role="alert"></div>
                            <label class="form-label" for="noteMessage">Add a note</label>
                            <textarea class="form-control" id="noteMessage" name="message" rows="3" maxlength="5000" required placeholder="What the next staff member should know about this business"></textarea>
                            <div class="invalid-feedback" data-error="message"></div>
                            <button type="submit" class="btn btn-primary mt-2"><i class="bi bi-plus-lg me-1"></i>Add Note</button>
                        </form>
                        <?= $loadError($notes['error'] ?? null) ?>
                        <?php if (null === ($notes['error'] ?? null) && [] === $noteRows): ?>
                            <p class="text-secondary mb-0">No notes yet.</p>
                        <?php endif ?>
                        <div class="list-group" id="noteList">
                            <?php foreach ($noteRows as $note):
                                $noteId = (string) ($note['public_id'] ?? '');
                                ?>
                                <div class="list-group-item" data-note="<?= esc($noteId, 'attr') ?>">
                                    <div class="d-flex justify-content-between align-items-start">
                                        <div class="small text-secondary">
                                            <strong class="text-body"><?= $text($note['created_by_name'] ?? null) ?></strong> · <?= B::time($note['created_at'] ?? null) ?>
                                            <?php if (! empty($note['updated_at'])): ?>
                                                · <span title="Edited by <?= esc((string) ($note['updated_by_name'] ?? ''), 'attr') ?>">edited <?= B::time($note['updated_at']) ?></span>
                                            <?php endif ?>
                                        </div>
                                        <?php if (! empty($note['is_mine'])): ?>
                                            <button type="button" class="btn btn-sm btn-outline-secondary" data-note-edit="<?= esc($noteId, 'attr') ?>"><i class="bi bi-pencil me-1"></i>Edit</button>
                                        <?php endif ?>
                                    </div>
                                    <div class="mt-2" data-note-body><?= $long($note['note_message'] ?? null) ?></div>
                                    <?php if (! empty($note['is_mine'])): ?>
                                        <form class="d-none mt-2" data-note-form novalidate>
                                            <?= csrf_field() ?>
                                            <input type="hidden" name="public_id" value="<?= esc($noteId, 'attr') ?>">
                                            <div class="alert alert-danger d-none" data-note-error role="alert"></div>
                                            <textarea class="form-control" name="message" rows="3" maxlength="5000" required><?= esc((string) ($note['note_message'] ?? '')) ?></textarea>
                                            <div class="invalid-feedback" data-error="message"></div>
                                            <div class="mt-2">
                                                <button type="submit" class="btn btn-sm btn-primary">Save</button>
                                                <button type="button" class="btn btn-sm btn-light" data-note-cancel>Cancel</button>
                                            </div>
                                        </form>
                                    <?php endif ?>
                                </div>
                            <?php endforeach ?>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </section>

<?php if ($canResolve): ?>
<div class="modal fade" id="reportModal" tabindex="-1" aria-labelledby="reportModalTitle" aria-hidden="true">
    <div class="modal-dialog">
        <form class="modal-content" id="reportForm" novalidate>
            <?= csrf_field() ?>
            <input type="hidden" name="public_id" value="">
            <input type="hidden" name="report_status" value="">
            <div class="modal-header">
                <h5 class="modal-title" id="reportModalTitle">Mark the report</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <div class="alert alert-danger d-none" id="reportError" role="alert"></div>
                <label class="form-label" for="reportNote">Note for the staff <span class="text-secondary">(optional)</span></label>
                <textarea class="form-control" id="reportNote" name="staff_note" rows="3" maxlength="2000" placeholder="What was done, or why nothing was"></textarea>
                <div class="invalid-feedback" data-error="staff_note"></div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-primary" id="reportSubmit">Save</button>
            </div>
        </form>
    </div>
</div>
<script>
    document.addEventListener('DOMContentLoaded', function () { // jQuery and Bootstrap load after the content
        const url      = <?= json_encode(base_url('admin/clients/businesses/report')) ?>;
        const modal    = bootstrap.Modal.getOrCreateInstance(document.getElementById('reportModal'));
        const form     = document.getElementById('reportForm');
        const submit   = document.getElementById('reportSubmit');
        const errorBox = document.getElementById('reportError');
        document.addEventListener('click', function (event) {
            const button = event.target.closest('[data-report-resolve]');
            if (!button) return;
            form.reset();
            errorBox.classList.add('d-none');
            form.elements.staff_note.classList.remove('is-invalid');
            form.elements.public_id.value     = button.dataset.publicId;
            form.elements.report_status.value = button.dataset.reportResolve;
            document.getElementById('reportModalTitle').textContent = button.dataset.label;
            submit.textContent = button.dataset.label;
            modal.show();
        });
        form.addEventListener('submit', function (event) {
            event.preventDefault();
            submit.disabled = true;
            $.ajax({url: url, method: 'POST', data: $(form).serialize(), dataType: 'json'})
                .done(function (body) {
                    modal.hide();
                    if (window.toastr) toastr.success(body.message);
                    setTimeout(function () { location.reload(); }, 600);
                })
                .fail(function (xhr) {
                    const body = xhr.responseJSON || {};
                    errorBox.textContent = body.message || 'Could not save. Please try again.';
                    errorBox.classList.remove('d-none');
                    if ((body.errors || {}).staff_note) {
                        form.elements.staff_note.classList.add('is-invalid');
                        form.querySelector('[data-error="staff_note"]').textContent = body.errors.staff_note;
                    }
                })
                .always(function () { submit.disabled = false; });
        });
    });
</script>
<?php endif ?>
<script>
    // the internal notes: added and edited through the API, then the page reloads on the notes tab
    document.addEventListener('DOMContentLoaded', function () { // jQuery loads after the content
        const addUrl  = <?= json_encode(base_url('admin/clients/businesses/view/' . rawurlencode($slugOf) . '/notes')) ?>;
        const editUrl = <?= json_encode(base_url('admin/clients/businesses/notes/edit')) ?>;
        const send = function (form, url) {
            const submit   = form.querySelector('[type="submit"]');
            const errorBox = form.querySelector('[data-note-error]');
            const field    = form.elements.message;
            errorBox.classList.add('d-none');
            field.classList.remove('is-invalid');
            submit.disabled = true;
            $.ajax({url: url, method: 'POST', data: $(form).serialize(), dataType: 'json'})
                .done(function (body) {
                    if (window.toastr) toastr.success(body.message);
                    location.hash = 'notes';
                    setTimeout(function () { location.reload(); }, 600);
                })
                .fail(function (xhr) {
                    const body = xhr.responseJSON || {};
                    if ((body.errors || {}).message) {
                        field.classList.add('is-invalid');
                        form.querySelector('[data-error="message"]').textContent = body.errors.message;
                    } else {
                        errorBox.textContent = body.message || 'Could not save. Please try again.';
                        errorBox.classList.remove('d-none');
                    }
                })
                .always(function () { submit.disabled = false; });
        };
        document.getElementById('noteAddForm').addEventListener('submit', function (event) {
            event.preventDefault();
            send(this, addUrl);
        });
        document.querySelectorAll('[data-note-form]').forEach(function (form) {
            form.addEventListener('submit', function (event) {
                event.preventDefault();
                send(form, editUrl);
            });
        });
        const toggle = function (item, editing) {
            item.querySelector('[data-note-body]').classList.toggle('d-none', editing);
            item.querySelector('[data-note-form]').classList.toggle('d-none', !editing);
            item.querySelector('[data-note-edit]').classList.toggle('d-none', editing);
        };
        document.addEventListener('click', function (event) {
            const edit   = event.target.closest('[data-note-edit]');
            const cancel = event.target.closest('[data-note-cancel]');
            if (edit) toggle(edit.closest('[data-note]'), true);
            if (cancel) toggle(cancel.closest('[data-note]'), false);
        });
    });
</script>
<?= view('admin_moderation_modal', ['businessSlug' => $slugOf]) ?>
<?= lb_script($artifactConfig) ?>
<script>
    // the tab in the URL's hash (#staff, #stores, #products) opens first, and each tab opened is put there, so a reload
    // or the artifact page's breadcrumb comes back to it; the table is sized when its tab first shows
    document.addEventListener('DOMContentLoaded', function () { // Bootstrap and DataTables load after the content
        const buttons = document.querySelectorAll('#businessTabs [data-tab]');
        buttons.forEach(function (button) {
            button.addEventListener('shown.bs.tab', function () {
                history.replaceState(null, '', '#' + button.dataset.tab);
                if ('products' === button.dataset.tab && window.DataTable) {
                    DataTable.tables({visible: true, api: true}).columns.adjust();
                }
            });
        });
        const show = function (tab) {
            const button = document.querySelector('#businessTabs [data-tab="' + tab + '"]');
            if (button) bootstrap.Tab.getOrCreateInstance(button).show();
        };
        document.querySelectorAll('[data-show-tab]').forEach(function (link) {
            link.addEventListener('click', function (event) {
                event.preventDefault();
                show(link.dataset.showTab);
            });
        });
        show(location.hash.slice(1));
    });
</script>
<?= $this->endSection() ?>
