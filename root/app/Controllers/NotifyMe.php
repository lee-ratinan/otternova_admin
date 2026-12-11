<?php

namespace App\Controllers;

use CodeIgniter\HTTP\ResponseInterface;
use Throwable;

/**
 * Who asked on the website to be emailed about something, such as the launch (notify_me), behind the auth and
 * department:EXE,CXD filters (NOTIFY_ME_DEPARTMENTS) and read through LINK_INTERNAL_API v1/staff/notify-me, which
 * checks the department again. Read only. Every time from the API is UTC and shown in the viewer's timezone.
 */
class NotifyMe extends BaseController
{
    /** notify_me.is_notified as the API writes it */
    public const NOTIFIED = [
        'N' => ['label' => 'Not yet', 'class' => 'bg-secondary'],
        'Y' => ['label' => 'Notified', 'class' => 'bg-success'],
    ];

    /**
     * Every registration, newest first
     * @return string
     */
    public function index(): string
    {
        return view('generic_list', [
            'page_title' => 'Notify Me',
            'slug'       => 'notify-me',
            'listConfig' => $this->listConfig($this->purposeOptions()),
        ]);
    }

    /**
     * One page of the list: the DataTables request forwarded to LINK_INTERNAL_API v1/staff/notify-me
     * @return ResponseInterface
     */
    public function list(): ResponseInterface
    {
        $params  = lb_request($this->request, $this->listConfig([]));
        $filters = [];
        foreach ($params['filters'] as $item) {
            $filters[$item['def']['name']] = (string) $item['value'];
        }
        [$code, $body] = $this->callApi('v1/staff/notify-me', [
            'start'   => $params['start'],
            'length'  => $params['length'],
            'search'  => $params['search'],
            'filters' => $filters,
        ]);
        if ($code !== 200 || ($body['status'] ?? '') !== 'success') {
            return $this->response->setJSON(lb_response($params['draw'], 0, 0, [])
                + ['error' => $body['message'] ?? 'Could not load the notify-me list. Please try again.', 'csrf_hash' => csrf_hash()]);
        }

        $result = (array) ($body['data'] ?? []);
        $rows   = array_map(static fn (array $row): array => [
            'id'            => $row['id'],
            'created_at'    => (string) ($row['created_at'] ?? ''),
            'email_address' => (string) ($row['email_address'] ?? ''),
            'purpose'       => (string) ($row['purpose'] ?? ''),
            'locale'        => (string) ($row['locale'] ?? ''),
            'is_notified'   => (string) ($row['is_notified'] ?? ''),
        ], (array) ($result['rows'] ?? []));

        return $this->response->setJSON(lb_response(
            $params['draw'],
            (int) ($result['records_total'] ?? 0),
            (int) ($result['records_filtered'] ?? 0),
            $rows
        ) + ['csrf_hash' => csrf_hash()]);
    }

    /**
     * Table Builder configuration of the list, shared by the page and its JSON endpoint
     * @param array<string, string> $purposes purpose => label for the filter; none for the JSON endpoint
     * @return array
     */
    private function listConfig(array $purposes): array
    {
        // the API orders and searches, never the table
        $column = static fn (string $data, string $title, array $extra = []): array
            => $extra + ['data' => $data, 'db' => $data, 'title' => $title, 'orderable' => false, 'searchable' => false];

        return [
            'table_id'    => 'notifyMeTable',
            'title'       => 'Notify Me',
            'subtitle'    => 'Everyone who asked on the website to be emailed about something, newest first. Search finds an email address.',
            'id_field'    => 'id',
            'editable'    => false,
            'urls'        => ['data' => base_url('admin/notify-me')],
            'columns'     => [
                $column('created_at', 'Registered', ['type' => 'datetime', 'class' => 'text-nowrap']),
                $column('email_address', 'Email address', ['class' => 'text-break']),
                $column('purpose', 'Purpose', ['class' => 'text-nowrap']),
                $column('locale', 'Language', ['class' => 'text-nowrap']),
                $column('is_notified', 'Notified', ['type' => 'badge', 'badges' => self::NOTIFIED]),
            ],
            'filters'     => [
                ['name' => 'purpose', 'type' => 'select', 'label' => 'Purpose', 'options' => $purposes, 'col' => 4],
                ['name' => 'is_notified', 'type' => 'select', 'label' => 'Notified',
                    'options' => array_map(static fn (array $n): string => $n['label'], self::NOTIFIED), 'col' => 3],
            ],
            'order'       => [],
            'page_length' => 25,
            'dt_options'  => ['ordering' => false],
        ];
    }

    /**
     * The purposes someone registered for, as purpose => purpose; none when they cannot be loaded
     * @return array<string, string>
     */
    private function purposeOptions(): array
    {
        [$code, $body] = $this->callApi('v1/staff/notify-me/purposes', []);
        if ($code !== 200 || ($body['status'] ?? '') !== 'success') {
            return [];
        }
        $purposes = array_values(array_filter((array) ($body['data']['purposes'] ?? []), 'is_string'));

        return array_combine($purposes, $purposes);
    }

    /**
     * POST to LINK_INTERNAL_API with the signed-in user's JWT and return [http status, decoded body]
     * @param string $endpoint
     * @param array  $payload Sent as JSON
     * @return array
     */
    private function callApi(string $endpoint, array $payload): array
    {
        try {
            $response = service('curlrequest')->post(getenv('LINK_INTERNAL_API') . $endpoint, [
                'json'        => (object) $payload,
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
        } catch (Throwable $e) {
            log_message('error', 'LINK_INTERNAL_API ' . $endpoint . ' failed: ' . $e->getMessage());
            return [503, ['message' => 'The service is unavailable. Please try again later.']];
        }
    }
}
