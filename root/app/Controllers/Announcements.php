<?php

namespace App\Controllers;

use CodeIgniter\Exceptions\PageNotFoundException;
use CodeIgniter\HTTP\ResponseInterface;
use DateTimeImmutable;
use DateTimeZone;
use Exception;
use RuntimeException;

/**
 * The announcements: a one-line message, with an optional "Read more" link, at the top of the marketplace's own
 * pages or of the Client app, shown from a start until an end, in every language the apps support (English
 * required). Behind the auth filter and department:EXE,CXD (ANNOUNCEMENT_DEPARTMENTS); everything is read and saved
 * through LINK_INTERNAL_API v1/staff/announcements/*, which checks the departments again.
 * An announcement is in the URL by its public_id.
 */
class Announcements extends BaseController
{
    /** Timezone the form takes its times in, unless another is picked */
    private const DEFAULT_TIMEZONE = 'Asia/Bangkok';

    private const AUDIENCES = ['M' => 'Marketplace (Otternova\'s own pages)', 'B' => 'Client app (businesses)'];
    private const STATUSES  = ['D' => 'Draft: not shown', 'P' => 'Published: shown from the start to the end', 'W' => 'Withdrawn: no longer shown'];
    private const STATES    = [
        'D' => ['label' => 'Draft', 'class' => 'bg-secondary'],
        'S' => ['label' => 'Scheduled', 'class' => 'bg-info'],
        'L' => ['label' => 'Live', 'class' => 'bg-success'],
        'E' => ['label' => 'Ended', 'class' => 'bg-light text-dark'],
        'W' => ['label' => 'Withdrawn', 'class' => 'bg-warning text-dark'],
    ];

    /** The languages an announcement can have, as the apps support them; en-US is required */
    private const LOCALES = [
        'en-US' => 'English (en-US)',
        'th'    => 'Thai (th)',
        'id'    => 'Indonesian (id)',
        'ms'    => 'Malay (ms)',
        'ja'    => 'Japanese (ja)',
        'zh-SG' => 'Chinese, Simplified (zh-SG)',
        'zh-TW' => 'Chinese, Traditional (zh-TW)',
    ];

    private const MESSAGE_MAX_LENGTH = 300;

    /**
     * Every announcement, the latest to start first
     * @return string
     */
    public function index(): string
    {
        return view('generic_list', [
            'page_title' => 'Announcements',
            'slug'       => 'announcements',
            'listConfig' => $this->listConfig(),
        ]);
    }

    /**
     * One page of announcements; the API sends them all in its own order, which the list keeps
     * @return ResponseInterface
     */
    public function list(): ResponseInterface
    {
        $config = $this->listConfig();
        $params = lb_request($this->request, $config);
        [$code, $body] = $this->callApi('v1/staff/announcements', []);
        if ($code !== 200 || ($body['status'] ?? '') !== 'success') {
            return $this->response->setJSON(lb_response($params['draw'], 0, 0, [])
                + ['error' => $body['message'] ?? 'Could not load the announcements. Please try again.', 'csrf_hash' => csrf_hash()]);
        }
        $all = array_map(static function (array $row): array {
            $row['audience_label']  = self::AUDIENCES[$row['audience']] ?? $row['audience'];
            $row['languages_label'] = implode(', ', (array) ($row['languages'] ?? []));
            $row['ends_at']         = (string) ($row['ends_at'] ?? '');
            return $row;
        }, (array) ($body['data']['rows'] ?? []));

        $filtered = array_values(array_filter($all, static function (array $row) use ($params): bool {
            foreach ($params['filters'] as $item) {
                if ((string) ($row[$item['def']['name']] ?? '') !== (string) $item['value']) {
                    return false;
                }
            }
            $search = $params['search'];
            return '' === $search || false !== mb_stripos($row['message'] . ' ' . $row['audience_label'] . ' ' . $row['public_id'], $search);
        }));

        return $this->response->setJSON(lb_response($params['draw'], count($all), count($filtered),
            lb_rows(array_slice($filtered, $params['start'], $params['length']), $config)) + ['csrf_hash' => csrf_hash()]);
    }

    /**
     * The form for a new announcement; ?audience=B opens it on the Client app
     * @return string
     */
    public function create(): string
    {
        $audience = (string) $this->request->getGet('audience');
        $config   = $this->formConfig('create', '', array_filter(['audience' => isset(self::AUDIENCES[$audience]) ? $audience : null]), $this->fields());

        return view('generic_form', [
            'page_title'  => 'New Announcement',
            'slug'        => 'announcements',
            'breadcrumbs' => [base_url('admin/announcements') => 'Announcements'],
            'formConfig'  => $config,
        ]);
    }

    /**
     * One announcement, which opens in view mode and can be edited at any time; a draft or withdrawn one can be deleted
     * @param string $publicId
     * @return string
     */
    public function view(string $publicId): string
    {
        [$code, $body] = $this->callApi('v1/staff/announcements/one', ['public_id' => $publicId]);
        if ($code === 404) {
            throw PageNotFoundException::forPageNotFound('Announcement not found.');
        }
        if ($code !== 200 || ($body['status'] ?? '') !== 'success') {
            throw new RuntimeException($body['message'] ?? 'Could not load the announcement. Please try again.');
        }
        $announcement = (array) $body['data']['announcement'];
        $state        = self::STATES[$announcement['state']] ?? ['label' => $announcement['state'], 'class' => 'bg-secondary'];

        $values = [
            'audience'  => $announcement['audience'],
            'status'    => $announcement['status'],
            'starts_at' => self::toLocalTime($announcement['starts_at'] ?? null, self::DEFAULT_TIMEZONE),
            'ends_at'   => self::toLocalTime($announcement['ends_at'] ?? null, self::DEFAULT_TIMEZONE),
            'timezone'  => self::DEFAULT_TIMEZONE,
            'link_url'  => (string) ($announcement['link_url'] ?? ''),
        ];
        foreach ((array) ($announcement['messages'] ?? []) as $locale => $message) {
            $values['message_' . $locale] = $message;
        }
        $info = [
            ['type' => 'html', 'show_in' => ['view'], 'html' => self::infoRow('State', '<span class="badge ' . esc($state['class'], 'attr') . '">' . esc($state['label']) . '</span>')],
            ['type' => 'html', 'show_in' => ['view'], 'html' => self::infoRow('Last Changed', self::utcTime($announcement['updated_at'] ?? null))],
        ];

        $config = $this->formConfig('view', $publicId, $values, array_merge($info, $this->fields()));
        if ('P' !== $announcement['status']) {
            $config['urls']['delete'] = base_url('admin/announcements/delete');
            $config['messages']       = ['confirmDelete' => 'Delete this announcement? This cannot be undone.'];
        }

        return view('generic_form', [
            'page_title'  => 'Announcement ' . $publicId,
            'slug'        => 'announcements',
            'breadcrumbs' => [base_url('admin/announcements') => 'Announcements'],
            'formConfig'  => $config,
        ]);
    }

    /**
     * Create or change an announcement through LINK_INTERNAL_API v1/staff/announcements/save
     * @return ResponseInterface
     */
    public function save(): ResponseInterface
    {
        $post     = (array) $this->request->getPost();
        $timezone = self::timezoneOf($post['timezone'] ?? null);
        $messages = [];
        foreach (array_keys(self::LOCALES) as $locale) {
            $messages[$locale] = (string) ($post['message_' . $locale] ?? '');
        }
        $payload = [
            'audience'  => trim((string) ($post['audience'] ?? '')),
            'status'    => trim((string) ($post['status'] ?? '')),
            'starts_at' => self::toOffsetTime($post['starts_at'] ?? null, $timezone),
            'ends_at'   => self::toOffsetTime($post['ends_at'] ?? null, $timezone),
            'link_url'  => trim((string) ($post['link_url'] ?? '')),
            'messages'  => $messages,
        ];
        $publicId = trim((string) ($post['public_id'] ?? ''));
        if ('' !== $publicId) {
            $payload['public_id'] = $publicId;
        }
        [$code, $body] = $this->callApi('v1/staff/announcements/save', $payload);
        if ($code !== 200 || ($body['status'] ?? '') !== 'success') {
            // the API names a message's errors messages.{locale}; the form names them message_{locale}
            $errors = [];
            foreach ((array) ($body['errors'] ?? []) as $field => $message) {
                $errors[preg_replace('/^messages\.(.+)$/', 'message_$1', (string) $field)] = $message;
            }
            return $this->saveFailed($code, ['errors' => $errors ?: null] + $body, 'Could not save the announcement. Please try again.');
        }

        return $this->saved($body, 'admin/announcements/view/' . rawurlencode((string) ($body['data']['public_id'] ?? '')));
    }

    /**
     * Delete a draft or withdrawn announcement through LINK_INTERNAL_API v1/staff/announcements/delete
     * @return ResponseInterface
     */
    public function delete(): ResponseInterface
    {
        [$code, $body] = $this->callApi('v1/staff/announcements/delete', ['public_id' => trim((string) $this->request->getPost('public_id'))]);
        if ($code !== 200 || ($body['status'] ?? '') !== 'success') {
            return $this->saveFailed($code, $body, 'Could not delete the announcement. Please try again.');
        }

        return $this->saved($body, 'admin/announcements');
    }

    // ---- configuration ----

    private function listConfig(): array
    {
        $fixed = ['orderable' => false];
        return [
            'table_id'    => 'announcementTable',
            'title'       => 'Announcements',
            'subtitle'    => 'The line at the top of the marketplace\'s own pages or the Client app, the latest to start first',
            'id_field'    => 'public_id',
            'urls'        => [
                'data'   => base_url('admin/announcements'),
                'create' => base_url('admin/announcements/create'),
                'edit'   => base_url('admin/announcements/view/{public_id}'),
            ],
            'labels'      => ['add' => 'New Announcement'],
            'columns'     => [
                self::column('message', 'Message (English)', $fixed + ['width' => '35%']),
                self::column('audience_label', 'Shown On', $fixed),
                self::column('state', 'State', $fixed + ['type' => 'badge', 'badges' => self::STATES, 'searchable' => false]),
                self::column('starts_at', 'Starts', $fixed + ['type' => 'datetime', 'searchable' => false]),
                self::column('ends_at', 'Ends', $fixed + ['type' => 'datetime', 'searchable' => false]),
                self::column('languages_label', 'Languages', $fixed),
            ],
            'filters'     => [
                ['name' => 'audience', 'type' => 'select', 'label' => 'Shown On', 'options' => self::AUDIENCES],
                ['name' => 'state', 'type' => 'select', 'label' => 'State', 'options' => array_map(static fn (array $b): string => $b['label'], self::STATES)],
            ],
            'order'       => [],
            'page_length' => 25,
        ];
    }

    /** The fields of the form, for create, view and edit */
    private function fields(): array
    {
        $fields = [
            ['name' => 'audience', 'type' => 'select', 'label' => 'Shown On', 'rules' => 'required', 'options' => self::AUDIENCES, 'default' => 'M',
             'help' => 'The marketplace\'s own pages (home, search, legal) for customers, never a business\'s shop pages; or the Client app for the businesses'],
            ['name' => 'status', 'type' => 'select', 'label' => 'Status', 'rules' => 'required', 'options' => self::STATUSES, 'default' => 'D'],
            ['name' => 'starts_at', 'type' => 'datetime-local', 'label' => 'Starts', 'optional' => true, 'help' => 'Leave empty to start now'],
            ['name' => 'ends_at', 'type' => 'datetime-local', 'label' => 'Ends', 'optional' => true, 'help' => 'Leave empty to show it until it is withdrawn'],
            self::timezoneField(),
            ['name' => 'link_url', 'type' => 'url', 'label' => 'Read More Link', 'optional' => true, 'maxlength' => 500,
             'placeholder' => 'https://', 'help' => 'Shown as "Read more" at the end of the line; an https:// address'],
        ];
        foreach (self::LOCALES as $locale => $language) {
            $required = 'en-US' === $locale;
            $fields[] = ['type' => 'heading', 'label' => $language];
            $fields[] = ['name' => 'message_' . $locale, 'type' => 'text', 'label' => 'Message', 'maxlength' => self::MESSAGE_MAX_LENGTH,
                         'rules' => $required ? 'required|max_length[' . self::MESSAGE_MAX_LENGTH . ']' : 'max_length[' . self::MESSAGE_MAX_LENGTH . ']',
                         'optional' => ! $required,
                         'help' => $required ? 'Required: shown in every language that has no message of its own. One line, plain text.' : 'Leave empty to show the English message in this language'];
        }
        return $fields;
    }

    private function formConfig(string $mode, string $publicId, array $values, array $fields): array
    {
        return [
            'form_id'  => 'announcement-form',
            'title'    => 'create' === $mode ? 'New Announcement' : 'Announcement Detail',
            'subtitle' => 'Fields marked with * are required. Every visitor can close the line; it stays closed in their browser.',
            'mode'     => $mode,
            'id_field' => 'public_id',
            'id'       => $publicId,
            'method'   => 'POST',
            'locale'   => LOCALE,
            'urls'     => [
                'submit' => base_url('admin/announcements/save'),
                'edit'   => '' === $publicId ? '#' : base_url('admin/announcements/view/' . rawurlencode($publicId)),
                'list'   => base_url('admin/announcements'),
            ],
            'values'   => $values,
            'fields'   => $fields,
        ];
    }

    // ---- helpers (as in App\Controllers\LegalDocuments) ----

    private static function column(string $data, string $title, array $extra = []): array
    {
        return $extra + ['data' => $data, 'db' => $data, 'title' => $title];
    }

    private static function timezoneField(): array
    {
        $options = [];
        foreach (listSupportedTimezones() as $zones) {
            foreach ($zones as $zone => $label) {
                $options[$zone] = $zone . ' — ' . $label;
            }
        }
        $options['UTC'] = 'UTC';
        return ['name' => 'timezone', 'type' => 'select', 'label' => 'Timezone', 'rules' => 'required', 'options' => $options,
                'default' => self::DEFAULT_TIMEZONE, 'help' => 'The timezone of the times above'];
    }

    private static function timezoneOf(mixed $value): string
    {
        $value = is_string($value) ? $value : '';
        return array_key_exists($value, self::timezoneField()['options']) ? $value : self::DEFAULT_TIMEZONE;
    }

    /**
     * A datetime-local value in $timezone as the API takes it, with its offset; empty stays empty
     */
    private static function toOffsetTime(mixed $local, string $timezone): string
    {
        $local = trim(is_string($local) ? $local : '');
        if ('' === $local || ! preg_match('/^\d{4}-\d{2}-\d{2}[T ]\d{2}:\d{2}(:\d{2})?$/', $local)) {
            return $local;
        }
        try {
            return (new DateTimeImmutable($local, new DateTimeZone($timezone)))->format('Y-m-d\TH:i:sP');
        } catch (Exception) {
            return $local;
        }
    }

    /**
     * A UTC time from the API as a datetime-local value in $timezone; empty for none
     */
    private static function toLocalTime(?string $utc, string $timezone): string
    {
        if (null === $utc || '' === $utc) {
            return '';
        }
        try {
            return (new DateTimeImmutable($utc, new DateTimeZone('UTC')))->setTimezone(new DateTimeZone($timezone))->format('Y-m-d\TH:i');
        } catch (Exception) {
            return '';
        }
    }

    private static function infoRow(string $label, string $html): string
    {
        return '<div class="row mb-3"><div class="col-sm-4 text-sm-end">' . esc($label) . '</div><div class="col-sm-8">'
            . ('' === $html ? '<span class="text-muted">&mdash;</span>' : $html) . '</div></div>';
    }

    private static function utcTime(?string $utc): string
    {
        return null === $utc || '' === $utc ? '' : '<time data-utc datetime="' . esc($utc, 'attr') . '">' . esc($utc) . ' UTC</time>';
    }

    /**
     * POST to LINK_INTERNAL_API with the signed-in user's JWT and return [http status, decoded body]
     */
    private function callApi(string $endpoint, array $payload): array
    {
        try {
            $response = service('curlrequest')->post(getenv('LINK_INTERNAL_API') . $endpoint, [
                'json'        => $payload,
                'headers'     => [
                    'Accept'        => 'application/json',
                    'Authorization' => 'Bearer ' . session()->get('access_token'),
                ],
                'timeout'     => 30,
                'http_errors' => false,
            ]);
            $code = $response->getStatusCode();
            $body = json_decode($response->getBody(), true);
            // a 404 without the API's own error body means the endpoint is missing, not the record
            if (! is_array($body) || $code >= 500 || ($code === 404 && ($body['status'] ?? '') !== 'error')) {
                log_message('error', 'LINK_INTERNAL_API ' . $endpoint . ' returned HTTP ' . $code);
                return [503, ['message' => 'The service is unavailable. Please try again later.']];
            }
            return [$code, $body];
        } catch (\Throwable $e) {
            log_message('error', 'LINK_INTERNAL_API ' . $endpoint . ' failed: ' . $e->getMessage());
            return [503, ['message' => 'The service is unavailable. Please try again later.']];
        }
    }

    private function saveFailed(int $code, array $body, string $fallback): ResponseInterface
    {
        return $this->response->setStatusCode($code === 200 ? 422 : $code)->setJSON([
            'success'   => false,
            'message'   => $body['message'] ?? $fallback,
            'errors'    => $body['errors'] ?? null,
            'csrf_hash' => csrf_hash(),
        ]);
    }

    private function saved(array $body, string $path): ResponseInterface
    {
        return $this->response->setJSON([
            'success'   => true,
            'message'   => $body['message'] ?? 'Saved.',
            'redirect'  => base_url($path),
            'csrf_hash' => csrf_hash(),
        ]);
    }
}
