<?php

namespace Tests\Browser\Support;

use Laravel\Dusk\Browser;

/**
 * Browser slow-motion khusus tests/Browser/CourierHandoverTest.php.
 *
 * Memberi jeda setelah setiap aksi browser agar gerakan test terlihat merata
 * tanpa perlu menulis pause() manual di dalam test.
 */
class SlowBrowser extends Browser
{
    public function __construct($driver, $resolver = null, private readonly int $slowmoMs = 0)
    {
        parent::__construct($driver, $resolver);
    }

    public function visit($url)
    {
        parent::visit($url);

        return $this->delay();
    }

    public function click($selector = null)
    {
        parent::click($selector);

        return $this->delay();
    }

    public function type($field, $value)
    {
        parent::type($field, $value);

        return $this->delay();
    }

    public function press($button)
    {
        parent::press($button);

        return $this->delay();
    }

    public function attach($field, $path)
    {
        parent::attach($field, $path);

        return $this->delay();
    }

    public function waitFor($selector, $seconds = null)
    {
        parent::waitFor($selector, $seconds);

        return $this->delay();
    }

    public function waitForText($text, $seconds = null, $ignoreCase = false)
    {
        parent::waitForText($text, $seconds, $ignoreCase);

        return $this->delay();
    }

    public function waitForLocation($path, $seconds = null)
    {
        parent::waitForLocation($path, $seconds);

        return $this->delay();
    }

    private function delay(): self
    {
        if ($this->slowmoMs > 0) {
            usleep($this->slowmoMs * 1000);
        }

        return $this;
    }
}
