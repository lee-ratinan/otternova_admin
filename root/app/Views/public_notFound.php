<?php
/**
 * The 404 page, rendered by app/Views/errors/html/error_404.php when a PageNotFoundException is thrown.
 * Expects: $message (the exception's message; shown outside production only, as it may name routes or controllers)
 */
$this->extend('_layout_public');
?>
<?= $this->section('title') ?>Page not found<?php $this->endSection() ?>
<?= $this->section('content') ?>
            <div class="fauth-card overflow-hidden p-0">
                <img src="<?= assets_url('img/website/not-found.webp') ?>" alt="A lost otter looking around for the missing page"
                     class="d-block w-100 h-auto" width="1200" height="800" fetchpriority="high">
                <div class="p-4 text-center">
                    <h1 class="fauth-title">404: Page not found</h1>
                    <p class="mt-3 mb-4">Our otters searched every corner but couldn’t find the page you were looking for. It may have been moved, or the link may be wrong.</p>
                    <?php if (ENVIRONMENT !== 'production' && ! empty($message)) : ?>
                        <p class="mb-4"><code><?= nl2br(esc($message)) ?></code></p>
                    <?php endif; ?>
                    <a href="<?= base_url() ?>" class="btn btn-primary w-100"><i class="bi bi-house" aria-hidden="true"></i> Back to home</a>
                </div>
            </div>
<?php $this->endSection() ?>
