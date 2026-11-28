<?php

namespace App\Controllers;

use CodeIgniter\Exceptions\PageNotFoundException;
use CodeIgniter\HTTP\ResponseInterface;
use RuntimeException;
use Throwable;

/**
 * The support queue: the tickets the businesses open in otternova_client, from LINK_INTERNAL_API v1/staff/support/*.
 * For SUPPORT_DEPARTMENTS (Config\Routes; the API checks the same): the Executive Office and Client Experience see
 * every ticket, Finance and Engineering their categories' tickets, the ones moved to them and the ones assigned to
 * them. A staff member replies (the client sees it, signed Otternova Support), adds notes (the client never sees
 * them), and sets the status, the priority, the assignee and the department. response_due_at is for the staff only.
 */
class Support extends BaseController
{
    public const STATUSES = [
        'N' => ['label' => 'New', 'class' => 'bg-primary'],
        'O' => ['label' => 'Open', 'class' => 'bg-info text-dark'],
        'W' => ['label' => 'Waiting on Client', 'class' => 'bg-warning text-dark'],
        'R' => ['label' => 'Resolved', 'class' => 'bg-success'],
        'C' => ['label' => 'Closed', 'class' => 'bg-secondary'],
    ];

    public const PRIORITIES = [
        'L' => ['label' => 'Low', 'class' => 'bg-light text-dark'],
        'N' => ['label' => 'Normal', 'class' => 'bg-secondary'],
        'H' => ['label' => 'High', 'class' => 'bg-warning text-dark'],
        'U' => ['label' => 'Urgent', 'class' => 'bg-danger'],
    ];

    /** support_ticket.category, as the client chose it */
    public const CATEGORIES = [
        'B' => 'Billing & Subscription',
        'A' => 'Account & Sign-in',
        'O' => 'Orders & Payments',
        'M' => 'Mart & Website',
        'T' => 'Technical Problem',
        'Q' => 'Moderation Appeal',
        'F' => 'Feature Request',
        'X' => 'Other',
    ];

    /** The departments of the routing (Config\SupportTicket of the API) */
    public const DEPARTMENTS = ['CXD' => 'Client Experience', 'ENG' => 'Engineering', 'EXE' => 'Executive Office', 'FIN' => 'Finance'];

    /** What each action of the ticket page posts to, and the fields it sends */
    private const ACTIONS = [
        'reply'    => ['v1/staff/support/ticket/reply', ['message', 'status']],
        'note'     => ['v1/staff/support/ticket/note', ['message']],
        'status'   => ['v1/staff/support/ticket/status', ['status']],
        'priority' => ['v1/staff/support/ticket/priority', ['priority']],
        'assign'   => ['v1/staff/support/ticket/assign', ['assignee_public_id']],
        'transfer' => ['v1/staff/support/ticket/transfer', ['department_code']],
    ];

    /**
     * The queue: new and open tickets by default, the unanswered first by when a reply is due
     * @return string
     */
    public function index(): string
    {
        return view('generic_list', [
            'page_title' => 'Support Tickets',
            'slug'       => 'support',
            'listConfig' => $this->listConfig(),
        ]);
    }

    /**
     * One page of the queue from LINK_INTERNAL_API v1/staff/support/tickets
     * @return ResponseInterface
     */
    public function list(): ResponseInterface
    {
        $config  = $this->listConfig();
        $params  = lb_request($this->request, $config);
        $filters = [];
        foreach ($params['filters'] as $item) {
            $value = (string) $item['value'];
            $name  = $item['def']['name'];
            if ($name === 'overdue') {
                $filters['overdue'] = $value === 'Y';
            } elseif ($name !== 'search') {
                $filters[$name] = $value;
            }
        }
        [$code, $body] = $this->callApi('v1/staff/support/tickets', [
            'start'   => $params['start'],
            'length'  => $params['length'],
            'search'  => $params['search'],
            'filters' => $filters,
        ]);
        if ($code !== 200 || ($body['status'] ?? '') !== 'success') {
            return $this->response->setJSON(lb_response($params['draw'], 0, 0, []) + ['error' => $body['message'] ?? 'Could not load the tickets. Please try again.']);
        }
        $result = (array) ($body['data'] ?? []);
        $rows   = array_map(static function (array $row): array {
            $overdue = ! empty($row['is_overdue']) ? ' <span class="badge bg-danger">Overdue</span>' : '';
            return [
                'public_id'  => (string) ($row['public_id'] ?? ''),
                'ticket'     => '<div class="fw-semibold">' . esc((string) ($row['subject'] ?? '')) . $overdue . '</div><div class="small text-secondary">'
                    . esc((string) ($row['reference'] ?? '')) . ' · ' . esc(self::CATEGORIES[$row['category'] ?? ''] ?? '') . '</div>',
                'business'   => '<div>' . esc((string) ($row['business_name'] ?? '')) . '</div><div class="small text-secondary">'
                    . esc((string) ($row['opened_by_name'] ?? '')) . '</div>',
                'status'     => (string) ($row['ticket_status'] ?? ''),
                'priority'   => (string) ($row['priority'] ?? ''),
                'team'       => esc(implode(', ', (array) ($row['departments'] ?? []))),
                'assignee'   => (string) ($row['assigned_to_name'] ?? '') === '' ? '—' : (string) $row['assigned_to_name'],
                // empty once answered: only the first reply has a target
                'due'        => empty($row['first_response_at']) ? (string) ($row['response_due_at'] ?? '') : '',
                'updated_at' => (string) ($row['updated_at'] ?? ''),
            ];
        }, (array) ($result['rows'] ?? []));

        return $this->response->setJSON(lb_response(
            $params['draw'],
            (int) ($result['records_total'] ?? 0),
            (int) ($result['records_filtered'] ?? 0),
            lb_rows($rows, $config)
        ) + ['counts' => (array) ($result['counts'] ?? [])]);
    }

    /**
     * One ticket with its whole timeline and the forms to act on it
     * @param string $publicId support_ticket.public_id
     * @return string
     */
    public function ticket(string $publicId): string
    {
        [$code, $body] = $this->callApi('v1/staff/support/ticket', ['public_id' => $publicId]);
        if ($code !== 200 || ($body['status'] ?? '') !== 'success') {
            throw $code === 404
                ? PageNotFoundException::forPageNotFound($body['message'] ?? null)
                : new RuntimeException($body['message'] ?? 'Could not load the ticket.');
        }
        $data   = (array) $body['data'];
        $ticket = (array) ($data['ticket'] ?? []);

        return view('admin_support_ticket', [
            'page_title'  => (string) ($ticket['reference'] ?? 'Ticket'),
            'slug'        => 'support',
            'breadcrumbs' => [base_url('admin/support') => 'Support Tickets'],
            'ticket'      => $ticket,
            'timeline'    => (array) ($data['timeline'] ?? []),
            'assignees'   => (array) ($data['assignees'] ?? []),
            'departments' => (array) ($data['departments'] ?? []),
        ]);
    }

    /**
     * POST admin/support/{action} { public_id, ...the action's fields }: reply, note, status, priority, assign or
     * transfer, relayed to the API. { success, message, errors, moved, csrf_hash }; moved is true when the ticket left
     * what the staff member sees (moved to another department), and the page goes back to the queue.
     * @param string $action
     * @return ResponseInterface
     */
    public function act(string $action): ResponseInterface
    {
        if (! isset(self::ACTIONS[$action])) {
            throw PageNotFoundException::forPageNotFound();
        }
        [$endpoint, $fields] = self::ACTIONS[$action];
        $payload = ['public_id' => trim((string) $this->request->getPost('public_id'))];
        foreach ($fields as $field) {
            $value = $this->request->getPost($field);
            if ($value !== null) {
                $payload[$field] = $field === 'message' ? (string) $value : trim((string) $value);
            }
        }
        [$code, $body] = $this->callApi($endpoint, $payload);
        $ok = in_array($code, [200, 201], true) && ($body['status'] ?? '') === 'success';

        return $this->response->setStatusCode($ok ? 200 : ($code < 300 ? 422 : $code))->setJSON([
            'success'   => $ok,
            'message'   => $body['message'] ?? ($ok ? 'Saved.' : 'Could not save. Please try again.'),
            'errors'    => (array) ($body['errors'] ?? []),
            'moved'     => $ok && ! empty($body['data']['moved']),
            'csrf_hash' => csrf_hash(),
        ]);
    }

    /**
     * Table Builder configuration of the queue, shared by the page and its JSON endpoint
     * @return array
     */
    private function listConfig(): array
    {
        $column = static fn (string $data, string $title, array $extra = []): array
            => $extra + ['data' => $data, 'db' => $data, 'title' => $title, 'orderable' => false, 'searchable' => false];
        $labels = static fn (array $badges): array => array_map(static fn (array $b): string => $b['label'], $badges);

        return [
            'table_id'    => 'supportTable',
            'title'       => 'Support Tickets',
            'subtitle'    => 'Unanswered first, by when a reply is due; the search looks in the subject, the reference and the business',
            'id_field'    => 'public_id',
            'urls'        => [
                'data' => base_url('admin/support'),
                'edit' => base_url('admin/support/view/{public_id}'),
            ],
            'columns'     => [
                $column('ticket', 'Ticket', ['type' => 'html', 'searchable' => true]),
                $column('business', 'Business', ['type' => 'html', 'searchable' => true]),
                $column('status', 'Status', ['type' => 'badge', 'badges' => self::STATUSES]),
                $column('priority', 'Priority', ['type' => 'badge', 'badges' => self::PRIORITIES]),
                $column('team', 'Team', ['type' => 'html']),
                $column('assignee', 'Assignee'),
                $column('due', 'Reply Due', ['type' => 'datetime']),
                $column('updated_at', 'Last Activity', ['type' => 'datetime']),
            ],
            'filters'     => [
                ['name' => 'status', 'type' => 'select', 'label' => 'Status', 'options' => ['ALL' => 'Every status'] + $labels(self::STATUSES),
                    'attrs' => ['placeholder' => 'New & Open']],
                ['name' => 'category', 'type' => 'select', 'label' => 'Category', 'options' => self::CATEGORIES],
                ['name' => 'department', 'type' => 'select', 'label' => 'Team', 'options' => self::DEPARTMENTS],
                ['name' => 'assigned', 'type' => 'select', 'label' => 'Assignee', 'options' => ['me' => 'Assigned to me', 'none' => 'Nobody']],
                ['name' => 'overdue', 'type' => 'select', 'label' => 'Reply Due', 'options' => ['Y' => 'Overdue only']],
            ],
            'order'       => [],
            'page_length' => 25,
        ];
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
