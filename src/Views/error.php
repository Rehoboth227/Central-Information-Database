<?php /** @var int $status @var string $message */ ?>
<section class="narrow">
  <h1><?= $status === 404 ? 'Not found' : ($status === 403 ? 'Not allowed' : 'Something went wrong') ?></h1>
  <p class="lead"><?= $e($message) ?></p>
  <p><a href="/">Back to the start</a></p>
</section>
