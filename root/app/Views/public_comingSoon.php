<?php $this->extend('_layout_public') ?>
<?= $this->section('title') ?>Coming soon<?php $this->endSection() ?>
<?= $this->section('content') ?>
            <div class="fauth-card overflow-hidden p-0">
                <img src="<?= assets_url('img/website/coming-soon.webp') ?>" alt="An otter astronaut working on a laptop aboard a space station"
                     class="d-block w-100 h-auto" width="1200" height="800" fetchpriority="high">
                <div class="p-4 text-center">
                    <h1 class="fauth-title">Coming soon. Hang tight!</h1>
                    <p class="mt-3">Our otters are busy putting the finishing touches on the OtterNova Command Center. Sign-in will open here as soon as it is ready.</p>
                    <p class="mb-4">Thank you for your patience. We can’t wait to welcome you aboard!</p>
                    <a href="<?= esc(getenv('LINK_WWW'), 'attr') ?>" class="btn btn-primary w-100">Visit our website <i class="bi bi-arrow-right" aria-hidden="true"></i></a>
                </div>
            </div>
<?php $this->endSection() ?>
