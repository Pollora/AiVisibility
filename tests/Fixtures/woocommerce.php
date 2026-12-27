<?php
/**
 * Stand-ins for the parts of WooCommerce that the plugin reads.
 *
 * Loaded on demand by a test: a class cannot be undeclared, so its presence must
 * not be what other tests rely on: those that build llms.txt stay unchanged because
 * `wc_get_container()` answers null unless a test says otherwise.
 *
 * @package Pollora\AiVisibility
 */

declare(strict_types=1);

namespace {
    if (!class_exists('WooCommerce', false)) {
        class WooCommerce
        {
        }
    }
}

namespace Automattic\WooCommerce\Internal\LlmsTxt {
    if (!class_exists(LlmsTxt::class, false)) {
        class LlmsTxt
        {
            public function __construct(private readonly mixed $status)
            {
            }

            public function get_status(): mixed
            {
                if ($this->status instanceof \Throwable) {
                    throw $this->status;
                }

                return $this->status;
            }
        }
    }
}
