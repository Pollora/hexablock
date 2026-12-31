<?php

declare(strict_types=1);

defined('ABSPATH') || exit;

/**
 * @var array<string, mixed> $attributes
 */
$title = is_string($attributes['title'] ?? null) ? $attributes['title'] : '';
?>
<section <?= get_block_wrapper_attributes(['class' => 'test-card']) ?>>
    <h2 class="test-card__title"><?= esc_html($title) ?></h2>
    <InnerBlocks class="test-card__body" />
</section>
