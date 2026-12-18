<?php
/**
 * CodeIgniter includes this file from its exception handler, where $this is the handler, not a View,
 * so the page itself lives in app/Views/public_notFound.php and is rendered through view().
 */
echo view('public_notFound', ['message' => $message ?? '']);
