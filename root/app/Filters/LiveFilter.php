<?php

namespace App\Filters;

use CodeIgniter\Filters\FilterInterface;
use CodeIgniter\HTTP\IncomingRequest;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;

/**
 * While STATUS_LIVE is 0 in .env, the pages before sign-in show the under construction page, and their AJAX and other
 * non-GET requests get a 503 JSON. Any other value, or none, leaves them open.
 * The page itself is a 200, as the container health check requests it and fails on an error status.
 */
class LiveFilter implements FilterInterface
{
    public function before(RequestInterface $request, $arguments = null)
    {
        if ('0' !== trim((string) getenv('STATUS_LIVE'))) {
            return null;
        }

        /** @var IncomingRequest $request */
        $response = service('response')->setHeader('Cache-Control', 'no-store');
        if ($request->isAJAX() || ! in_array($request->getMethod(), ['GET', 'HEAD'], true)) {
            return $response->setStatusCode(503)->setJSON([
                'status'  => 'error',
                'message' => 'We are not open yet. Please come back soon.',
            ]);
        }

        return $response->setHeader('X-Robots-Tag', 'noindex')->setBody(view('public_comingSoon'));
    }

    public function after(RequestInterface $request, ResponseInterface $response, $arguments = null)
    {
        return null;
    }
}
